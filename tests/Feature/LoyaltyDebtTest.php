<?php

namespace Tests\Feature;

use App\Models\LoyaltyAllocation;
use App\Models\LoyaltyLot;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\Referral;
use App\Models\User;
use App\Services\LoyaltyService;
use App\Services\OrderService;
use App\Services\SettingsService;
use Carbon\Carbon;
use Tests\TestCase;

class LoyaltyDebtTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function customer(string $mobile = '09120000000'): User
    {
        return User::where('mobile', $mobile)->firstOrFail();
    }

    private function realOrder(User $user, int $total = 20000000): Order
    {
        return Order::create([
            'order_number' => Order::generateNumber(), 'user_id' => $user->id,
            'status' => 'payment_confirmed', 'payment_status' => 'paid',
            'subtotal' => $total, 'total' => $total, 'is_test_transaction' => false, 'paid_at' => now(),
        ]);
    }

    private function makeTestOrder(User $user, int $total = 20000000): Order
    {
        return Order::create([
            'order_number' => Order::generateNumber(), 'user_id' => $user->id,
            'status' => 'payment_confirmed', 'payment_status' => 'paid_test',
            'subtotal' => $total, 'total' => $total, 'is_test_transaction' => true, 'paid_at' => now(),
        ]);
    }

    public function test_debt_is_repaid_by_future_earnings_before_becoming_spendable(): void
    {
        app(SettingsService::class)->set('loyalty_min_redeem_points', 10);
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $first = $this->realOrder($user); // 200 points
        $this->assertSame(200, $loyalty->earnForOrder($first, false));
        $spendOrder = $this->realOrder($user);
        $loyalty->redeem($user, 200, 100000, $spendOrder->id, false);
        app(OrderService::class)->processRefund($first->fresh(), 'admin', 1, 'بازگشت');
        $this->assertSame(200, $loyalty->debt($user));
        $this->assertSame(0, $loyalty->realBalance($user));
        $this->assertSame(0, $loyalty->maxRedeemable($user, 1000000)['points']);

        // 100 new points repay half of the debt; spendable stays zero.
        $second = $this->realOrder($user, 10000000);
        $this->assertSame(100, $loyalty->earnForOrder($second, false));
        $this->assertSame(100, $loyalty->debt($user));
        $this->assertSame(0, $loyalty->realBalance($user));
        $this->assertSame(0, $loyalty->maxRedeemable($user, 1000000)['points']);

        // Another 150 points clears 100 debt and leaves 50 spendable.
        $third = $this->realOrder($user, 15000000);
        $this->assertSame(150, $loyalty->earnForOrder($third, false));
        $this->assertSame(0, $loyalty->debt($user));
        $this->assertSame(50, $loyalty->realBalance($user));
        $this->assertSame(50, $loyalty->maxRedeemable($user, 1000000)['points']);
        $lots = LoyaltyLot::where('is_test', false)->where('points_remaining', '>', 0)->get();
        $this->assertSame(50, (int) $lots->sum('points_remaining'));
    }

    public function test_partial_spend_refund_claws_back_full_reward_and_keeps_debt_for_spent_part(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $order = $this->realOrder($user); // 200
        $loyalty->earnForOrder($order, false);
        $spend = $this->realOrder($user);
        $loyalty->redeem($user, 120, 100000, $spend->id, false);
        $this->assertSame(80, $loyalty->realBalance($user));

        app(OrderService::class)->processRefund($order->fresh(), 'admin', 1, 'بازگشت');
        $this->assertSame(0, $loyalty->realBalance($user));
        $this->assertSame(120, $loyalty->debt($user));
        $reversal = LoyaltyTransaction::where('idempotency_key', 'earn-reversal:order:'.$order->id)->firstOrFail();
        $this->assertSame(-200, (int) $reversal->points);
        $earnLot = LoyaltyLot::where('source_transaction_id', LoyaltyTransaction::where('idempotency_key', 'earn:order:'.$order->id)->value('id'))->firstOrFail();
        $this->assertSame(0, (int) $earnLot->points_remaining);
        $this->assertNotNull($earnLot->reversed_at);
        $this->assertGreaterThan(0, LoyaltyAllocation::where('loyalty_transaction_id', $reversal->id)->count());

        // Repeated refund is exactly-once.
        app(OrderService::class)->processRefund($order->fresh(), 'admin', 1, 'تکرار');
        $this->assertSame(120, $loyalty->debt($user));
        $this->assertSame(1, LoyaltyTransaction::where('idempotency_key', 'earn-reversal:order:'.$order->id)->count());
    }

    public function test_refund_absorbs_other_open_lots_before_leaving_residual_debt(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $first = $this->realOrder($user); // 200
        $second = $this->realOrder($user); // 200
        $loyalty->earnForOrder($first, false);
        $loyalty->earnForOrder($second, false);
        $spend = $this->realOrder($user);
        $loyalty->redeem($user, 200, 100000, $spend->id, false); // consumes first lot FIFO
        $this->assertSame(200, $loyalty->realBalance($user));

        // Refund first: spent 200 becomes debt and is absorbed by second open lot.
        app(OrderService::class)->processRefund($first->fresh(), 'admin', 1, 'بازگشت اول');
        $this->assertSame(0, $loyalty->realBalance($user));
        $this->assertSame(0, $loyalty->debt($user));
        $this->assertSame(0, (int) LoyaltyLot::where('is_test', false)->sum('points_remaining'));
        $this->assertSame(0, (int) LoyaltyTransaction::where('idempotency_key', 'redeem-refund:order:'.$spend->id)->count());
    }

    public function test_full_redemption_refund_restores_points_once_and_allocations_are_fifo(): void
    {
        Carbon::setTestNow(now()->startOfDay());
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        app(SettingsService::class)->set('loyalty_points_expiry_days', 30);
        $first = $this->realOrder($user); // 200, expires sooner
        $this->assertSame(200, $loyalty->earnForOrder($first, false));
        Carbon::setTestNow(now()->addDay());
        app(SettingsService::class)->set('loyalty_points_expiry_days', 365);
        $second = $this->realOrder($user); // 200, expires later
        $this->assertSame(200, $loyalty->earnForOrder($second, false));

        $spend = $this->realOrder($user);
        $loyalty->redeem($user, 250, 200000, $spend->id, false);
        $spend->update(['loyalty_points_redeemed' => 250, 'loyalty_discount' => 125000]);
        $redeemTxn = LoyaltyTransaction::where('idempotency_key', 'redeem:order:'.$spend->id)->firstOrFail();
        $allocs = LoyaltyAllocation::where('loyalty_transaction_id', $redeemTxn->id)->orderBy('loyalty_lot_id')->get();
        $this->assertCount(2, $allocs);
        $this->assertSame(200, (int) $allocs[0]->points);
        $this->assertSame(50, (int) $allocs[1]->points);
        $this->assertSame(150, $loyalty->realBalance($user));

        $orders = app(OrderService::class);
        $orders->processRefund($spend->fresh(), 'admin', 1, 'بازگشت');
        $orders->processRefund($spend->fresh(), 'admin', 1, 'تکرار');
        $this->assertSame(400, $loyalty->realBalance($user));
        $this->assertSame(1, LoyaltyTransaction::where('idempotency_key', 'redeem-refund:order:'.$spend->id)->count());
        $refundLot = LoyaltyLot::where('source_transaction_id', LoyaltyTransaction::where('idempotency_key', 'redeem-refund:order:'.$spend->id)->value('id'))->firstOrFail();
        $this->assertSame(250, (int) $refundLot->points_remaining);
    }

    public function test_referral_reward_clawback_creates_debt_when_spent_and_cannot_reissue(): void
    {
        $referee = $this->customer();
        $referrer = User::create(['mobile' => '09125556677', 'name' => 'معرف', 'is_active' => true]);
        Referral::create(['referrer_id' => $referrer->id, 'referee_id' => $referee->id, 'code' => 'ELI-REF2', 'status' => 'pending']);
        $loyalty = app(LoyaltyService::class);
        $order = $this->realOrder($referee);
        $loyalty->earnForOrder($order, false);
        $loyalty->completeReferral($referee, $order->fresh());
        $this->assertSame(150, $loyalty->realBalance($referrer));
        app(SettingsService::class)->set('loyalty_min_redeem_points', 10);
        $spend = $this->realOrder($referrer);
        $loyalty->redeem($referrer, 150, 100000, $spend->id, false);
        $this->assertSame(0, $loyalty->realBalance($referrer));

        app(OrderService::class)->processRefund($order->fresh(), 'admin', 1, 'بازگشت');
        $this->assertSame(150, $loyalty->debt($referrer));
        $this->assertSame(0, $loyalty->realBalance($referrer));
        $this->assertSame('reversed', Referral::where('referee_id', $referee->id)->value('status'));
        $loyalty->completeReferral($referee, $this->realOrder($referee));
        $this->assertSame(150, $loyalty->debt($referrer));
        $this->assertSame(0, $loyalty->realBalance($referrer));
    }

    public function test_test_ledger_reversal_and_debt_never_touch_real_ledger(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $loyalty->adjust($user, 500, 'هدیه');
        $testOrder = $this->makeTestOrder($user);
        $loyalty->earnForOrder($testOrder, true);
        app(SettingsService::class)->set('loyalty_min_redeem_points', 10);
        $spend = $this->makeTestOrder($user);
        $loyalty->redeem($user, 200, 100000, $spend->id, true);
        app(OrderService::class)->processRefund($testOrder->fresh(), 'admin', 1, 'آزمایشی');
        $this->assertSame(500, $loyalty->realBalance($user));
        $this->assertSame(0, $loyalty->debt($user));
        $this->assertSame(0, LoyaltyLot::where('is_test', false)->where('source_transaction_id', LoyaltyTransaction::where('idempotency_key', 'earn:order:'.$testOrder->id)->value('id'))->count());
        $this->assertSame(1, LoyaltyTransaction::where('idempotency_key', 'earn-reversal:order:'.$testOrder->id)->where('is_test', true)->count());
    }
}
