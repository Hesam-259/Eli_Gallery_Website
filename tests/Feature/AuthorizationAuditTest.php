<?php

namespace Tests\Feature;

use App\Livewire\Admin\Appearance;
use App\Livewire\Admin\Categories;
use App\Livewire\Admin\Content;
use App\Livewire\Admin\Customers;
use App\Livewire\Admin\Marketing;
use App\Livewire\Admin\Orders;
use App\Livewire\Admin\Products;
use App\Livewire\Admin\Settings;
use App\Livewire\Admin\Staff;
use App\Livewire\Admin\Support;
use App\Livewire\Store\ProductPage;
use App\Livewire\Store\SupportChat;
use App\Models\AdminAuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\Role;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;
use Tests\TestCase;

class AuthorizationAuditTest extends TestCase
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
            'name' => 'تحلیل‌گر فقط خواندن', 'mobile' => '09123334455', 'email' => 'readonly@eli.test',
            'password' => bcrypt('password123'), 'role_id' => $role->id, 'is_admin' => true, 'is_active' => true,
        ]);
        $this->actingAs($user);

        return $user;
    }

    private function forbidden(callable $callback): void
    {
        $component = $callback();
        try {
            $component->assertForbidden();
        } catch (\Throwable) {
            $component->assertNotFound();
        }
        $this->addToAssertionCount(1);
    }

    public function test_read_only_analyst_cannot_call_any_remaining_admin_mutation(): void
    {
        $analyst = $this->analyst();

        $this->forbidden(fn () => Livewire::actingAs($analyst)->test(Orders::class)->call('updateShipping', 1));
        $this->forbidden(fn () => Livewire::actingAs($analyst)->test(Orders::class)->call('handleReturn', 1, 'approved'));
    }

    public function test_read_only_analyst_cannot_mutate_catalog_content_marketing_staff_support_customers(): void
    {
        $analyst = $this->analyst();
        $customer = User::where('mobile', '09120000000')->firstOrFail();
        $conv = SupportConversation::create(['user_id' => $customer->id, 'subject' => 'تست', 'status' => 'open']);

        foreach ([
            [Categories::class, 'setTab', ['categories']],
            [Categories::class, 'create', []],
            [Categories::class, 'edit', [1]],
            [Categories::class, 'save', []],
            [Categories::class, 'delete', [1]],
            [Content::class, 'setTab', ['pages']],
            [Content::class, 'create', []],
            [Content::class, 'editSection', [1]],
            [Content::class, 'edit', [1]],
            [Content::class, 'save', []],
            [Content::class, 'addPostCategory', ['تست']],
            [Content::class, 'delete', [1]],
            [Appearance::class, 'save', []],
            [Staff::class, 'create', []],
            [Staff::class, 'edit', [1]],
            [Staff::class, 'save', []],
            [Staff::class, 'toggleActive', [1]],
            [Staff::class, 'editRole', [1]],
            [Staff::class, 'saveRole', []],
            [Products::class, 'edit', [1]],
            [Products::class, 'save', []],
            [Products::class, 'addVariantRow', []],
            [Products::class, 'removeVariantRow', [0]],
            [Products::class, 'removeImage', [1]],
            [Marketing::class, 'setTab', ['campaigns']],
            [Marketing::class, 'edit', [1]],
            [Marketing::class, 'save', []],
            [Marketing::class, 'toggle', ['coupon', 1]],
            [Marketing::class, 'delete', ['coupon', 1]],
            [Marketing::class, 'deleteSubscriber', [1]],
            [Marketing::class, 'sendCampaign', [1]],
            [Support::class, 'assignToMe', []],
            [Support::class, 'send', []],
            [Support::class, 'attachmentData', [1]],
            [Settings::class, 'save', []],
            [Customers::class, 'revokeSessions', []],
        ] as [$component, $method, $args]) {
            $this->forbidden(fn () => Livewire::actingAs($analyst)->test($component)->call($method, ...$args));
        }

        $this->assertSame(0, AdminAuditLog::count());
        $this->assertSame(1, SupportConversation::count());
    }

    public function test_customer_cannot_read_or_mutate_another_customers_order_payment_or_support(): void
    {
        $owner = User::where('mobile', '09120000000')->firstOrFail();
        $other = User::create(['mobile' => '09126667788', 'name' => 'دیگر', 'is_active' => true]);

        $product = Product::active()->firstOrFail();
        $order = Order::create([
            'order_number' => Order::generateNumber(), 'user_id' => $owner->id,
            'status' => 'delivered', 'payment_status' => 'paid_test', 'subtotal' => 100000, 'total' => 100000,
            'is_test_transaction' => true, 'paid_at' => now(), 'delivered_at' => now(),
        ]);
        $attempt = PaymentAttempt::create([
            'order_id' => $order->id, 'gateway' => 'fake', 'amount' => 100000, 'status' => 'pending',
            'reference' => 'TEST-IDOR-1', 'idempotency_key' => 'idem-idor-1', 'is_test' => true,
        ]);

        $this->actingAs($other)->get(route('account.orders.show', $order))->assertForbidden();
        $this->actingAs($other)->post(route('account.orders.return', $order), ['reason' => 'تلاش برای مرجوعی سفارش دیگری'])->assertForbidden();
        $this->actingAs($other)->get(route('payment.test', $attempt->reference))->assertForbidden();
        $this->actingAs($other)->post(route('payment.callback', $attempt->reference), ['outcome' => 'success'])->assertForbidden();
        $this->actingAs($other)->get(route('payment.result', $order))->assertForbidden();
        $this->assertSame(0, ReturnRequest::where('order_id', $order->id)->count());
        $this->assertSame('pending', $attempt->fresh()->status);
    }

    public function test_customer_never_sees_internal_support_notes_or_their_attachments(): void
    {
        $owner = User::where('mobile', '09120000000')->firstOrFail();
        $conv = SupportConversation::create(['user_id' => $owner->id, 'subject' => 'گفتگو', 'status' => 'open', 'last_message_at' => now()]);
        SupportMessage::create(['conversation_id' => $conv->id, 'sender_type' => 'customer', 'sender_id' => $owner->id, 'body' => 'پیام مشتری', 'created_at' => now()]);
        $internal = SupportMessage::create([
            'conversation_id' => $conv->id, 'sender_type' => 'admin', 'sender_id' => 1,
            'body' => 'یادداشت داخلی محرمانه پشتیبانی', 'attachment_path' => 'support/internal-secret.png',
            'attachment_name' => 'internal.png', 'attachment_mime' => 'image/png', 'is_internal_note' => true, 'created_at' => now(),
        ]);

        $component = Livewire::actingAs($owner)->test(SupportChat::class);
        $component->assertDontSee('یادداشت داخلی محرمانه پشتیبانی');
        $this->assertNull($component->instance()->attachmentUrl($internal->id));
        $this->actingAs($owner)->get(route('account.support.attachment', $internal))->assertNotFound();
    }

    public function test_support_attachment_url_is_scoped_to_owner_conversations(): void
    {
        $owner = User::where('mobile', '09120000000')->firstOrFail();
        $other = User::create(['mobile' => '09128889900', 'name' => 'دیگر', 'is_active' => true]);
        $conv = SupportConversation::create(['user_id' => $owner->id, 'subject' => 'گفتگو', 'status' => 'open', 'last_message_at' => now()]);
        $msg = SupportMessage::create([
            'conversation_id' => $conv->id, 'sender_type' => 'customer', 'sender_id' => $owner->id,
            'body' => 'پیوست', 'attachment_path' => 'support/secret.png', 'attachment_name' => 'secret.png',
            'attachment_mime' => 'image/png', 'is_internal_note' => false, 'created_at' => now(),
        ]);
        $component = Livewire::actingAs($other)->test(SupportChat::class);
        $this->assertNull($component->instance()->attachmentUrl($msg->id));
        // Trying to select another customer's conversation must fail and never expose it.
        try {
            $component->instance()->selectConversation($conv->id);
            $this->fail('Expected ModelNotFoundException');
        } catch (ModelNotFoundException $e) {
            $this->addToAssertionCount(1);
        }
        $this->assertNotSame($conv->id, $component->instance()->conversationId);
    }

    public function test_verified_purchase_badge_ignores_test_orders(): void
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $product = Product::active()->whereDoesntHave('reviews', fn ($q) => $q->where('user_id', $user->id))->firstOrFail();
        $order = Order::create([
            'order_number' => Order::generateNumber(), 'user_id' => $user->id,
            'status' => 'delivered', 'payment_status' => 'paid_test', 'subtotal' => 100000, 'total' => 100000,
            'is_test_transaction' => true, 'paid_at' => now(), 'delivered_at' => now(),
        ]);
        OrderItem::create([
            'order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name,
            'unit_price' => 100000, 'quantity' => 1, 'line_total' => 100000,
        ]);

        Livewire::actingAs($user)->test(ProductPage::class, ['product' => $product])
            ->set('rating', 5)
            ->set('reviewBody', 'تجربه خرید آزمایشی من از این محصول خوب بود.')
            ->call('submitReview')
            ->assertHasNoErrors();

        $review = Review::where('product_id', $product->id)->where('user_id', $user->id)->firstOrFail();
        $this->assertFalse((bool) $review->is_verified_purchase);
    }
}
