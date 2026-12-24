<?php

namespace Tests\Feature;

use App\Models\LoyaltyAccount;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\Referral;
use App\Models\User;
use App\Services\LoyaltyService;
use App\Services\OrderService;
use Tests\TestCase;

class LoyaltyReversalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function customer(): User
    {
        return User::where('mobile', '09120000000')->firstOrFail();
    }

    private function realOrder(User $user, int $total = 20000000): Order
    {
        return Order::create([
            'order_number' => Order::generateNumber(),
            'user_id' => $user->id,
            'status' => 'payment_confirmed',
            'payment_status' => 'paid',
            'subtotal' => $total,
            'total' => $total,
            'is_test_transaction' => false,
            'paid_at' => now(),
        ]);
    }

    private function makeOrder(User $user, int $total = 20000000): Order
    {
        return Order::create([
            'order_number' => Order::generateNumber(),
            'user_id' => $user->id,
            'status' => 'payment_confirmed',
            'payment_status' => 'paid_test',
            'subtotal' => $total,
            'total' => $total,
            'is_test_transaction' => true,
            'paid_at' => now(),
        ]);
    }

    public function test_real_earned_points_are_reversed_after_full_refund_with_compensating_rows(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $loyalty->adjust($user, 500, 'هدیه تست');
        $order = $this->realOrder($user);
        $loyalty->redeem($user, 100, 100000, $order->id, false);
        $order->update(['loyalty_points_redeemed' => 100, 'loyalty_discount' => 50000]);
        $this->assertSame(200, $loyalty->earnForOrder($order->fresh(), false));
        $this->assertSame(600, $loyalty->realBalance($user));
        $earn = LoyaltyTransaction::where('order_id', $order->id)->where('type', 'earn')->firstOrFail();

        app(OrderService::class)->processRefund($order->fresh(), 'admin', 1, 'بازگشت کامل');

        $this->assertSame(500, $loyalty->realBalance($user));
        $account = LoyaltyAccount::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(500, (int) $account->points_balance);
        $this->assertSame(0, (int) $account->lifetime_points);
        $this->assertSame('standard', $account->tier_slug);

        // History is never deleted: original earn row stays and one negative reversal is appended.
        $this->assertNotNull(LoyaltyTransaction::find($earn->id));
        $reversal = LoyaltyTransaction::where('order_id', $order->id)->where('type', 'reversal')->firstOrFail();
        $this->assertSame(-200, (int) $reversal->points);
        $this->assertSame($earn->id, (int) $reversal->reversal_of_id);
        $this->assertSame('earn-reversal:order:'.$order->id, $reversal->idempotency_key);
        $this->assertSame(1, LoyaltyTransaction::where('order_id', $order->id)->where('type', 'reversal')->count());

        // Repeated refund must not duplicate the reversal or the redemption refund.
        app(OrderService::class)->processRefund($order->fresh(), 'admin', 1, 'تکرار');
        $this->assertSame(500, $loyalty->realBalance($user));
        $this->assertSame(1, LoyaltyTransaction::where('order_id', $order->id)->where('type', 'reversal')->count());
        $this->assertSame(1, LoyaltyTransaction::where('idempotency_key', 'redeem-refund:order:'.$order->id)->count());
        $this->assertSame(1, OrderRefund::where('order_id', $order->id)->where('type', 'real_payment')->count());
    }

    public function test_test_earned_points_are_reversed_only_in_test_ledger(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $loyalty->adjust($user, 500, 'هدیه تست');
        $order = $this->makeOrder($user);
        $this->assertSame(200, $loyalty->earnForOrder($order, true));
        $this->assertSame(500, $loyalty->realBalance($user));

        app(OrderService::class)->processRefund($order->fresh(), 'admin', 1, 'بازگشت آزمایشی');

        $this->assertSame(500, $loyalty->realBalance($user));
        $this->assertSame(0, LoyaltyTransaction::where('order_id', $order->id)->where('type', 'reversal')->where('is_test', false)->count());
        $reversal = LoyaltyTransaction::where('order_id', $order->id)->where('type', 'reversal')->where('is_test', true)->firstOrFail();
        $this->assertSame(-200, (int) $reversal->points);
        $this->assertSame(0, (int) LoyaltyAccount::where('user_id', $user->id)->value('lifetime_points'));
    }

    public function test_redeemed_points_are_restored_exactly_once_on_repeated_refunds(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $loyalty->adjust($user, 500, 'هدیه تست');
        $order = $this->realOrder($user);
        $loyalty->redeem($user, 100, 100000, $order->id, false);
        $order->update(['loyalty_points_redeemed' => 100, 'loyalty_discount' => 50000]);
        $this->assertSame(400, $loyalty->realBalance($user));

        $orders = app(OrderService::class);
        $orders->processRefund($order->fresh(), 'admin', 1, 'اول');
        $orders->processRefund($order->fresh(), 'admin', 1, 'دوم');
        $orders->processRefund($order->fresh(), 'admin', 1, 'سوم');

        $this->assertSame(500, $loyalty->realBalance($user));
        $this->assertSame(1, LoyaltyTransaction::where('idempotency_key', 'redeem-refund:order:'.$order->id)->count());
    }

    public function test_lifetime_points_and_tier_recalculate_down_after_refund(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $order = $this->realOrder($user, 200000000); // 2000 points => gold tier
        $this->assertSame(2000, $loyalty->earnForOrder($order, false));
        $account = LoyaltyAccount::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(2000, (int) $account->lifetime_points);
        $this->assertSame('gold', $account->tier_slug);

        app(OrderService::class)->processRefund($order->fresh(), 'admin', 1, 'بازگشت');
        $account->refresh();
        $this->assertSame(0, (int) $account->points_balance);
        $this->assertSame(0, (int) $account->lifetime_points);
        $this->assertSame('standard', $account->tier_slug);
    }

    public function test_two_orders_earning_points_for_same_customer_never_use_stale_balance(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $first = $this->realOrder($user);
        $second = $this->realOrder($user);
        $this->assertSame(200, $loyalty->earnForOrder($first, false));
        $this->assertSame(200, $loyalty->earnForOrder($second, false));
        $this->assertSame(400, $loyalty->realBalance($user));
        $this->assertSame(400, (int) LoyaltyAccount::where('user_id', $user->id)->value('points_balance'));

        app(OrderService::class)->processRefund($second->fresh(), 'admin', 1, 'بازگشت دوم');
        $this->assertSame(200, $loyalty->realBalance($user));
        $this->assertSame(200, (int) LoyaltyAccount::where('user_id', $user->id)->value('points_balance'));

        app(OrderService::class)->processRefund($first->fresh(), 'admin', 1, 'بازگشت اول');
        $this->assertSame(0, $loyalty->realBalance($user));
        $this->assertSame(0, (int) LoyaltyAccount::where('user_id', $user->id)->value('points_balance'));
        $this->assertSame(2, LoyaltyTransaction::whereIn('order_id', [$first->id, $second->id])->where('type', 'earn')->count());
        $this->assertSame(2, LoyaltyTransaction::whereIn('order_id', [$first->id, $second->id])->where('type', 'reversal')->count());
    }

    public function test_order_with_zero_earned_points_refunds_without_reversal_rows(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $order = $this->realOrder($user, 50000); // below 100000 rate => 0 points
        $this->assertSame(0, $loyalty->earnForOrder($order, false));
        app(OrderService::class)->processRefund($order->fresh(), 'admin', 1, 'بازگشت');
        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertSame(0, LoyaltyTransaction::where('order_id', $order->id)->where('type', 'reversal')->count());
        $this->assertSame(0, $loyalty->realBalance($user));
    }

    public function test_referral_reward_is_reversed_once_on_refund_and_never_reissued(): void
    {
        $referee = $this->customer();
        $referrer = User::create(['mobile' => '09125556677', 'name' => 'معرف', 'is_active' => true]);
        Referral::create(['referrer_id' => $referrer->id, 'referee_id' => $referee->id, 'code' => 'ELI-REF1', 'status' => 'pending']);
        $loyalty = app(LoyaltyService::class);
        $order = $this->realOrder($referee);
        $loyalty->earnForOrder($order, false);
        $loyalty->completeReferral($referee, $order->fresh());
        $this->assertSame(150, $loyalty->realBalance($referrer));
        $this->assertSame('rewarded', Referral::where('referee_id', $referee->id)->value('status'));

        $orders = app(OrderService::class);
        $orders->processRefund($order->fresh(), 'admin', 1, 'بازگشت');
        $orders->processRefund($order->fresh(), 'admin', 1, 'تکرار');

        $this->assertSame(0, $loyalty->realBalance($referrer));
        $this->assertSame('reversed', Referral::where('referee_id', $referee->id)->value('status'));
        $this->assertSame(1, LoyaltyTransaction::where('idempotency_key', 'referral-reversal:order:'.$order->id)->count());
        $this->assertSame(1, LoyaltyTransaction::where('order_id', $order->id)->where('type', 'referral')->count());

        // Re-running completion or a second order must not re-issue the reversed reward.
        $loyalty->completeReferral($referee, $order->fresh());
        $second = $this->realOrder($referee);
        $loyalty->completeReferral($referee, $second);
        $this->assertSame(0, $loyalty->realBalance($referrer));
    }

    public function test_spent_points_are_clawed_back_as_full_reversal_and_internal_debt(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $order = $this->realOrder($user);
        $loyalty->earnForOrder($order, false); // 200
        // Spend all 200 on another order.
        $second = $this->realOrder($user);
        $loyalty->redeem($user, 200, 100000, $second->id, false);
        $this->assertSame(0, $loyalty->realBalance($user));

        app(OrderService::class)->processRefund($order->fresh(), 'admin', 1, 'بازگشت');
        $this->assertSame(0, $loyalty->realBalance($user));
        $this->assertSame(200, $loyalty->debt($user));
        $this->assertSame(0, (int) LoyaltyAccount::where('user_id', $user->id)->value('points_balance'));
        $reversal = LoyaltyTransaction::where('order_id', $order->id)->where('type', 'reversal')->firstOrFail();
        $this->assertSame(-200, (int) $reversal->points);
    }
}
