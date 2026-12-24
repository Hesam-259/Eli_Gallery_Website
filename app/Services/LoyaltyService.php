<?php

namespace App\Services;

use App\Models\LoyaltyAccount;
use App\Models\LoyaltyAllocation;
use App\Models\LoyaltyLot;
use App\Models\LoyaltyTier;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Immutable point ledger with source lots, FIFO allocations and debt accounting.
 *
 * Ledger rows are never updated or deleted. Earn/referral/birthday/adjust rows
 * carry positive points; redeem/expire rows store a positive points value and
 * subtract; reversal rows carry negative points and subtract. A negative signed
 * net ledger is an internal debt. Spendable balance is max(0, signed net), and
 * the sum of open lot remainder always equals that spendable balance. Future
 * credits first repay debt, so they only create lot remainder after debt is 0.
 */
class LoyaltyService
{
    public function accountFor(User $user): LoyaltyAccount
    {
        return LoyaltyAccount::firstOrCreate(
            ['user_id' => $user->id],
            ['points_balance' => 0, 'lifetime_points' => 0, 'tier_slug' => 'standard']
        );
    }

    private function lockAccount(User $user): LoyaltyAccount
    {
        $this->accountFor($user);

        return LoyaltyAccount::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
    }

    private function signedPoints(string $type, int $points): int
    {
        return in_array($type, ['redeem', 'expire'], true) ? -abs($points) : $points;
    }

    /**
     * Signed ledger total (can be negative = points debt).
     */
    private function balanceForAccount(LoyaltyAccount $account, bool $isTest = false): int
    {
        $query = LoyaltyTransaction::where('loyalty_account_id', $account->id)
            ->where('is_test', $isTest);

        $rows = DB::transactionLevel() > 0
            ? $query->lockForUpdate()->get(['type', 'points'])
            : $query->get(['type', 'points']);

        return (int) $rows->sum(fn ($row) => $this->signedPoints($row->type, (int) $row->points));
    }

    /**
     * Positive spendable balance. Internal negative ledger values are debt and
     * are never shown as a negative customer balance.
     */
    public function realBalance(User $user): int
    {
        return max(0, $this->balanceForAccount($this->accountFor($user), false));
    }

    public function debtForAccount(LoyaltyAccount $account, bool $isTest = false): int
    {
        return max(0, -$this->balanceForAccount($account, $isTest));
    }

    public function debt(User $user): int
    {
        return $this->debtForAccount($this->accountFor($user), false);
    }

    private function validLotsQuery(LoyaltyAccount $account, bool $isTest, bool $lock = false, ?int $excludeLotId = null)
    {
        $query = LoyaltyLot::where('loyalty_account_id', $account->id)
            ->where('is_test', $isTest)
            ->where('points_remaining', '>', 0)
            ->whereNull('reversed_at')
            ->whereNull('expired_at')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_at')
            ->orderBy('id');

        if ($excludeLotId) {
            $query->where('id', '!=', $excludeLotId);
        }
        if ($lock && DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        return $query;
    }

    private function validLotsSum(LoyaltyAccount $account, bool $isTest, bool $lock = false, ?int $excludeLotId = null): int
    {
        return (int) $this->validLotsQuery($account, $isTest, $lock, $excludeLotId)->sum('points_remaining');
    }

    private function consumeLots(LoyaltyTransaction $debit, LoyaltyAccount $account, bool $isTest, int $amount, ?int $excludeLotId = null): int
    {
        $remaining = max(0, $amount);
        $consumed = 0;
        $lots = $this->validLotsQuery($account, $isTest, true, $excludeLotId)->get();

        foreach ($lots as $lot) {
            if ($remaining <= 0) {
                break;
            }
            $take = min($remaining, (int) $lot->points_remaining);
            if ($take <= 0) {
                continue;
            }
            LoyaltyAllocation::create([
                'loyalty_transaction_id' => $debit->id,
                'loyalty_lot_id' => $lot->id,
                'points' => $take,
                'created_at' => now(),
            ]);
            $lot->decrement('points_remaining', $take);
            $remaining -= $take;
            $consumed += $take;
        }

        return $consumed;
    }

    private function createLot(LoyaltyTransaction $txn, LoyaltyAccount $account, bool $isTest, int $points, int $balanceBefore): LoyaltyLot
    {
        $newBalance = $balanceBefore + $points;
        $remaining = min($points, max(0, $newBalance));

        return LoyaltyLot::create([
            'loyalty_account_id' => $account->id,
            'source_transaction_id' => $txn->id,
            'is_test' => $isTest,
            'points_original' => $points,
            'points_remaining' => $remaining,
            'points_expired' => 0,
            'expires_at' => $txn->expires_at,
            'created_at' => $txn->created_at ?? now(),
        ]);
    }

    /**
     * Record an earn transaction and its source lot. Test orders create
     * test-only points that can never be redeemed or clawed back in real ledger.
     */
    public function earnForOrder(Order $order, ?bool $isTest = null): int
    {
        $isTest = $isTest ?? (bool) $order->is_test_transaction;

        return DB::transaction(function () use ($order, $isTest) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $key = 'earn:order:'.$order->id;
            $existing = LoyaltyTransaction::where('idempotency_key', $key)->first();
            if ($existing) {
                if (! $isTest && (int) $order->loyalty_points_earned === 0) {
                    $order->update(['loyalty_points_earned' => (int) $existing->points]);
                }

                return 0;
            }
            if (! setting('loyalty_enabled', true) || $order->loyalty_points_earned > 0) {
                return 0;
            }
            $order->loadMissing('user');
            $account = $this->lockAccount($order->user);
            $tier = $this->tierFor($account);
            $rate = max(1, (int) setting('loyalty_points_per_toman', 100000));
            $base = intdiv(max(0, (int) $order->total), $rate);
            $points = (int) floor($base * (float) ($tier?->earning_multiplier ?? 1));
            if ($points <= 0) {
                return 0;
            }
            $expiry = setting('loyalty_points_expiry_days', 365);
            $before = $this->balanceForAccount($account, $isTest);
            $txn = LoyaltyTransaction::create([
                'loyalty_account_id' => $account->id,
                'points' => $points,
                'type' => 'earn',
                'reason' => 'امتیاز خرید سفارش '.$order->order_number.($isTest ? ' (آزمایشی)' : ''),
                'order_id' => $order->id,
                'is_test' => $isTest,
                'idempotency_key' => $key,
                'expires_at' => $expiry ? now()->addDays((int) $expiry) : null,
                'created_at' => now(),
            ]);
            $this->createLot($txn, $account, $isTest, $points, $before);
            $order->update(['loyalty_points_earned' => $points]);
            if (! $isTest) {
                $this->recalculate($account);
            }

            return $points;
        });
    }

    /**
     * @return array{points:int, discount:int}
     */
    public function maxRedeemable(User $user, int $payable): array
    {
        $value = max(1, (int) setting('loyalty_point_value_toman', 500));
        $min = (int) setting('loyalty_min_redeem_points', 100);
        $account = $this->accountFor($user);
        $ledger = max(0, $this->balanceForAccount($account, false));
        $spendable = min($ledger, $this->validLotsSum($account, false));
        if ($spendable < $min || $payable <= 0) {
            return ['points' => 0, 'discount' => 0];
        }
        $points = min($spendable, intdiv($payable, $value));

        return ['points' => $points, 'discount' => $points * $value];
    }

    /**
     * Redeem spendable points. Consumes open lots FIFO and records allocations.
     */
    public function redeem(User $user, int $points, int $maxDiscount, ?int $orderId = null, bool $isTest = false): int
    {
        if ($points <= 0) {
            return 0;
        }
        $min = (int) setting('loyalty_min_redeem_points', 100);
        $value = max(1, (int) setting('loyalty_point_value_toman', 500));
        if ($points < $min) {
            throw ValidationException::withMessages(['points' => 'حداقل امتیاز قابل استفاده '.$min.' است.']);
        }

        return DB::transaction(function () use ($user, $points, $maxDiscount, $orderId, $isTest, $value) {
            $account = $this->lockAccount($user);
            $key = $orderId ? 'redeem:order:'.$orderId : null;
            if ($key && LoyaltyTransaction::where('idempotency_key', $key)->exists()) {
                throw ValidationException::withMessages(['points' => 'امتیاز این سفارش قبلا ثبت شده است.']);
            }
            if ($isTest) {
                // Sandbox policy: a test redemption is checked against the customer's
                // real spendable balance but only writes a test-ledger debit; real lots
                // and real balance are never consumed.
                $realSpendable = min(
                    max(0, $this->balanceForAccount($account, false)),
                    $this->validLotsSum($account, false, true)
                );
                if ($points > $realSpendable) {
                    throw ValidationException::withMessages(['points' => 'امتیاز کافی ندارید.']);
                }
            } else {
                $balance = max(0, $this->balanceForAccount($account, false));
                $lotsAvailable = $this->validLotsSum($account, false, true);
                if ($points > $balance || $points > $lotsAvailable) {
                    throw ValidationException::withMessages(['points' => 'امتیاز کافی ندارید.']);
                }
            }
            $discount = min($points * $value, max(0, $maxDiscount));
            $txn = LoyaltyTransaction::create([
                'loyalty_account_id' => $account->id,
                'points' => $points,
                'type' => 'redeem',
                'reason' => 'استفاده از امتیاز برای سفارش'.($isTest ? ' (آزمایشی)' : ''),
                'order_id' => $orderId,
                'is_test' => $isTest,
                'idempotency_key' => $key,
                'created_at' => now(),
            ]);
            if (! $isTest) {
                $consumed = $this->consumeLots($txn, $account, false, $points);
                if ($consumed !== $points) {
                    throw ValidationException::withMessages(['points' => 'امتیاز کافی ندارید.']);
                }
            }
            if (! $isTest) {
                $this->recalculate($account);
            }

            return $discount;
        });
    }

    /**
     * Restore redeemed points once when an order is cancelled/refunded. The
     * restored points become a fresh credit lot with a fresh expiry window.
     * Policy: if the original source lot had already expired or was reversed,
     * the customer still receives the restored value as a new lot, but any
     * outstanding debt is repaid first by the signed ledger netting.
     */
    public function refundRedemption(Order $order): void
    {
        if ((int) $order->loyalty_points_redeemed <= 0) {
            return;
        }
        $isTest = (bool) $order->is_test_transaction;

        DB::transaction(function () use ($order, $isTest) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $account = $this->lockAccount($order->user);
            $key = 'redeem-refund:order:'.$order->id;
            if (LoyaltyTransaction::where('idempotency_key', $key)->exists()) {
                return;
            }
            $points = (int) $order->loyalty_points_redeemed;
            $expiryDays = (int) setting('loyalty_points_expiry_days', 365);
            $before = $this->balanceForAccount($account, $isTest);
            $txn = LoyaltyTransaction::create([
                'loyalty_account_id' => $account->id,
                'points' => $points,
                'type' => 'adjust',
                'reason' => 'بازگشت امتیاز سفارش '.$order->order_number.($isTest ? ' (آزمایشی)' : ''),
                'order_id' => $order->id,
                'is_test' => $isTest,
                'idempotency_key' => $key,
                'actor_id' => null,
                'expires_at' => $expiryDays > 0 ? now()->addDays($expiryDays) : null,
                'created_at' => now(),
            ]);
            $this->createLot($txn, $account, $isTest, $points, $before);
            if (! $isTest) {
                $this->recalculate($account);
            }
        });
    }

    /**
     * Reverse a source earning/referral transaction to its full unexpired
     * obligation. The source lot remainder is cancelled; already-spent points
     * become debt and are first absorbed by other open lots FIFO. Remaining
     * negative net is kept as debt to be repaid by future earnings.
     */
    private function reverseSourceTransaction(
        LoyaltyAccount $account,
        LoyaltyTransaction $source,
        bool $isTest,
        string $key,
        string $reason,
        ?int $orderId
    ): void {
        if (LoyaltyTransaction::where('idempotency_key', $key)->exists()) {
            return;
        }
        $lot = LoyaltyLot::where('source_transaction_id', $source->id)->lockForUpdate()->first();
        if ($lot && $lot->reversed_at) {
            return;
        }
        $expired = $lot ? (int) $lot->points_expired : 0;
        $reversalAmount = max(0, (int) $source->points - $expired);
        if ($reversalAmount <= 0) {
            if ($lot) {
                $lot->update(['reversed_at' => now()]);
            }

            return;
        }

        $txn = LoyaltyTransaction::create([
            'loyalty_account_id' => $account->id,
            'points' => -$reversalAmount,
            'type' => 'reversal',
            'reason' => $reason,
            'order_id' => $orderId,
            'is_test' => $isTest,
            'idempotency_key' => $key,
            'reversal_of_id' => $source->id,
            'actor_id' => null,
            'created_at' => now(),
        ]);

        $absorbedBySource = 0;
        if ($lot) {
            $remaining = (int) $lot->points_remaining;
            if ($remaining > 0) {
                $absorbedBySource = min($remaining, $reversalAmount);
                LoyaltyAllocation::create([
                    'loyalty_transaction_id' => $txn->id,
                    'loyalty_lot_id' => $lot->id,
                    'points' => $absorbedBySource,
                    'created_at' => now(),
                ]);
            }
            $lot->update(['points_remaining' => max(0, $remaining - $absorbedBySource), 'reversed_at' => now()]);
        }

        // The spent portion is debt. Absorb it from other open lots first (FIFO);
        // any leftover negative ledger value remains as future-earning debt.
        $debtPortion = max(0, $reversalAmount - $absorbedBySource);
        if ($debtPortion > 0) {
            $this->consumeLots($txn, $account, $isTest, $debtPortion, $lot?->id);
        }

        if (! $isTest) {
            $this->recalculate($account);
        }
    }

    /**
     * Full refund or paid cancellation reverses the full unexpired reward of
     * the order (and its referral reward if any), even when points were spent.
     */
    public function reverseForOrder(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $isTest = (bool) $order->is_test_transaction;

            $earn = LoyaltyTransaction::where('order_id', $order->id)
                ->where('type', 'earn')->where('is_test', $isTest)->first();
            if ($earn && (int) $earn->points > 0) {
                $account = $this->lockAccount($order->user);
                $this->reverseSourceTransaction(
                    $account,
                    $earn,
                    $isTest,
                    'earn-reversal:order:'.$order->id,
                    'برگشت امتیاز کسب‌شده سفارش '.$order->order_number.($isTest ? ' (آزمایشی)' : ''),
                    $order->id
                );
            }

            if (! $isTest) {
                $referralTxn = LoyaltyTransaction::where('order_id', $order->id)
                    ->where('type', 'referral')->where('is_test', false)->first();
                if ($referralTxn && (int) $referralTxn->points > 0) {
                    $referral = Referral::where('referee_id', $order->user_id)->first();
                    $referralAccount = LoyaltyAccount::find($referralTxn->loyalty_account_id);
                    if ($referralAccount) {
                        $referralAccount = LoyaltyAccount::whereKey($referralAccount->id)->lockForUpdate()->first();
                        if ($referralAccount) {
                            $this->reverseSourceTransaction(
                                $referralAccount,
                                $referralTxn,
                                false,
                                'referral-reversal:order:'.$order->id,
                                'برگشت پاداش معرفی به دلیل بازگشت سفارش '.$order->order_number,
                                $order->id
                            );
                        }
                    }
                    if ($referral && $referral->status === 'rewarded') {
                        $referral->update(['status' => 'reversed']);
                    } else {
                        Referral::where('referee_id', $order->user_id)->where('status', 'rewarded')
                            ->update(['status' => 'reversed']);
                    }
                }
            }
        });
    }

    /**
     * Administrator adjustment. Positive adjustments create a source lot;
     * negative adjustments consume lots FIFO and may never overdraw real points.
     */
    public function adjust(User $user, int $points, string $reason, ?int $actorId = null, ?int $orderId = null, bool $isTest = false): LoyaltyTransaction
    {
        if ($points === 0) {
            throw ValidationException::withMessages(['points' => 'مقدار امتیاز نمی‌تواند صفر باشد.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'دلیل تغییر امتیاز الزامی است.']);
        }

        return DB::transaction(function () use ($user, $points, $reason, $actorId, $orderId, $isTest) {
            $account = $this->lockAccount($user);
            $balance = $this->balanceForAccount($account, $isTest);
            if ($points < 0 && ($balance + $points) < 0) {
                throw ValidationException::withMessages(['points' => 'امتیاز کاربر برای این کاهش کافی نیست.']);
            }
            $txn = LoyaltyTransaction::create([
                'loyalty_account_id' => $account->id,
                'points' => $points,
                'type' => 'adjust',
                'reason' => $reason,
                'order_id' => $orderId,
                'actor_id' => $actorId,
                'is_test' => $isTest,
                'created_at' => now(),
            ]);
            if ($points > 0) {
                $this->createLot($txn, $account, $isTest, $points, $balance);
            } else {
                $this->consumeLots($txn, $account, $isTest, -$points);
            }
            if (! $isTest) {
                $this->recalculate($account);
            }

            return $txn;
        });
    }

    /**
     * Recalculate cached account columns. Spendable balance is never negative.
     * Lifetime qualifying points are positive earn/referral/birthday minus the
     * original points of fully reversed source lots (so a full refund removes
     * all qualifying earnings, including the expired part).
     */
    public function recalculate(LoyaltyAccount $account): void
    {
        $balance = max(0, $this->balanceForAccount($account, false));
        $earned = (int) LoyaltyTransaction::where('loyalty_account_id', $account->id)
            ->where('is_test', false)
            ->whereIn('type', ['earn', 'referral', 'birthday'])
            ->where('points', '>', 0)
            ->sum('points');
        $reversed = (int) LoyaltyLot::where('loyalty_account_id', $account->id)
            ->where('is_test', false)
            ->whereNotNull('reversed_at')
            ->whereHas('transaction', fn ($q) => $q->whereIn('type', ['earn', 'referral', 'birthday']))
            ->sum('points_original');
        $lifetime = max(0, $earned - $reversed);
        $tier = LoyaltyTier::where('is_active', true)->where('min_points', '<=', $lifetime)->orderByDesc('min_points')->first();
        $account->update([
            'points_balance' => $balance,
            'lifetime_points' => $lifetime,
            'tier_slug' => $tier?->slug ?? 'standard',
        ]);
    }

    public function tierFor(LoyaltyAccount $account): ?LoyaltyTier
    {
        return LoyaltyTier::where('slug', $account->tier_slug)->first();
    }

    /**
     * Expire only the unspent remainder of each expired source lot. Spent or
     * reversed points are never expired. Account and lot rows are locked; a
     * unique idempotency key per source transaction prevents double expiry.
     */
    public function expirePoints(): int
    {
        $lots = LoyaltyLot::whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->where('points_remaining', '>', 0)
            ->whereNull('reversed_at')
            ->whereNull('expired_at')
            ->orderBy('id')->get(['id', 'loyalty_account_id']);

        $count = 0;
        foreach ($lots as $candidate) {
            $expired = DB::transaction(function () use ($candidate) {
                // Lock order is always account -> lot, the same as redeem/reversal.
                $account = LoyaltyAccount::whereKey($candidate->loyalty_account_id)->lockForUpdate()->first();
                if (! $account) {
                    return false;
                }
                $lot = LoyaltyLot::whereKey($candidate->id)->lockForUpdate()->first();
                if (! $lot) {
                    return false;
                }
                $lot->refresh();
                $amount = (int) $lot->points_remaining;
                if ($amount <= 0 || $lot->reversed_at || $lot->expired_at || ! $lot->expires_at || $lot->expires_at->isFuture()) {
                    return false;
                }
                $key = 'expire:txn:'.$lot->source_transaction_id;
                if (LoyaltyTransaction::where('idempotency_key', $key)->exists()) {
                    return false;
                }
                $txn = LoyaltyTransaction::create([
                    'loyalty_account_id' => $lot->loyalty_account_id,
                    'points' => $amount,
                    'type' => 'expire',
                    'reason' => 'انقضای امتیاز #'.$lot->source_transaction_id,
                    'is_test' => (bool) $lot->is_test,
                    'idempotency_key' => $key,
                    'expires_at' => null,
                    'created_at' => now(),
                ]);
                LoyaltyAllocation::create([
                    'loyalty_transaction_id' => $txn->id,
                    'loyalty_lot_id' => $lot->id,
                    'points' => $amount,
                    'created_at' => now(),
                ]);
                $lot->update([
                    'points_remaining' => 0,
                    'points_expired' => (int) $lot->points_expired + $amount,
                    'expired_at' => now(),
                ]);
                if (! $lot->is_test) {
                    $this->recalculate($account);
                }

                return true;
            });
            if ($expired) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Complete a referral only for a real (non-test) order. Idempotent and
     * never reissues a reward after it was reversed.
     */
    public function completeReferral(User $user, Order $order): void
    {
        if ($order->is_test_transaction) {
            return;
        }

        DB::transaction(function () use ($user, $order) {
            $referral = Referral::where('referee_id', $user->id)
                ->whereIn('status', ['pending', 'rewarded'])
                ->lockForUpdate()->first();
            if (! $referral) {
                return;
            }
            $key = 'referral:order:'.$order->id;
            if (LoyaltyTransaction::where('idempotency_key', $key)->exists()) {
                return;
            }
            $points = (int) setting('referral_reward_points', 150);
            if ($referral->status === 'pending') {
                $referral->update(['status' => 'rewarded', 'reward_points' => $points, 'completed_at' => now()]);
            }
            if ($points > 0 && $referral->status === 'rewarded') {
                $account = $this->lockAccount($referral->referrer);
                $before = $this->balanceForAccount($account, false);
                $expiryDays = (int) setting('loyalty_points_expiry_days', 365);
                $txn = LoyaltyTransaction::create([
                    'loyalty_account_id' => $account->id,
                    'points' => $points,
                    'type' => 'referral',
                    'reason' => 'پاداش معرفی دوست',
                    'order_id' => $order->id,
                    'is_test' => false,
                    'idempotency_key' => $key,
                    'expires_at' => $expiryDays > 0 ? now()->addDays($expiryDays) : null,
                    'created_at' => now(),
                ]);
                $this->createLot($txn, $account, false, $points, $before);
                $this->recalculate($account);
            }
        });
    }
}
