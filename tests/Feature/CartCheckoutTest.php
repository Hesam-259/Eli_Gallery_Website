<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\CartService;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CartCheckoutTest extends TestCase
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

    private function firstVariantProduct(): array
    {
        $product = Product::active()->whereHas('variants', fn ($q) => $q->where('stock_quantity', '>', 2)->where('is_active', true))->firstOrFail();
        $variant = $product->variants()->where('stock_quantity', '>', 2)->where('is_active', true)->firstOrFail();

        return [$product, $variant];
    }

    public function test_add_to_cart_and_totals_recalculated_server_side(): void
    {
        $this->customer();
        [$product, $variant] = $this->firstVariantProduct();
        $cart = app(CartService::class);
        $item = $cart->add($product->id, $variant->id, 2);
        $this->assertSame(2, $item->quantity);
        $totals = $cart->totals();
        $expected = ($product->price + $variant->price_adjustment) * 2;
        $this->assertSame($expected, $totals['subtotal']);
        $this->assertSame(2, $totals['quantity']);
    }

    public function test_quantity_above_stock_is_rejected(): void
    {
        $this->customer();
        $product = Product::active()->whereHas('variants', fn ($q) => $q->where('stock_quantity', '>', 0))->firstOrFail();
        $variant = $product->variants()->where('stock_quantity', '>', 0)->firstOrFail();
        $variant->update(['stock_quantity' => 1]);
        $this->expectException(ValidationException::class);
        app(CartService::class)->add($product->id, $variant->id, 2);
    }

    public function test_coupon_welcome10_is_applied(): void
    {
        $this->customer();
        [$product, $variant] = $this->firstVariantProduct();
        $cart = app(CartService::class);
        $cart->add($product->id, $variant->id, 1);
        $result = $cart->applyCoupon('WELCOME10');
        $this->assertTrue($result['ok'], $result['message']);
        $totals = $cart->totals();
        $this->assertGreaterThan(0, $totals['discount']);
        $this->assertGreaterThan(0, $totals['discount']);
    }

    public function test_full_checkout_with_test_payment_is_idempotent_and_not_real_revenue(): void
    {
        $user = $this->customer();
        [$product, $variant] = $this->firstVariantProduct();
        $stockBefore = $variant->stock_quantity;
        $soldBefore = (int) $product->sold_count;
        $cart = app(CartService::class);
        $cart->add($product->id, $variant->id, 2);
        $cartModel = $cart->cart();
        $method = ShippingMethod::where('is_active', true)->firstOrFail();
        $order = app(OrderService::class)->placeOrder($cartModel, ['receiver_name' => 'تست', 'province' => 'تهران', 'city' => 'تهران', 'address' => 'خیابان تست پلاک ۱'], $method, $user);

        $this->assertSame('awaiting_payment', $order->status);
        $this->assertSame('unpaid', $order->payment_status);
        $attempt = app(PaymentService::class)->start($order);
        $this->assertTrue($attempt->is_test);
        $this->assertSame('pending', $attempt->status);

        $result = app(PaymentService::class)->simulate($attempt, 'success');
        $this->assertSame('success', $result['status']);
        $order->refresh();
        $this->assertSame('payment_confirmed', $order->status);
        $this->assertSame('paid_test', $order->payment_status);
        $this->assertTrue($order->is_test_transaction);

        // Sandbox policy: a test payment must NOT consume real stock or increase real sold_count.
        $this->assertSame($stockBefore, $variant->fresh()->stock_quantity);
        $this->assertSame($soldBefore, (int) $product->fresh()->sold_count);
        $this->assertSame(0, (int) $variant->fresh()->reserved_quantity);

        // Duplicate callback must not double-apply.
        $again = app(PaymentService::class)->simulate($attempt->fresh(), 'success');
        $this->assertTrue($again['duplicate']);
        $this->assertSame($stockBefore, $variant->fresh()->stock_quantity);
        $this->assertSame(1, Order::where('id', $order->id)->count());

        // New orders have no loyalty fields and the schema has no loyalty tables.
        $this->assertFalse(Schema::hasTable('loyalty_transactions'));
    }

    public function test_failed_payment_keeps_order_awaiting_and_expired_cancels_with_restock(): void
    {
        $user = $this->customer();
        [$product, $variant] = $this->firstVariantProduct();
        $stockBefore = $variant->stock_quantity;
        $cart = app(CartService::class);
        $cart->add($product->id, $variant->id, 1);
        $method = ShippingMethod::where('is_active', true)->firstOrFail();
        $order = app(OrderService::class)->placeOrder($cart->cart(), ['receiver_name' => 'تست'], $method, $user);
        $attempt = app(PaymentService::class)->start($order);

        $this->assertSame('failed', app(PaymentService::class)->simulate($attempt, 'failed')['status']);
        $this->assertSame('awaiting_payment', $order->fresh()->status);

        // Expire the pending attempt then simulate on a new one: order cancelled, reservation released.
        PaymentAttempt::whereKey($attempt->id)->update(['status' => 'pending']);
        $this->assertSame('expired', app(PaymentService::class)->simulate($attempt->fresh(), 'expired')['status']);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertSame($stockBefore, $variant->fresh()->stock_quantity);
    }

    public function test_cancelled_unpaid_order_preserves_coupon_quota_and_gift_card(): void
    {
        $user = $this->customer();
        [$product, $variant] = $this->firstVariantProduct();
        $cart = app(CartService::class);
        $cart->add($product->id, $variant->id, 1);
        $cart->applyCoupon('WELCOME10');
        $gift = GiftCard::create(['code' => 'GIFT-CANCEL-1', 'initial_balance' => 100000, 'balance' => 100000, 'is_active' => true]);
        $cart->applyGiftCard($gift->code);
        $method = ShippingMethod::where('is_active', true)->firstOrFail();
        $order = app(OrderService::class)->placeOrder($cart->cart(), ['receiver_name' => 'تست'], $method, $user);
        $this->assertSame(100000, (int) $order->gift_card_amount);
        $this->assertSame(100000, (int) $gift->fresh()->balance, 'Test order never consumes real gift card balance');
        $this->assertSame(1, GiftCardTransaction::where('order_id', $order->id)->where('is_test', true)->where('type', 'redeem')->count());
        $this->assertSame(0, GiftCardTransaction::where('order_id', $order->id)->where('is_test', false)->count());

        app(OrderService::class)->cancelUnpaidOrder($order, 'تست لغو');
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(100000, (int) $gift->fresh()->balance);
        $this->assertSame(0, GiftCardTransaction::where('order_id', $order->id)->where('type', 'refund')->count());
        $coupon = Coupon::where('code', 'WELCOME10')->first();
        $this->assertSame(0, (int) $coupon->fresh()->used_count);
        $this->assertSame(0, (int) CouponUsage::where('order_id', $order->id)->where('is_test', false)->count());
        // Repeated cancellation must be harmless.
        app(OrderService::class)->cancelUnpaidOrder($order->fresh(), 'تکرار');
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(1, OrderEvent::where('order_id', $order->id)->where('to_status', 'cancelled')->count());
    }

    public function test_payment_gateway_page_and_callback_flow(): void
    {
        $user = $this->customer();
        [$product, $variant] = $this->firstVariantProduct();
        $cart = app(CartService::class);
        $cart->add($product->id, $variant->id, 1);
        $method = ShippingMethod::where('is_active', true)->firstOrFail();
        $order = app(OrderService::class)->placeOrder($cart->cart(), ['receiver_name' => 'تست'], $method, $user);
        $attempt = app(PaymentService::class)->start($order);

        $this->get('/payment/test/'.$attempt->reference)->assertOk()->assertSee('آزمایشی');

        // Another user cannot access this payment page.
        $other = User::create(['mobile' => '09129999999', 'is_active' => true]);
        $this->actingAs($other)->get('/payment/test/'.$attempt->reference)->assertForbidden();

        $this->actingAs($user)->post('/payment/test/'.$attempt->reference, ['outcome' => 'success'])
            ->assertRedirect(route('payment.result', $order));
        $this->get('/payment/result/'.$order->id)->assertOk();
        $this->get('/account/orders/'.$order->id)->assertOk()->assertSee($order->order_number);
    }
}
