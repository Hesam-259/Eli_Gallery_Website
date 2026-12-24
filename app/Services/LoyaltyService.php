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
        return LoyaltyAccount::firstOrCreate(['user_id' => $user->id], ['points_balance' => 0, 'lifetime_points' => 0, 'tier_slug' => 'standard']);
    }

    /**
     * Points are stored in an immutable ledger. Real balance ignores test transactions.
     */
    public function realBalance(User $user): int
    {
        $account = $this->accountFor($user);

        return (int) LoyaltyTransaction::where('loyalty_account_id', $account->id)
            ->where('is_test', false)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->selectRaw("COALESCE(SUM(CASE WHEN type IN ('redeem','expire') THEN -points ELSE points END), 0) as bal")
            ->value('bal');
    }

    /**
     * Record an earn transaction. Test orders create test-only points that can never be redeemed.
     */
    public function earnForOrder(Order $order, bool $isTest = false): int
    {
        if (! setting('loyalty_enabled', true) || $order->loyalty_points_earned > 0) {
            return 0;
        }
        $order->loadMissing('user');
        $account = $this->accountFor($order->user);
        $tier = $this->tierFor($account);
        $rate = max(1, (int) setting('loyalty_points_per_toman', 100000));
        $base = intdiv($order->total, $rate);
        $points = (int) floor($base * ($tier?->earning_multiplier ?? 1));
        if ($points <= 0) {
            return 0;
        }
        $expiry = setting('loyalty_points_expiry_days', 365);

        DB::transaction(function () use ($order, $account, $points, $isTest, $expiry) {
            LoyaltyTransaction::create([
                'loyalty_account_id' => $account->id,
                'points' => $points,
                'type' => 'earn',
                'reason' => 'امتیاز خرید سفارش '.$order->order_number.($isTest ? ' (آزمایشی)' : ''),
                'order_id' => $order->id,
                'is_test' => $isTest,
                'expires_at' => $expiry ? now()->addDays((int) $expiry) : null,
                'created_at' => now(),
            ]);
            $order->update(['loyalty_points_earned' => $points]);
            if (! $isTest) {
                $this->recalculate($account);
            }
        });

        return $points;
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
     */
    public function redeem(User $user, int $points, int $maxDiscount, ?int $orderId = null): int
    {
        if ($points <= 0) {
            return 0;
        }
        $min = (int) setting('loyalty_min_redeem_points', 100);
        $value = max(1, (int) setting('loyalty_point_value_toman', 500));
        if ($points < $min) {
            throw ValidationException::withMessages(['points' => 'حداقل امتیاز قابل استفاده '.$min.' است.']);
        }
        $balance = $this->realBalance($user);
        if ($points > $balance) {
            throw ValidationException::withMessages(['points' => 'امتیاز کافی ندارید.']);
        }
        $discount = min($points * $value, $maxDiscount);

        $account = $this->accountFor($user);
        LoyaltyTransaction::create([
            'loyalty_account_id' => $account->id,
            'points' => $points,
            'type' => 'redeem',
            'reason' => 'استفاده از امتیاز برای سفارش',
            'order_id' => $orderId,
            'is_test' => false,
            'created_at' => now(),
        ]);
        $this->recalculate($account);

        return $discount;
    }

    /**
     * Refund redeemed points when an order is cancelled/expired.
     */
    public function refundRedemption(Order $order): void
    {
        if ($order->loyalty_points_redeemed <= 0) {
            return;
        }
        $account = $this->accountFor($order->user);
        LoyaltyTransaction::create([
            'loyalty_account_id' => $account->id,
            'points' => $order->loyalty_points_redeemed,
            'type' => 'adjust',
            'reason' => 'بازگشت امتیاز سفارش لغو شده '.$order->order_number,
            'order_id' => $order->id,
            'is_test' => false,
            'actor_id' => null,
            'created_at' => now(),
        ]);
        $this->recalculate($account);
    }

    /**
     * Administrator adjustment. Always requires a reason and writes a ledger row.
     */
    public function adjust(User $user, int $points, string $reason, ?int $actorId = null, ?int $orderId = null, bool $isTest = false): LoyaltyTransaction
    {
        if ($points === 0) {
            throw ValidationException::withMessages(['points' => 'مقدار امتیاز نمی‌تواند صفر باشد.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'دلیل تغییر امتیاز الزامی است.']);
        }
        $account = $this->accountFor($user);
        if (! $isTest && $points < 0 && ($this->realBalance($user) + $points) < 0) {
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
        $this->recalculate($account);

        return $txn;
    }

    public function recalculate(LoyaltyAccount $account): void
    {
        $balance = $this->realBalance($account->user);
        $lifetime = (int) LoyaltyTransaction::where('loyalty_account_id', $account->id)
            ->where('is_test', false)->where('type', 'earn')->sum('points');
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
     * Expire points that passed their expiry date.
     */
    public function expirePoints(): int
    {
        $transactions = LoyaltyTransaction::whereNotNull('expires_at')->where('expires_at', '<', now())
            ->whereIn('type', ['earn', 'referral', 'birthday'])->get();
        $count = 0;
        foreach ($transactions as $txn) {
            $already = LoyaltyTransaction::where('type', 'expire')->where('reason', 'like', '%#'.$txn->id)->exists();
            if ($already || $txn->points <= 0) {
                continue;
            }
            LoyaltyTransaction::create([
                'loyalty_account_id' => $txn->loyalty_account_id,
                'points' => $txn->points,
                'type' => 'expire',
                'reason' => 'انقضای امتیاز #'.$txn->id,
                'is_test' => $txn->is_test,
                'expires_at' => null,
                'created_at' => now(),
            ]);
            $count++;
        }
        if ($count > 0) {
            LoyaltyAccount::all()->each(fn ($a) => $this->recalculate($a));
        }

        return $count;
    }

    public function completeReferral(User $user, Order $order): void
    {
        $referral = Referral::where('referee_id', $user->id)->where('status', 'pending')->first();
        if (! $referral) {
            return;
        }
        $referral->update(['status' => 'rewarded', 'completed_at' => now()]);
        $points = (int) setting('referral_reward_points', 150);
        $referral->update(['reward_points' => $points]);
        if ($points > 0) {
            $account = $this->accountFor($referral->referrer);
            LoyaltyTransaction::create([
                'loyalty_account_id' => $account->id,
                'points' => $points,
                'type' => 'referral',
                'reason' => 'پاداش معرفی دوست',
                'order_id' => $order->id,
                'is_test' => $order->is_test_transaction,
                'expires_at' => now()->addDays((int) setting('loyalty_points_expiry_days', 365)),
                'created_at' => now(),
            ]);
            if (! $order->is_test_transaction) {
                $this->recalculate($account);
            }
        }
    }
}
