<?php

namespace App\Services;

use App\Models\LoyaltyAccount;
use App\Models\LoyaltyTier;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoyaltyService
{
    public function accountFor(User $user): LoyaltyAccount
    {
        return LoyaltyAccount::firstOrCreate(
            ['user_id' => $user->id],
            ['points_balance' => 0, 'lifetime_points' => 0, 'tier_slug' => 'standard']
        );
    }

    /**
     * Return the account row locked for the current transaction. Every balance
     * mutation must hold this lock and re-read the ledger before writing.
     */
    private function lockAccount(User $user): LoyaltyAccount
    {
        $this->accountFor($user);

        return LoyaltyAccount::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Real balance is derived from the immutable ledger (non-test rows only).
     * redeem/expire store positive points and subtract; reversal rows carry
     * negative points. Expired earn rows stay in the ledger and are cancelled by
     * an immutable expire row, so an expiry is never counted twice.
     */
    private function balanceForAccount(LoyaltyAccount $account, bool $isTest = false): int
    {
        $query = LoyaltyTransaction::where('loyalty_account_id', $account->id)
            ->where('is_test', $isTest);

        if (DB::transactionLevel() > 0) {
            // Locking read: under MySQL REPEATABLE READ a plain SELECT after
            // waiting on the account lock can still see a stale snapshot.
            return (int) $query->lockForUpdate()->get(['type', 'points'])
                ->sum(fn ($row) => in_array($row->type, ['redeem', 'expire'], true)
                    ? -(int) $row->points
                    : (int) $row->points);
        }

        return (int) $query
            ->selectRaw("COALESCE(SUM(CASE WHEN type IN ('redeem','expire') THEN -points ELSE points END), 0) as bal")
            ->value('bal');
    }

    /**
     * Points are stored in an immutable ledger. Real balance ignores test transactions.
     */
    public function realBalance(User $user): int
    {
        return max(0, $this->balanceForAccount($this->accountFor($user), false));
    }

    /**
     * Record an earn transaction. Test orders create test-only points that can never be redeemed.
     * Idempotent per order (DB unique idempotency_key).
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

            LoyaltyTransaction::create([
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
        $balance = $this->realBalance($user);
        if ($balance < $min || $payable <= 0) {
            return ['points' => 0, 'discount' => 0];
        }
        $points = min($balance, intdiv($payable, $value));

        return ['points' => $points, 'discount' => $points * $value];
    }

    /**
     * Redeem points for an order. Must be called inside a transaction.
     *
     * Sandbox policy: test order redemptions are written to the ledger with
     * is_test=true and never subtract from the real balance.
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
            $balance = $this->balanceForAccount($account, false);
            if ($points > $balance) {
                throw ValidationException::withMessages(['points' => 'امتیاز کافی ندارید.']);
            }
            $discount = min($points * $value, max(0, $maxDiscount));

            LoyaltyTransaction::create([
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
                $this->recalculate($account);
            }

            return $discount;
        });
    }

    /**
     * Refund redeemed points when an order is cancelled, expired or returned.
     * Idempotent at DB level: one compensating row per order.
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
            LoyaltyTransaction::create([
                'loyalty_account_id' => $account->id,
                'points' => (int) $order->loyalty_points_redeemed,
                'type' => 'adjust',
                'reason' => 'بازگشت امتیاز سفارش '.$order->order_number.($isTest ? ' (آزمایشی)' : ''),
                'order_id' => $order->id,
                'is_test' => $isTest,
                'idempotency_key' => $key,
                'actor_id' => null,
                'created_at' => now(),
            ]);
            if (! $isTest) {
                $this->recalculate($account);
            }
        });
    }

    /**
     * Reverse points earned by an order (and its referral reward if any) with an
     * immutable negative compensating ledger row. Idempotent per order and safe
     * to call repeatedly. The reversal is capped at the spendable ledger balance
     * so real balances can never become negative.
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
                $key = 'earn-reversal:order:'.$order->id;
                if (! LoyaltyTransaction::where('idempotency_key', $key)->exists()) {
                    $available = $isTest
                        ? max(0, $this->balanceForAccount($account, true))
                        : max(0, $this->balanceForAccount($account, false));
                    $amount = min((int) $earn->points, $available);
                    LoyaltyTransaction::create([
                        'loyalty_account_id' => $account->id,
                        'points' => -$amount,
                        'type' => 'reversal',
                        'reason' => 'برگشت امتیاز کسب‌شده سفارش '.$order->order_number.($isTest ? ' (آزمایشی)' : ''),
                        'order_id' => $order->id,
                        'is_test' => $isTest,
                        'idempotency_key' => $key,
                        'reversal_of_id' => $earn->id,
                        'actor_id' => null,
                        'created_at' => now(),
                    ]);
                    if (! $isTest) {
                        $this->recalculate($account);
                    }
                }
            }

            // Referral rewards are only issued for real orders. Policy: a full
            // refund or paid cancellation reverses the reward once and marks the
            // referral reversed; it can never be re-rewarded for the same referee.
            if (! $isTest) {
                $referralTxn = LoyaltyTransaction::where('order_id', $order->id)
                    ->where('type', 'referral')->where('is_test', false)->first();
                if ($referralTxn && (int) $referralTxn->points > 0) {
                    $key = 'referral-reversal:order:'.$order->id;
                    if (! LoyaltyTransaction::where('idempotency_key', $key)->exists()) {
                        $account = LoyaltyAccount::find($referralTxn->loyalty_account_id);
                        if ($account) {
                            $account = LoyaltyAccount::whereKey($account->id)->lockForUpdate()->first();
                            if ($account) {
                                $available = max(0, $this->balanceForAccount($account, false));
                                $amount = min((int) $referralTxn->points, $available);
                                LoyaltyTransaction::create([
                                    'loyalty_account_id' => $account->id,
                                    'points' => -$amount,
                                    'type' => 'reversal',
                                    'reason' => 'برگشت پاداش معرفی به دلیل بازگشت سفارش '.$order->order_number,
                                    'order_id' => $order->id,
                                    'is_test' => false,
                                    'idempotency_key' => $key,
                                    'reversal_of_id' => $referralTxn->id,
                                    'actor_id' => null,
                                    'created_at' => now(),
                                ]);
                                $this->recalculate($account);
                            }
                        }
                        Referral::where('referee_id', $order->user_id)->where('status', 'rewarded')
                            ->update(['status' => 'reversed']);
                    }
                }
            }
        });
    }

    /**
     * Administrator adjustment. Always requires a reason and writes a ledger row.
     * Negative adjustments can never make the real balance negative.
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
            if (! $isTest) {
                $balance = $this->balanceForAccount($account, false);
                if ($points < 0 && ($balance + $points) < 0) {
                    throw ValidationException::withMessages(['points' => 'امتیاز کاربر برای این کاهش کافی نیست.']);
                }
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
            if (! $isTest) {
                $this->recalculate($account);
            }

            return $txn;
        });
    }

    /**
     * Recalculate cached account columns from the immutable real ledger.
     * Lifetime points are net earned points (earn, referral, birthday and their
     * reversals) and drive the loyalty tier.
     */
    public function recalculate(LoyaltyAccount $account): void
    {
        $balance = $this->balanceForAccount($account, false);
        $lifetime = (int) LoyaltyTransaction::where('loyalty_account_id', $account->id)
            ->where('is_test', false)
            ->whereIn('type', ['earn', 'referral', 'birthday', 'reversal'])
            ->sum('points');
        $lifetime = max(0, $lifetime);
        $tier = LoyaltyTier::where('is_active', true)->where('min_points', '<=', $lifetime)->orderByDesc('min_points')->first();
        $account->update([
            'points_balance' => max(0, $balance),
            'lifetime_points' => $lifetime,
            'tier_slug' => $tier?->slug ?? 'standard',
        ]);
    }

    public function tierFor(LoyaltyAccount $account): ?LoyaltyTier
    {
        return LoyaltyTier::where('slug', $account->tier_slug)->first();
    }

    /**
     * Expire points that passed their expiry date. Each expiry writes one
     * immutable row guarded by a unique idempotency key, so concurrent or
     * repeated workers can never expire the same source transaction twice.
     */
    public function expirePoints(): int
    {
        $transactions = LoyaltyTransaction::whereNotNull('expires_at')->where('expires_at', '<', now())
            ->whereIn('type', ['earn', 'referral', 'birthday'])->orderBy('id')->get();
        $count = 0;
        foreach ($transactions as $txn) {
            if ($txn->points <= 0) {
                continue;
            }
            $expired = DB::transaction(function () use ($txn) {
                $account = LoyaltyAccount::whereKey($txn->loyalty_account_id)->lockForUpdate()->first();
                if (! $account) {
                    return false;
                }
                $key = 'expire:txn:'.$txn->id;
                if (LoyaltyTransaction::where('idempotency_key', $key)->exists()) {
                    return false;
                }
                if (LoyaltyTransaction::where('type', 'reversal')->where('reversal_of_id', $txn->id)->exists()) {
                    return false;
                }
                LoyaltyTransaction::create([
                    'loyalty_account_id' => $txn->loyalty_account_id,
                    'points' => (int) $txn->points,
                    'type' => 'expire',
                    'reason' => 'انقضای امتیاز #'.$txn->id,
                    'is_test' => $txn->is_test,
                    'idempotency_key' => $key,
                    'expires_at' => null,
                    'created_at' => now(),
                ]);
                if (! $txn->is_test) {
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
     * Complete a referral only for a real (non-test) order. Idempotent.
     * The reward is recorded with a DB-unique key tied to the qualifying order.
     */
    public function completeReferral(User $user, Order $order): void
    {
        if ($order->is_test_transaction) {
            // Sandbox orders must never permanently mark a real referral as rewarded.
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
                LoyaltyTransaction::create([
                    'loyalty_account_id' => $account->id,
                    'points' => $points,
                    'type' => 'referral',
                    'reason' => 'پاداش معرفی دوست',
                    'order_id' => $order->id,
                    'is_test' => false,
                    'idempotency_key' => $key,
                    'expires_at' => now()->addDays((int) setting('loyalty_points_expiry_days', 365)),
                    'created_at' => now(),
                ]);
                $this->recalculate($account);
            }
        });
    }
}
