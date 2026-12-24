<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\ShippingMethod;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\CartService;
use App\Services\LoyaltyService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\SettingsService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ReturnWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function customer(): User
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $this->actingAs($user);

        return $user;
    }

    /**
     * Build a real paid order through the actual checkout/payment services and
     * move it to the requested status.
     */
    private function realOrder(User $user, string $status = 'delivered', ?Carbon $deliveredAt = null): array
    {
        $product = Product::active()->whereHas('variants', fn ($q) => $q->where('stock_quantity', '>', 2)->where('is_active', true))->firstOrFail();
        $variant = $product->variants()->where('is_active', true)->where('stock_quantity', '>', 2)->firstOrFail();
        $cart = app(CartService::class);
        $cart->add($product->id, $variant->id, 1);
        $method = ShippingMethod::where('is_active', true)->firstOrFail();
        $order = app(OrderService::class)->placeOrder($cart->cart(), ['receiver_name' => 'تست', 'province' => 'تهران', 'city' => 'تهران', 'address' => 'خیابان تست پلاک ۱'], $method, $user, 0);

        $order->update(['is_test_transaction' => false]);
        $attempt = app(PaymentService::class)->start($order->fresh());
        $attempt->update(['is_test' => false]);
        app(PaymentService::class)->simulate($attempt->fresh(), 'success');
        $order->refresh();

        $orders = app(OrderService::class);
        if ($status !== 'payment_confirmed') {
            $orders->transition($order, 'processing', 'admin', 1);
            $orders->transition($order->fresh(), 'preparing', 'admin', 1);
            $orders->transition($order->fresh(), 'ready_for_shipment', 'admin', 1);
            $orders->transition($order->fresh(), 'shipped', 'admin', 1, 'ارسال', 'TRK-RET-1');
            if ($status === 'delivered') {
                $orders->transition($order->fresh(), 'delivered', 'admin', 1);
                $order->refresh();
                $order->update(['delivered_at' => $deliveredAt ?: now()]);
            }
        }

        return [$order->fresh(), $product, $variant];
    }

    private function makeOrder(User $user, string $status = 'delivered'): array
    {
        $product = Product::active()->whereHas('variants', fn ($q) => $q->where('stock_quantity', '>', 2)->where('is_active', true))->firstOrFail();
        $variant = $product->variants()->where('is_active', true)->where('stock_quantity', '>', 2)->firstOrFail();
        $stockBefore = (int) $variant->stock_quantity;
        $cart = app(CartService::class);
        $cart->add($product->id, $variant->id, 1);
        $method = ShippingMethod::where('is_active', true)->firstOrFail();
        $order = app(OrderService::class)->placeOrder($cart->cart(), ['receiver_name' => 'تست', 'province' => 'تهران', 'city' => 'تهران', 'address' => 'خیابان تست پلاک ۱'], $method, $user, 0);
        $attempt = app(PaymentService::class)->start($order);
        app(PaymentService::class)->simulate($attempt, 'success');
        $order->refresh();
        $orders = app(OrderService::class);
        $orders->transition($order, 'processing', 'admin', 1);
        $orders->transition($order->fresh(), 'preparing', 'admin', 1);
        $orders->transition($order->fresh(), 'ready_for_shipment', 'admin', 1);
        $orders->transition($order->fresh(), 'shipped', 'admin', 1, 'ارسال', 'TRK-TEST-1');
        $orders->transition($order->fresh(), 'delivered', 'admin', 1);

        return [$order->fresh(), $product, $variant, $stockBefore];
    }

    private function postReturn(Order $order, string $reason = 'اندازه مناسب نیست و مرجوع می‌کنم'): TestResponse
    {
        return $this->post(route('account.orders.return', $order), ['reason' => $reason]);
    }

    public function test_return_request_is_rejected_while_order_is_only_shipped(): void
    {
        $user = $this->customer();
        [$order] = $this->realOrder($user, 'shipped');
        $this->assertSame('shipped', $order->status);

        $this->postReturn($order)->assertSessionHasErrors('reason');
        $this->assertSame(0, ReturnRequest::where('order_id', $order->id)->count());
        $this->get(route('account.orders.show', $order))->assertOk()->assertSee('فقط پس از تحویل سفارش ممکن است')->assertDontSee('action="'.route('account.orders.return', $order).'"', false);
    }

    public function test_delivered_order_inside_window_creates_single_pending_return(): void
    {
        $user = $this->customer();
        [$order] = $this->realOrder($user, 'delivered', now()->subDays(2));

        $this->postReturn($order)->assertSessionHasNoErrors();
        $return = ReturnRequest::where('order_id', $order->id)->firstOrFail();
        $this->assertSame('pending', $return->status);
        $this->assertTrue((bool) $return->active_lock);

        // A second request is blocked while the first one is active.
        $this->postReturn($order)->assertSessionHasErrors('reason');
        $this->assertSame(1, ReturnRequest::where('order_id', $order->id)->count());
        $this->get(route('account.orders.show', $order))->assertOk()->assertSee('در انتظار بررسی');
    }

    public function test_return_window_is_enforced_from_delivered_at_and_is_configurable(): void
    {
        $user = $this->customer();
        [$expired] = $this->realOrder($user, 'delivered', now()->subDays(8));
        $this->postReturn($expired)->assertSessionHasErrors('reason');
        $this->assertSame(0, ReturnRequest::where('order_id', $expired->id)->count());

        [$noDate] = $this->realOrder($user, 'delivered');
        $noDate->update(['delivered_at' => null]);
        $this->postReturn($noDate)->assertSessionHasErrors('reason');

        // Configurable setting: 3-day window rejects a 4-day-old delivery but accepts 2 days.
        app(SettingsService::class)->set('return_window_days', 3);
        [$fourDays] = $this->realOrder($user, 'delivered', now()->subDays(4));
        $this->postReturn($fourDays)->assertSessionHasErrors('reason');
        [$twoDays] = $this->realOrder($user, 'delivered', now()->subDays(2));
        $this->postReturn($twoDays)->assertSessionHasNoErrors();
        $this->assertSame(1, ReturnRequest::where('order_id', $twoDays->id)->count());
    }

    public function test_db_unique_active_lock_blocks_concurrent_duplicate_active_returns(): void
    {
        $user = $this->customer();
        [$order] = $this->realOrder($user, 'delivered');
        ReturnRequest::create(['order_id' => $order->id, 'user_id' => $user->id, 'reason' => 'اولین درخواست فعال', 'status' => 'pending', 'active_lock' => true]);

        $this->expectException(QueryException::class);
        ReturnRequest::create(['order_id' => $order->id, 'user_id' => $user->id, 'reason' => 'درخواست همزمان دوم', 'status' => 'pending', 'active_lock' => true]);
    }

    public function test_pending_return_cannot_be_completed_before_approval(): void
    {
        $user = $this->customer();
        [$order, , $variant] = $this->realOrder($user, 'delivered');
        $stockBefore = (int) $variant->fresh()->stock_quantity;
        $return = ReturnRequest::create(['order_id' => $order->id, 'user_id' => $user->id, 'reason' => 'مرجوعی تست', 'status' => 'pending', 'active_lock' => true]);

        try {
            app(OrderService::class)->completeReturn($return, 1);
            $this->fail('Pending return must not complete');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('return', $e->errors());
        }
        $this->assertSame('pending', $return->fresh()->status);
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame($stockBefore, (int) $variant->fresh()->stock_quantity);
        $this->assertSame(0, OrderRefund::where('order_id', $order->id)->count());
    }

    public function test_rejecting_return_restores_previous_status_and_allows_resubmission(): void
    {
        $user = $this->customer();
        [$order] = $this->realOrder($user, 'delivered');
        $this->postReturn($order);
        $return = ReturnRequest::where('order_id', $order->id)->firstOrFail();
        $orders = app(OrderService::class);
        $orders->approveReturn($return, 1);
        $this->assertSame('return_requested', $order->fresh()->status);

        $orders->rejectReturn($return->fresh(), 1);
        $this->assertSame('rejected', $return->fresh()->status);
        $this->assertNull($return->fresh()->active_lock);
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame(0, OrderRefund::where('order_id', $order->id)->count());

        // Policy: a rejected request may be resubmitted once while inside the window.
        $this->postReturn($order, 'درخواست مجدد پس از رد شدن')->assertSessionHasNoErrors();
        $this->assertSame(2, ReturnRequest::where('order_id', $order->id)->count());
        $this->assertSame(1, ReturnRequest::where('order_id', $order->id)->where('status', 'pending')->count());
    }

    public function test_rejecting_return_from_legacy_shipped_order_restores_shipped_not_delivered(): void
    {
        $user = $this->customer();
        [$order] = $this->realOrder($user, 'shipped');
        $return = ReturnRequest::create(['order_id' => $order->id, 'user_id' => $user->id, 'reason' => 'درخواست قدیمی', 'status' => 'pending', 'active_lock' => true]);
        $orders = app(OrderService::class);
        $orders->approveReturn($return, 1);
        $this->assertSame('return_requested', $order->fresh()->status);
        $orders->rejectReturn($return->fresh(), 1);
        $this->assertSame('shipped', $order->fresh()->status);
        $this->assertNull($order->fresh()->delivered_at);
    }

    public function test_completed_return_restores_stock_gift_card_and_loyalty_exactly_once(): void
    {
        $user = $this->customer();
        app(LoyaltyService::class)->adjust($user, 500, 'هدیه تست');
        [$order, , $variant] = $this->realOrder($user, 'delivered');
        $stockAfterPayment = (int) $variant->fresh()->stock_quantity;
        $qty = (int) StockReservation::where('order_id', $order->id)->value('quantity');

        // Real redeemed loyalty points on this order.
        $loyalty = app(LoyaltyService::class);
        $loyalty->redeem($user, 100, 100000, $order->id, false);
        $order->update(['loyalty_points_redeemed' => 100, 'loyalty_discount' => 50000]);
        // Real gift-card usage on this order.
        $gift = GiftCard::create(['code' => 'GIFT-RET-1', 'initial_balance' => 200000, 'balance' => 150000, 'is_active' => true]);
        GiftCardTransaction::create(['gift_card_id' => $gift->id, 'order_id' => $order->id, 'user_id' => $user->id, 'amount' => -50000, 'type' => 'redeem', 'is_test' => false, 'created_at' => now()]);
        $order->update(['gift_card_amount' => 50000]);

        $this->postReturn($order);
        $return = ReturnRequest::where('order_id', $order->id)->firstOrFail();
        $orders = app(OrderService::class);
        $orders->approveReturn($return, 1);
        $this->assertSame($stockAfterPayment, (int) $variant->fresh()->stock_quantity, 'Stock must not be restocked before physical receipt');

        $earned = (int) $order->fresh()->loyalty_points_earned;
        $this->assertGreaterThan(0, $earned);
        $orders->completeReturn($return->fresh(), 1);
        $this->assertSame('completed', $return->fresh()->status);
        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame($stockAfterPayment + $qty, (int) $variant->fresh()->stock_quantity);
        $this->assertSame(200000, (int) $gift->fresh()->balance);
        $this->assertSame(500, $loyalty->realBalance($user)); // 500 + earned - 100 + 100 refunded - earned reversed
        $this->assertSame(0, (int) LoyaltyAccount::where('user_id', $user->id)->value('lifetime_points'));
        $this->assertSame(1, GiftCardTransaction::where('order_id', $order->id)->where('type', 'refund')->count());
        $this->assertSame(1, LoyaltyTransaction::where('idempotency_key', 'redeem-refund:order:'.$order->id)->count());
        $this->assertSame(1, LoyaltyTransaction::where('idempotency_key', 'earn-reversal:order:'.$order->id)->count());

        // Repeating completion is fully idempotent.
        $orders->completeReturn($return->fresh(), 1);
        $orders->processRefund($order->fresh(), 'admin', 1, 'تکرار');
        $this->assertSame($stockAfterPayment + $qty, (int) $variant->fresh()->stock_quantity);
        $this->assertSame(200000, (int) $gift->fresh()->balance);
        $this->assertSame(500, $loyalty->realBalance($user));
        $this->assertSame(1, OrderRefund::where('order_id', $order->id)->where('type', 'real_payment')->count());
    }

    public function test_test_order_return_never_changes_real_inventory_or_balances(): void
    {
        $user = $this->customer();
        app(LoyaltyService::class)->adjust($user, 500, 'هدیه تست');
        [$order, $product, $variant, $stockBefore] = $this->makeOrder($user);
        $soldBefore = (int) $product->fresh()->sold_count;
        $this->assertTrue((bool) $order->fresh()->is_test_transaction);

        $this->postReturn($order)->assertSessionHasNoErrors();
        $return = ReturnRequest::where('order_id', $order->id)->firstOrFail();
        $orders = app(OrderService::class);
        $orders->approveReturn($return, 1);
        $orders->completeReturn($return->fresh(), 1);

        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame($stockBefore, (int) $variant->fresh()->stock_quantity);
        $this->assertSame($soldBefore, (int) $product->fresh()->sold_count);
        $this->assertSame(500, app(LoyaltyService::class)->realBalance($user));
        $this->assertSame(1, OrderRefund::where('order_id', $order->id)->where('type', 'test')->count());
        $this->assertSame(0, OrderRefund::where('order_id', $order->id)->where('type', 'real_payment')->count());
        $this->assertSame(0, LoyaltyTransaction::where('order_id', $order->id)->where('type', 'reversal')->where('is_test', false)->count());
    }
}
