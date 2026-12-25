<?php

namespace Tests\Feature;

use App\Livewire\Admin\Content;
use App\Livewire\Admin\Customers;
use App\Livewire\Admin\Inventory;
use App\Livewire\Admin\Marketing;
use App\Livewire\Admin\Orders;
use App\Livewire\Admin\Products;
use App\Livewire\Admin\Reviews;
use App\Livewire\Admin\Settings;
use App\Livewire\Admin\Staff;
use App\Livewire\Admin\Support;
use App\Models\AdminAuditLog;
use App\Models\Product;
use App\Models\Role;
use App\Models\ShippingMethod;
use App\Models\SupportConversation;
use App\Models\User;
use App\Services\CartService;
use App\Services\OrderService;
use Livewire\Livewire;
use Tests\TestCase;

class RbacTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function analyst(): User
    {
        $role = Role::where('slug', 'analyst')->firstOrFail();
        $user = User::create([
            'name' => 'تحلیل‌گر', 'mobile' => '09121112233', 'email' => 'analyst@eli.test',
            'password' => bcrypt('password123'), 'role_id' => $role->id, 'is_admin' => true, 'is_active' => true,
        ]);
        $this->actingAs($user);

        return $user;
    }

    private function assertForbidden(callable $callback, string $label): void
    {
        $component = $callback();
        // Initial Livewire render denials surface as 404 (component not exposed),
        // action-level denials surface as 403. Both mean access was refused.
        try {
            $component->assertForbidden();
        } catch (\Throwable) {
            $component->assertNotFound();
        }
        $this->addToAssertionCount(1);
    }

    public function test_analyst_can_view_orders_but_cannot_mutate_them(): void
    {
        $customer = User::where('mobile', '09120000000')->firstOrFail();
        $this->actingAs($customer);
        $product = Product::active()->whereHas('variants', fn ($q) => $q->where('stock_quantity', '>', 0))->firstOrFail();
        $variant = $product->variants()->where('stock_quantity', '>', 0)->firstOrFail();
        $cart = app(CartService::class);
        $cart->add($product->id, $variant->id, 1);
        $method = ShippingMethod::where('is_active', true)->firstOrFail();
        $order = app(OrderService::class)->placeOrder($cart->cart(), ['receiver_name' => 'تست'], $method, $customer);
        $analyst = $this->analyst();

        // Viewing is allowed for read-only users.
        Livewire::actingAs($analyst)->test(Orders::class)->call('viewOrder', $order->id)->assertOk();

        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Orders::class)->call('viewOrder', $order->id)->set('newStatus', 'processing')->call('changeStatus') /* last call returns 403 */, 'orders.changeStatus');
        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Orders::class)->call('viewOrder', $order->id)->set('internalNote', 'note')->call('addInternalNote'), 'orders.addInternalNote');
        $this->assertSame('awaiting_payment', $order->fresh()->status);
    }

    public function test_analyst_cannot_mutate_products_inventory_customers_marketing_support_settings_staff_content_reviews(): void
    {
        $analyst = $this->analyst();
        $product = Product::with('variants')->firstOrFail();
        $variant = $product->variants->first();

        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Products::class)->call('toggleActive', $product->id), 'products.toggleActive');
        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Products::class)->call('delete', $product->id), 'products.delete');
        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Products::class)->call('create'), 'products.create');

        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Inventory::class)->call('startAdjust', $variant->id), 'inventory.startAdjust');
        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Inventory::class)->set('adjustId', $variant->id)->set('newQuantity', 999)->set('reason', 'test')->call('applyAdjust'), 'inventory.applyAdjust');

        $customer = User::where('mobile', '09120000000')->firstOrFail();
        $this->assertFalse(method_exists(Customers::class, 'adjustPoints'), 'Loyalty point adjustment is removed');
        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Customers::class)->call('toggleActive'), 'customers.toggleActive');

        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Marketing::class)->call('create'), 'marketing.create');
        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Marketing::class)->call('toggle', 'coupon', 1), 'marketing.toggle');

        $conv = SupportConversation::create(['user_id' => $customer->id, 'subject' => 'تست', 'status' => 'open']);
        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Support::class)->call('select', $conv->id), 'support.select');
        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Support::class)->call('setStatus', 'resolved'), 'support.setStatus');

        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Settings::class)->call('save'), 'settings.save');
        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Staff::class)->call('create'), 'staff.create');
        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Content::class)->call('create'), 'content.create');
        $this->assertForbidden(fn () => Livewire::actingAs($analyst)->test(Reviews::class)->call('moderate', 1, 'approved'), 'reviews.moderate');

        $this->assertSame(0, AdminAuditLog::count());
    }

    public function test_super_admin_can_still_mutate(): void
    {
        $role = Role::where('slug', 'super-admin')->firstOrFail();
        $admin = User::create([
            'name' => 'مدیر ارشد', 'mobile' => '09121112244', 'email' => 'root@eli.test',
            'password' => bcrypt('password123'), 'role_id' => $role->id, 'is_admin' => true, 'is_active' => true,
        ]);
        $product = Product::active()->firstOrFail();
        $wasActive = $product->is_active;
        Livewire::actingAs($admin)->test(Products::class)->call('toggleActive', $product->id);
        $this->assertSame(! $wasActive, $product->fresh()->is_active);
    }
}
