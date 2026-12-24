<?php

namespace Tests\Feature;

use App\Models\LoyaltyAllocation;
use App\Models\LoyaltyLot;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\User;
use App\Services\LoyaltyService;
use App\Services\OrderService;
use App\Services\SettingsService;
use Tests\TestCase;

class LoyaltyExpirationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        app(SettingsService::class)->set('loyalty_min_redeem_points', 10);
        app(SettingsService::class)->set('loyalty_points_expiry_days', 30);
    }

    private function customer(): User
    {
        return User::where('mobile', '09120000000')->firstOrFail();
    }

    private function realOrder(User $user, int $total = 10000000): Order
    {
        return Order::create([
            'order_number' => Order::generateNumber(), 'user_id' => $user->id,
            'status' => 'payment_confirmed', 'payment_status' => 'paid',
            'subtotal' => $total, 'total' => $total, 'is_test_transaction' => false, 'paid_at' => now(),
        ]);
    }

    private function makeTestOrder(User $user, int $total = 10000000): Order
    {
        return Order::create([
            'order_number' => Order::generateNumber(), 'user_id' => $user->id,
            'status' => 'payment_confirmed', 'payment_status' => 'paid_test',
            'subtotal' => $total, 'total' => $total, 'is_test_transaction' => true, 'paid_at' => now(),
        ]);
    }

    private function makeLotExpired(Order $order, bool $isTest = false): LoyaltyLot
    {
        $txn = LoyaltyTransaction::where('idempotency_key', 'earn:order:'.$order->id)->where('is_test', $isTest)->firstOrFail();
        $lot = LoyaltyLot::where('source_transaction_id', $txn->id)->firstOrFail();
        $lot->update(['expires_at' => now()->subDay()]);

        return $lot->fresh();
    }

    public function test_expiration_only_removes_unspent_remainder_after_partial_redemption(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $order = $this->realOrder($user, 10000000); // 100 points
        $loyalty->earnForOrder($order, false);
        $spend = $this->realOrder($user);
        $loyalty->redeem($user, 60, 100000, $spend->id, false);
        $lot = $this->makeLotExpired($order);

        $this->assertSame(1, $loyalty->expirePoints());
        $lot->refresh();
        $this->assertSame(0, (int) $lot->points_remaining);
        $this->assertSame(40, (int) $lot->points_expired);
        $expire = LoyaltyTransaction::where('type', 'expire')->firstOrFail();
        $this->assertSame(40, (int) $expire->points);
        $this->assertSame(0, $loyalty->realBalance($user));
        $this->assertSame(0, $loyalty->debt($user));

        // Second run never expires again.
        $this->assertSame(0, $loyalty->expirePoints());
        $this->assertSame(1, LoyaltyTransaction::where('type', 'expire')->count());
    }

    public function test_fully_redeemed_lot_is_not_expired(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $order = $this->realOrder($user);
        $loyalty->earnForOrder($order, false);
        $spend = $this->realOrder($user);
        $loyalty->redeem($user, 100, 100000, $spend->id, false);
        $this->makeLotExpired($order);

        $this->assertSame(0, $loyalty->expirePoints());
        $this->assertSame(0, LoyaltyTransaction::where('type', 'expire')->count());
        $this->assertSame(0, (int) LoyaltyLot::where('is_test', false)->sum('points_remaining'));
    }

    public function test_multiple_source_lots_expire_only_their_own_remainder(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $older = $this->realOrder($user, 10000000); // 100
        app(SettingsService::class)->set('loyalty_points_expiry_days', 30);
        $loyalty->earnForOrder($older, false);
        app(SettingsService::class)->set('loyalty_points_expiry_days', 365);
        $newer = $this->realOrder($user, 10000000); // 100
        $loyalty->earnForOrder($newer, false);
        $spend = $this->realOrder($user);
        $loyalty->redeem($user, 150, 100000, $spend->id, false); // consumes older 100 + newer 50
        $olderLot = $this->makeLotExpired($older);
        $newerLot = $this->makeLotExpired($newer);

        $this->assertSame(1, $loyalty->expirePoints());
        $this->assertSame(0, (int) $olderLot->fresh()->points_remaining);
        $this->assertSame(0, (int) $olderLot->fresh()->points_expired);
        $this->assertSame(0, (int) $newerLot->fresh()->points_remaining);
        $this->assertSame(50, (int) $newerLot->fresh()->points_expired);
        $this->assertSame(50, (int) LoyaltyTransaction::where('type', 'expire')->sum('points'));
        $this->assertSame(0, $loyalty->realBalance($user));
    }

    public function test_refund_after_partial_expiry_reverses_only_unexpired_points(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $order = $this->realOrder($user, 10000000); // 100
        $loyalty->earnForOrder($order, false);
        $spend = $this->realOrder($user);
        $loyalty->redeem($user, 60, 100000, $spend->id, false);
        $this->makeLotExpired($order);
        $this->assertSame(1, $loyalty->expirePoints()); // 40 expired

        app(OrderService::class)->processRefund($order->fresh(), 'admin', 1, 'بازگشت');
        $reversal = LoyaltyTransaction::where('idempotency_key', 'earn-reversal:order:'.$order->id)->firstOrFail();
        $this->assertSame(-60, (int) $reversal->points);
        $this->assertSame(60, $loyalty->debt($user));
        $this->assertSame(0, $loyalty->realBalance($user));
        // Total points accounted: 60 redeemed + 40 expired + 60 reversal = 160? Ledger:
        // +100 earn -60 redeem -40 expire -60 reversal = -60 debt = 60 spent obligation.
        $this->assertSame(1, LoyaltyTransaction::where('type', 'expire')->count());
        $this->assertSame(1, LoyaltyTransaction::where('type', 'reversal')->count());
        $this->assertSame(0, LoyaltyLot::where('is_test', false)->where('points_remaining', '>', 0)->count());
    }

    public function test_refund_then_expiration_does_not_expire_reversed_lot(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $order = $this->realOrder($user, 10000000);
        $loyalty->earnForOrder($order, false);
        $spend = $this->realOrder($user);
        $loyalty->redeem($user, 60, 100000, $spend->id, false);
        $this->makeLotExpired($order);

        app(OrderService::class)->processRefund($order->fresh(), 'admin', 1, 'بازگشت');
        $this->assertSame(-100, (int) LoyaltyTransaction::where('type', 'reversal')->value('points'));
        $this->assertSame(60, $loyalty->debt($user));
        $this->assertSame(0, $loyalty->expirePoints());
        $this->assertSame(0, LoyaltyTransaction::where('type', 'expire')->count());
        $this->assertSame(0, (int) LoyaltyLot::where('is_test', false)->sum('points_remaining'));
    }

    public function test_test_points_expire_only_in_test_ledger(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $loyalty->adjust($user, 500, 'هدیه');
        $order = $this->makeTestOrder($user);
        $loyalty->earnForOrder($order, true);
        $this->makeLotExpired($order, true);

        $this->assertSame(1, $loyalty->expirePoints());
        $this->assertSame(500, $loyalty->realBalance($user));
        $this->assertSame(0, $loyalty->debt($user));
        $this->assertSame(1, LoyaltyTransaction::where('type', 'expire')->where('is_test', true)->count());
        $this->assertSame(0, LoyaltyTransaction::where('type', 'expire')->where('is_test', false)->count());
        $this->assertSame(0, (int) LoyaltyLot::where('is_test', true)->sum('points_remaining'));
        $this->assertSame(500, (int) LoyaltyLot::where('is_test', false)->sum('points_remaining'));
    }

    public function test_point_cannot_be_both_redeemed_and_expired(): void
    {
        $user = $this->customer();
        $loyalty = app(LoyaltyService::class);
        $order = $this->realOrder($user);
        $loyalty->earnForOrder($order, false);
        $spend = $this->realOrder($user);
        $loyalty->redeem($user, 30, 100000, $spend->id, false);
        $this->makeLotExpired($order);
        $loyalty->expirePoints();

        $lot = LoyaltyLot::where('source_transaction_id', LoyaltyTransaction::where('idempotency_key', 'earn:order:'.$order->id)->value('id'))->firstOrFail();
        $this->assertSame((int) $lot->points_original, (int) $lot->points_expired + (int) LoyaltyAllocation::where('loyalty_lot_id', $lot->id)->whereHas('transaction', fn ($q) => $q->where('type', 'redeem'))->sum('points'));
    }
}
