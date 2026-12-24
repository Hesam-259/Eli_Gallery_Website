<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\CartService;
use App\Services\ShippingService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ShippingAndCartTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function shippingMethod(array $attrs): ShippingMethod
    {
        return ShippingMethod::create(array_merge([
            'name' => 'روش تست', 'description' => 'تست', 'type' => 'flat', 'base_cost' => 50000,
            'per_unit_cost' => 0, 'free_shipping_threshold' => null, 'min_order_total' => null,
            'regions' => null, 'eta_min_days' => 1, 'eta_max_days' => 3, 'is_active' => true, 'sort_order' => 99,
        ], $attrs));
    }

    public function test_tehran_only_shipping_is_rejected_for_other_provinces(): void
    {
        $tehran = $this->shippingMethod(['name' => 'پیک تهران تست', 'regions' => 'تهران']);
        $shipping = app(ShippingService::class);
        $this->assertTrue($tehran->fresh()->availableForProvince('تهران'));
        $this->assertFalse($tehran->fresh()->availableForProvince('اصفهان'));
        $this->assertFalse($tehran->fresh()->availableForProvince(null));

        $options = $shipping->options('اصفهان', 1000000, 1);
        $this->assertFalse($options->contains('id', $tehran->id));

        $this->expectException(ValidationException::class);
        $shipping->assertEligible($tehran, 'اصفهان', 1000000, 1);
    }

    public function test_minimum_order_total_is_enforced(): void
    {
        $method = $this->shippingMethod(['min_order_total' => 500000]);
        $shipping = app(ShippingService::class);
        $this->assertTrue($shipping->options('تهران', 600000, 1)->contains('id', $method->id));
        $this->assertFalse($shipping->options('تهران', 100000, 1)->contains('id', $method->id));
        $this->expectException(ValidationException::class);
        $shipping->assertEligible($method, 'تهران', 499999, 1);
    }

    public function test_inactive_method_is_rejected(): void
    {
        $method = $this->shippingMethod(['is_active' => false]);
        $this->expectException(ValidationException::class);
        app(ShippingService::class)->assertEligible($method, 'تهران', 1000000, 1);
    }

    public function test_shipping_cost_calculation_flat_free_and_quantity_based(): void
    {
        $shipping = app(ShippingService::class);
        $flat = $this->shippingMethod(['base_cost' => 70000]);
        $this->assertSame(70000, $shipping->cost($flat, 100000, 3));

        $free = $this->shippingMethod(['base_cost' => 70000, 'free_shipping_threshold' => 500000]);
        $this->assertSame(0, $shipping->cost($free, 500000, 3));
        $this->assertSame(70000, $shipping->cost($free, 499999, 3));

        $quantity = $this->shippingMethod(['type' => 'quantity', 'base_cost' => 40000, 'per_unit_cost' => 15000]);
        $this->assertSame(40000 + 15000 * 3, $shipping->cost($quantity, 100000, 3));
    }

    public function test_cart_rejects_products_with_no_active_variants_and_invalid_variant(): void
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $this->actingAs($user);
        $product = Product::active()->whereHas('variants')->firstOrFail();
        $variant = $product->variants()->firstOrFail();
        $product->variants()->update(['is_active' => false]);

        $cart = app(CartService::class);
        try {
            $cart->add($product->id, $variant->id, 1);
            $this->fail('Expected inactive variant rejection');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('تنوع فعال', collect($e->errors())->flatten()->first());
        }

        $other = Product::active()->whereHas('variants', fn ($q) => $q->where('is_active', true)->where('stock_quantity', '>', 5))->firstOrFail();
        $otherVariant = $other->variants()->where('is_active', true)->where('stock_quantity', '>', 5)->firstOrFail();
        try {
            $cart->add($other->id, null, 1);
            $this->fail('Expected missing variant rejection');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('رنگ و سایز', collect($e->errors())->flatten()->first());
        }
        // Variant belonging to a different product must be rejected.
        $product2 = Product::active()->where('id', '!=', $other->id)->whereHas('variants')->firstOrFail();
        try {
            $cart->add($product2->id, $otherVariant->id, 1);
            $this->fail('Expected foreign variant rejection');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_cart_rejects_negative_final_price_and_insufficient_stock(): void
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $this->actingAs($user);
        $product = Product::create([
            'name' => 'محصول تست قیمت', 'slug' => 'test-price-product', 'price' => 1000, 'gender' => 'women',
            'is_active' => true, 'published_at' => now(),
        ]);
        ProductVariant::create(['product_id' => $product->id, 'sku' => 'TEST-NEG-1', 'color' => 'مشکی', 'size' => 'M', 'price_adjustment' => -5000, 'stock_quantity' => 10, 'is_active' => true]);
        $variant = $product->variants()->firstOrFail();
        $cart = app(CartService::class);
        try {
            $cart->add($product->id, $variant->id, 1);
            $this->fail('Expected invalid price rejection');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }

        $variant->update(['price_adjustment' => 0, 'stock_quantity' => 1]);
        try {
            $cart->add($product->id, $variant->id, 2);
            $this->fail('Expected stock rejection');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
        $item = $cart->add($product->id, $variant->id, 1);
        try {
            $cart->updateQuantity($item->id, 3);
            $this->fail('Expected quantity stock rejection');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(1, $item->fresh()->quantity);
    }

    public function test_guest_cart_merge_skips_invalid_lines_and_reports_warning(): void
    {
        $cart = app(CartService::class);
        $sessionKey = $cart->sessionKey();
        $guestCart = Cart::create(['user_id' => null, 'session_key' => $sessionKey, 'status' => 'active']);
        $product = Product::active()->whereHas('variants', fn ($q) => $q->where('is_active', true))->firstOrFail();
        $variant = $product->variants()->where('is_active', true)->firstOrFail();
        CartItem::create(['cart_id' => $guestCart->id, 'product_id' => $product->id, 'variant_id' => $variant->id, 'quantity' => 1]);
        $variant->update(['is_active' => false]);

        $user = User::where('mobile', '09120000000')->firstOrFail();
        $this->actingAs($user);
        $warnings = $cart->mergeGuestCart($user->id);
        $this->assertNotEmpty($warnings);
        $this->assertSame(0, Cart::where('user_id', $user->id)->where('status', 'active')->first()->items()->count());
    }
}
