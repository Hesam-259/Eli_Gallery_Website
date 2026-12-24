<?php

namespace Tests\Feature;

use App\Livewire\Admin\Orders;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Product;
use App\Models\Role;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\CartService;
use App\Services\OrderService;
use App\Services\PaymentService;
use Livewire\Livewire;
use Tests\TestCase;

class OrderPrivacyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_internal_order_events_stay_private_after_admin_views_order(): void
    {
        $admin = User::where('email', 'admin@eli.test')->firstOrFail();
        $customer = User::where('mobile', '09120000000')->firstOrFail();
        $this->actingAs($customer);
        $product = Product::active()->whereHas('variants', fn ($q) => $q->where('stock_quantity', '>', 0))->firstOrFail();
        $variant = $product->variants()->where('stock_quantity', '>', 0)->firstOrFail();
        $cart = app(CartService::class);
        $cart->add($product->id, $variant->id, 1);
        $method = ShippingMethod::where('is_active', true)->firstOrFail();
        $order = app(OrderService::class)->placeOrder($cart->cart(), ['receiver_name' => 'تست'], $method, $customer, 0);
        $attempt = app(PaymentService::class)->start($order);
        app(PaymentService::class)->simulate($attempt, 'success');

        $secret = 'یادداشت داخلی محرمانه ۹۸۷۶';
        $event = app(OrderService::class)->addInternalEvent($order->fresh(), $secret, $admin->id);
        $this->assertFalse((bool) $event->is_customer_visible);

        Livewire::actingAs($admin)->test(Orders::class)->call('viewOrder', $order->id)->assertOk();
        $this->assertFalse((bool) $event->fresh()->is_customer_visible);
        $this->assertSame(0, OrderEvent::where('order_id', $order->id)->where('is_customer_visible', true)->where('note', 'like', '%'.$secret.'%')->count());

        // Customer-facing order page must not expose the private note.
        $this->actingAs($customer)->get('/account/orders/'.$order->id)->assertOk()->assertDontSee($secret);

        // Another customer cannot access the order or payment result (IDOR).
        $other = User::create(['mobile' => '09127778899', 'name' => 'دیگر', 'is_active' => true]);
        $this->actingAs($other)->get('/account/orders/'.$order->id)->assertForbidden();
        $this->actingAs($other)->get('/payment/result/'.$order->id)->assertForbidden();
    }

    public function test_admin_internal_note_action_creates_private_event(): void
    {
        $admin = User::where('email', 'admin@eli.test')->firstOrFail();
        $customer = User::where('mobile', '09120000000')->firstOrFail();
        $this->actingAs($customer);
        $product = Product::active()->whereHas('variants', fn ($q) => $q->where('stock_quantity', '>', 0))->firstOrFail();
        $variant = $product->variants()->where('stock_quantity', '>', 0)->firstOrFail();
        $cart = app(CartService::class);
        $cart->add($product->id, $variant->id, 1);
        $method = ShippingMethod::where('is_active', true)->firstOrFail();
        $order = app(OrderService::class)->placeOrder($cart->cart(), ['receiver_name' => 'تست'], $method, $customer, 0);

        Livewire::actingAs($admin)->test(Orders::class)
            ->call('viewOrder', $order->id)
            ->set('internalNote', 'بررسی انبار')
            ->call('addInternalNote')
            ->assertHasNoErrors();

        $this->assertSame(1, OrderEvent::where('order_id', $order->id)->where('is_customer_visible', false)->where('note', 'بررسی انبار')->count());
    }
}
