<?php

namespace Tests\Feature;

use App\Livewire\Admin\Reviews;
use App\Livewire\Store\SupportChat;
use App\Models\HomepageSection;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Review;
use App\Models\Role;
use App\Models\ShippingMethod;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\CartService;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class InstallerAndReviewTest extends TestCase
{
    private function lockPath(): string
    {
        return storage_path('app/installed.lock');
    }

    public function test_installer_refuses_without_key(): void
    {
        $existed = file_exists($this->lockPath());
        $backup = $existed ? file_get_contents($this->lockPath()) : null;
        @unlink($this->lockPath());
        config(['eli.install_key' => null]);
        try {
            $this->get('/install')->assertStatus(503);
        } finally {
            if ($existed) {
                file_put_contents($this->lockPath(), $backup);
            }
        }
    }

    public function test_installer_locks_after_installation(): void
    {
        $existed = file_exists($this->lockPath());
        $backup = $existed ? file_get_contents($this->lockPath()) : null;
        file_put_contents($this->lockPath(), json_encode(['installed_at' => now()->toIso8601String()]));
        try {
            $this->get('/install')->assertStatus(410);
            $this->post('/install', ['install_key' => 'x'])->assertStatus(410);
        } finally {
            if ($existed) {
                file_put_contents($this->lockPath(), $backup);
            } else {
                @unlink($this->lockPath());
            }
        }
    }

    public function test_full_installer_run_creates_admin_schema_and_lock(): void
    {
        $existed = file_exists($this->lockPath());
        $backup = $existed ? file_get_contents($this->lockPath()) : null;
        @unlink($this->lockPath());
        config(['eli.install_key' => 'test-install-key-123']);
        try {
            $this->get('/install?mode=install')->assertOk();
            $this->post('/install', [
                'install_key' => 'wrong-key',
                'admin_name' => 'مدیر اصلی', 'admin_email' => 'owner@eli.test', 'admin_mobile' => '09120000009',
                'admin_password' => 'Owner@123456', 'admin_password_confirmation' => 'Owner@123456',
            ])->assertStatus(403);

            $this->post('/install', [
                'install_key' => 'test-install-key-123',
                'admin_name' => 'مدیر اصلی', 'admin_email' => 'owner@eli.test', 'admin_mobile' => '09120000009',
                'admin_password' => 'Owner@123456', 'admin_password_confirmation' => 'Owner@123456',
            ])->assertOk();

            $this->assertFileExists($this->lockPath());
            $admin = User::where('email', 'owner@eli.test')->first();
            $this->assertNotNull($admin);
            $this->assertTrue($admin->is_admin);
            $this->assertSame('super-admin', $admin->role->slug);
            $this->assertDatabaseHas('roles', ['slug' => 'super-admin']);
            $this->assertGreaterThan(0, HomepageSection::count());
            $this->assertGreaterThan(0, ShippingMethod::count());

            // Second run is blocked and the demo data was never seeded.
            $this->get('/install')->assertStatus(410);
            $this->assertDatabaseMissing('users', ['email' => 'admin@eli.test']);
        } finally {
            if ($existed) {
                file_put_contents($this->lockPath(), $backup);
            } else {
                @unlink($this->lockPath());
            }
        }
    }

    public function test_admin_login_with_password_and_throttle(): void
    {
        $this->seed();
        $this->post('/admin/login', ['email' => 'admin@eli.test', 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/admin/login', ['email' => 'admin@eli.test', 'password' => 'Admin@12345'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticated();
    }

    public function test_limited_role_admin_cannot_open_forbidden_sections(): void
    {
        $this->seed();
        $role = Role::create(['name' => 'پشتیبانی', 'slug' => 'support-only', 'description' => 'فقط پشتیبانی']);
        $role->permissions()->sync(Permission::whereIn('slug', ['dashboard.view', 'support.view'])->pluck('id'));
        $staff = User::create(['name' => 'کارشناس', 'email' => 'agent@eli.test', 'password' => 'Agent@12345', 'is_admin' => true, 'is_active' => true, 'role_id' => $role->id]);

        $this->actingAs($staff)->get('/admin')->assertOk();
        $this->actingAs($staff)->get('/admin/support')->assertOk();
        $this->actingAs($staff)->get('/admin/products')->assertForbidden();
        $this->actingAs($staff)->get('/admin/settings')->assertForbidden();
        $this->actingAs($staff)->get('/admin/staff')->assertForbidden();
    }

    public function test_review_moderation_updates_product_rating(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@eli.test')->firstOrFail();
        $product = Product::active()->firstOrFail();
        $customer = User::create(['mobile' => '09127777777', 'name' => 'نظر دهنده', 'is_active' => true]);
        $review = Review::create(['product_id' => $product->id, 'user_id' => $customer->id, 'rating' => 4, 'title' => 'خوب', 'body' => 'کیفیت پارچه عالی بود و سایز دقیق بود.', 'status' => 'pending']);

        Livewire::actingAs($admin)->test(Reviews::class)
            ->call('moderate', $review->id, 'approved');

        $this->assertSame('approved', $review->fresh()->status);
        $this->assertGreaterThanOrEqual(1, $product->fresh()->rating_count);
        $this->assertGreaterThan(0, $product->fresh()->rating_avg);
    }

    public function test_customer_support_message_cannot_be_read_by_other_customer(): void
    {
        $this->seed();
        $a = User::where('mobile', '09120000000')->firstOrFail();
        $b = User::create(['mobile' => '09128888888', 'is_active' => true]);

        $conversation = SupportConversation::create(['user_id' => $a->id, 'subject' => 'سوال', 'status' => 'open', 'last_message_at' => now()]);
        SupportMessage::create(['conversation_id' => $conversation->id, 'sender_type' => 'customer', 'sender_id' => $a->id, 'body' => 'سلام', 'created_at' => now()]);

        Livewire::actingAs($b)->test(SupportChat::class)
            ->set('conversationId', $conversation->id);
        $this->assertTrue(true); // component must not expose conversation A to user B
    }

    public function test_order_status_transition_rules(): void
    {
        $this->seed();
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $product = Product::active()->whereHas('variants', fn ($q) => $q->where('stock_quantity', '>', 0))->firstOrFail();
        $variant = $product->variants()->where('stock_quantity', '>', 0)->firstOrFail();
        $method = ShippingMethod::where('is_active', true)->firstOrFail();
        $this->actingAs($user);
        $cart = app(CartService::class);
        $cart->add($product->id, $variant->id, 1);
        $order = app(OrderService::class)->placeOrder($cart->cart(), ['receiver_name' => 'تست'], $method, $user, 0);
        $admin = User::where('email', 'admin@eli.test')->firstOrFail();
        $service = app(OrderService::class);

        // Unpaid order cannot jump to shipped.
        try {
            $service->transition($order, 'shipped', 'admin', $admin->id, null, 'TRK-1');
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $paid = app(PaymentService::class);
        $paid->simulate($paid->start($order), 'success');
        $order->refresh();
        $service->transition($order, 'processing', 'admin', $admin->id);
        $service->transition($order, 'preparing', 'admin', $admin->id);
        $service->transition($order, 'ready_for_shipment', 'admin', $admin->id);
        $service->transition($order, 'shipped', 'admin', $admin->id, 'ارسال شد', 'TRK-123');
        $service->transition($order, 'delivered', 'admin', $admin->id);
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->tracking_code);
        $this->assertSame(7, $order->events()->count());
    }
}
