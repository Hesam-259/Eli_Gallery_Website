<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\OrderEvent;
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
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SandboxIsolationTest extends TestCase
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

    private function placeTestOrder(User $user, ?GiftCard $gift = null, bool $coupon = false, int $redeem = 0): array
    {
        $product = Product::active()->whereHas('variants', fn ($q) => $q->where('stock_quantity', '>', 2)->where('is_active', true))->firstOrFail();
        $variant = $product->variants()->where('is_active', true)->where('stock_quantity', '>', 2)->firstOrFail();
        $cart = app(CartService::class);
        $cart->add($product->id, $variant->id, 1);
        if ($coupon) {
            $this->assertTrue($cart->applyCoupon('WELCOME10')['ok']);
        }
        if ($gift) {
            $this->assertTrue($cart->applyGiftCard($gift->code)['ok']);
        }
        $method = ShippingMethod::where('is_active', true)->firstOrFail();
        $order = app(OrderService::class)->placeOrder($cart->cart(), ['receiver_name' => 'تست', 'province' => 'تهران', 'city' => 'تهران', 'address' => 'خیابان تست پلاک ۱'], $method, $user, $redeem);

        return [$order, $product, $variant];
    }

    public function test_test_transaction_does_not_consume_real_inventory_coupon_giftcard_or_loyalty(): void
    {
        $user = $this->customer();
        app(LoyaltyService::class)->adjust($user, 500, 'هدیه تست', null, null, false);
        $gift = GiftCard::create(['code' => 'GIFT-TEST-100', 'initial_balance' => 100000, 'balance' => 100000, 'is_active' => true]);

        [$order, $product, $variant] = $this->placeTestOrder($user, $gift, true, 100);
        $stockBefore = $variant->stock_quantity;
        $soldBefore = (int) $product->sold_count;

        $this->assertTrue($order->is_test_transaction);
        $this->assertSame('unpaid', $order->payment_status);
        $this->assertSame(100, $order->loyalty_points_redeemed);
        $this->assertGreaterThan(0, $order->gift_card_amount);

        // Sandbox policy: real balances and quotas are untouched even at placement.
        $this->assertSame(500, app(LoyaltyService::class)->realBalance($user));
        $this->assertSame(0, (int) Coupon::where('code', 'WELCOME10')->value('used_count'));
        $this->assertSame(1, CouponUsage::where('order_id', $order->id)->where('is_test', true)->count());
        $this->assertSame(0, CouponUsage::where('order_id', $order->id)->where('is_test', false)->count());
        $this->assertSame(100000, (int) $gift->fresh()->balance);
        $this->assertSame(1, GiftCardTransaction::where('order_id', $order->id)->where('is_test', true)->where('type', 'redeem')->count());
        $this->assertSame(0, GiftCardTransaction::where('order_id', $order->id)->where('is_test', false)->count());

        $attempt = app(PaymentService::class)->start($order);
        $this->assertTrue($attempt->is_test);
        $result = app(PaymentService::class)->simulate($attempt, 'success');
        $this->assertSame('success', $result['status']);
        $this->assertSame('paid_test', $order->fresh()->payment_status);

        // Payment success in test mode must not decrement stock, increment sold_count,
        // consume real coupon quota, consume gift-card balance or credit real points.
        $this->assertSame($stockBefore, $variant->fresh()->stock_quantity);
        $this->assertSame(0, (int) $variant->fresh()->reserved_quantity);
        $this->assertSame($soldBefore, (int) $product->fresh()->sold_count);
        $this->assertSame(0, (int) Coupon::where('code', 'WELCOME10')->value('used_count'));
        $this->assertSame(100000, (int) $gift->fresh()->balance);
        $this->assertSame(500, app(LoyaltyService::class)->realBalance($user));
        $this->assertGreaterThan(0, (int) LoyaltyTransaction::where('order_id', $order->id)->where('is_test', true)->count());

        // Duplicate callback must not double-apply any side effect.
        $again = app(PaymentService::class)->simulate($attempt->fresh(), 'success');
        $this->assertTrue($again['duplicate']);
        $this->assertSame($stockBefore, $variant->fresh()->stock_quantity);
        $this->assertSame(500, app(LoyaltyService::class)->realBalance($user));
        $this->assertSame(1, OrderEvent::where('order_id', $order->id)->where('to_status', 'payment_confirmed')->count());
    }

    public function test_refund_is_idempotent_and_preserves_coupon_history(): void
    {
        $user = $this->customer();
        [$order, $product, $variant] = $this->placeTestOrder($user, null, true, 0);
        $attempt = app(PaymentService::class)->start($order);
        app(PaymentService::class)->simulate($attempt, 'success');
        $order->refresh();

        $first = app(OrderService::class)->processRefund($order, 'admin', 1, 'تست بازگشت');
        $this->assertSame('refunded', $first->status);
        $this->assertSame('refunded', $first->payment_status);
        $this->assertSame(1, OrderRefund::where('order_id', $order->id)->count());
        $this->assertSame(1, OrderRefund::where('order_id', $order->id)->where('type', 'test')->count());

        $second = app(OrderService::class)->processRefund($order->fresh(), 'admin', 1, 'تکرار');
        $this->assertSame('refunded', $second->status);
        $this->assertSame(1, OrderRefund::where('order_id', $order->id)->count());
        $this->assertSame(1, OrderEvent::where('order_id', $order->id)->where('to_status', 'refunded')->count());
        // Coupon usage history is preserved (not deleted, not double counted).
        $this->assertSame(1, CouponUsage::where('order_id', $order->id)->count());
        $this->assertSame(0, (int) Coupon::where('code', 'WELCOME10')->value('used_count'));
        // Test order refund must not alter real stock.
        $this->assertSame($variant->stock_quantity, $variant->fresh()->stock_quantity);
    }

    public function test_real_order_refund_restores_stock_and_is_idempotent(): void
    {
        $user = $this->customer();
        [$order, $product, $variant] = $this->placeTestOrder($user);
        $attempt = app(PaymentService::class)->start($order);
        app(PaymentService::class)->simulate($attempt, 'success');

        // Simulate a real paid, delivered order whose committed stock left the shelf.
        $reservation = StockReservation::where('order_id', $order->id)->firstOrFail();
        $qty = (int) $reservation->quantity;
        $stockAfterCommit = $variant->fresh()->stock_quantity - $qty;
        $variant->update(['stock_quantity' => $stockAfterCommit, 'reserved_quantity' => 0]);
        $reservation->update(['committed_at' => now(), 'released_at' => null]);
        $order->update(['is_test_transaction' => false, 'payment_status' => 'paid', 'status' => 'delivered', 'paid_at' => now()]);

        $return = ReturnRequest::create(['order_id' => $order->id, 'user_id' => $user->id, 'reason' => 'اندازه مناسب نیست', 'status' => 'pending']);
        $service = app(OrderService::class);
        $service->approveReturn($return, 1);
        $this->assertSame('return_requested', $order->fresh()->status);

        $service->completeReturn($return->fresh(), 1);
        $this->assertSame('completed', $return->fresh()->status);
        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertSame($stockAfterCommit + $qty, $variant->fresh()->stock_quantity);
        $this->assertSame(1, OrderRefund::where('order_id', $order->id)->where('type', 'real_payment')->count());

        // Repeating completion must not restock or refund a second time.
        $service->completeReturn($return->fresh(), 1);
        $this->assertSame($stockAfterCommit + $qty, $variant->fresh()->stock_quantity);
        $this->assertSame(1, OrderRefund::where('order_id', $order->id)->where('type', 'real_payment')->count());
    }

    public function test_rejected_return_does_not_refund_or_restock(): void
    {
        $user = $this->customer();
        [$order, $product, $variant] = $this->placeTestOrder($user);
        $attempt = app(PaymentService::class)->start($order);
        app(PaymentService::class)->simulate($attempt, 'success');
        $return = ReturnRequest::create(['order_id' => $order->id, 'user_id' => $user->id, 'reason' => 'تست', 'status' => 'pending']);
        app(OrderService::class)->rejectReturn($return, 1);
        $this->assertSame('rejected', $return->fresh()->status);
        $this->assertSame(0, OrderRefund::where('order_id', $order->id)->count());
        $this->expectException(ValidationException::class);
        app(OrderService::class)->completeReturn($return->fresh(), 1);
    }
}
