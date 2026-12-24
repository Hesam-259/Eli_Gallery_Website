<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loyalty_lots')) {
            Schema::create('loyalty_lots', function (Blueprint $table) {
                $table->id();
                $table->foreignId('loyalty_account_id')->constrained()->cascadeOnDelete();
                $table->foreignId('source_transaction_id')->unique()->constrained('loyalty_transactions')->cascadeOnDelete();
                $table->boolean('is_test')->default(false)->index();
                $table->unsignedInteger('points_original')->default(0);
                $table->unsignedInteger('points_remaining')->default(0);
                $table->unsignedInteger('points_expired')->default(0);
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamp('reversed_at')->nullable();
                $table->timestamp('expired_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['loyalty_account_id', 'is_test', 'expires_at'], 'loyalty_lots_account_expiry_index');
            });
        }

        if (! Schema::hasTable('loyalty_allocations')) {
            Schema::create('loyalty_allocations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('loyalty_transaction_id')->constrained()->cascadeOnDelete();
                $table->foreignId('loyalty_lot_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('points');
                $table->timestamp('created_at')->nullable();
                $table->unique(['loyalty_transaction_id', 'loyalty_lot_id'], 'loyalty_allocations_txn_lot_unique');
            });
        }

        $this->backfillExistingLedger();
    }

    /**
     * Deterministic historical backfill. Each account/test ledger is replayed
     * in transaction id order. Positive entries create source lots (a negative
     * carried balance first absorbs the new points as debt repayment, so lot
     * remaining matches max(0, ledger balance)). Debits consume lots FIFO by
     * creation id until exhausted; any excess stays in the signed ledger as
     * debt. Historical rows are never modified or deleted.
     */
    private function backfillExistingLedger(): void
    {
        if (DB::table('loyalty_lots')->exists()) {
            return;
        }

        $balances = [];
        $lots = [];
        $now = now()->toDateTimeString();

        $transactions = DB::table('loyalty_transactions')->orderBy('id')->get();
        foreach ($transactions as $txn) {
            $key = $txn->loyalty_account_id.':'.((int) $txn->is_test);
            $balances[$key] ??= 0;
            $lots[$key] ??= [];
            $points = (int) $txn->points;
            $type = (string) $txn->type;
            $isNegative = $type === 'reversal' || ($type === 'adjust' && $points < 0);
            $amount = match (true) {
                $type === 'redeem', $type === 'expire' => abs($points),
                $type === 'reversal', $type === 'adjust' && $points < 0 => abs($points),
                default => 0,
            };

            if ($amount === 0 && in_array($type, ['earn', 'referral', 'birthday', 'adjust'], true) && $points > 0) {
                $newBalance = $balances[$key] + $points;
                $remaining = min($points, max(0, $newBalance));
                $lotId = DB::table('loyalty_lots')->insertGetId([
                    'loyalty_account_id' => $txn->loyalty_account_id,
                    'source_transaction_id' => $txn->id,
                    'is_test' => (bool) $txn->is_test,
                    'points_original' => $points,
                    'points_remaining' => $remaining,
                    'points_expired' => 0,
                    'expires_at' => $txn->expires_at,
                    'reversed_at' => null,
                    'expired_at' => null,
                    'created_at' => $txn->created_at ?: $now,
                ]);
                $lots[$key][] = ['id' => $lotId, 'remaining' => $remaining];
                $balances[$key] = $newBalance;

                continue;
            }

            if ($amount <= 0) {
                // Zero-value historical rows (including legacy capped reversals) do not move lots.
                $balances[$key] += $type === 'redeem' || $type === 'expire' ? -$points : $points;

                continue;
            }

            // A reversal first cancels the unspent remainder of its source lot.
            if ($type === 'reversal' && $txn->reversal_of_id) {
                $sourceLotId = DB::table('loyalty_lots')->where('source_transaction_id', $txn->reversal_of_id)->value('id');
                if ($sourceLotId) {
                    foreach ($lots[$key] as &$lot) {
                        if ($lot['id'] === (int) $sourceLotId) {
                            $take = min($amount, $lot['remaining']);
                            if ($take > 0) {
                                DB::table('loyalty_allocations')->insert([
                                    'loyalty_transaction_id' => $txn->id,
                                    'loyalty_lot_id' => $lot['id'],
                                    'points' => $take,
                                    'created_at' => $now,
                                ]);
                                $lot['remaining'] -= $take;
                                DB::table('loyalty_lots')->where('id', $lot['id'])->update(['points_remaining' => $lot['remaining']]);
                            }
                            $balances[$key] += $type === 'redeem' || $type === 'expire' ? -$points : $points;
                            $amount -= $take;
                            if ($lot['remaining'] === 0) {
                                DB::table('loyalty_lots')->where('id', $lot['id'])->update(['reversed_at' => $now]);
                            }
                            break;
                        }
                    }
                    unset($lot);
                }
            }

            // Consume remaining amount FIFO from still-open lots.
            $debitSigned = $type === 'redeem' || $type === 'expire' ? -$points : $points;
            foreach ($lots[$key] as &$lot) {
                if ($amount <= 0) {
                    break;
                }
                if ($lot['remaining'] <= 0) {
                    continue;
                }
                $take = min($amount, $lot['remaining']);
                DB::table('loyalty_allocations')->insert([
                    'loyalty_transaction_id' => $txn->id,
                    'loyalty_lot_id' => $lot['id'],
                    'points' => $take,
                    'created_at' => $now,
                ]);
                $lot['remaining'] -= $take;
                DB::table('loyalty_lots')->where('id', $lot['id'])->update(['points_remaining' => $lot['remaining']]);
                if ($type === 'expire') {
                    DB::table('loyalty_lots')->where('id', $lot['id'])->increment('points_expired', $take);
                }
                $amount -= $take;
            }
            unset($lot);

            $balances[$key] += $debitSigned;
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_allocations');
        Schema::dropIfExists('loyalty_lots');
    }
};
