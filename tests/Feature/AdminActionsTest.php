<?php

namespace Tests\Feature;

use App\Livewire\Admin\Appearance;
use App\Livewire\Admin\Content;
use App\Livewire\Admin\Products;
use App\Livewire\Admin\Settings;
use App\Livewire\Admin\Staff;
use App\Livewire\Admin\Support;
use App\Models\AdminAuditLog;
use App\Models\HomepageSection;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Setting;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Models\UserNotification;
use Livewire\Livewire;
use Tests\TestCase;

class AdminActionsTest extends TestCase
{
    private function admin(): User
    {
        $this->seed();

        return User::where('email', 'admin@eli.test')->firstOrFail();
    }

    public function test_settings_are_saved_and_audited(): void
    {
        $admin = $this->admin();
        $component = Livewire::actingAs($admin)->test(Settings::class)
            ->set('form.store_name', 'الی گالری تست')
            ->set('form.loyalty_points_per_toman', 50000);
        $component->call('save')->assertHasNoErrors();

        $this->assertSame('"الی گالری تست"', Setting::where('key', 'store_name')->value('value'));
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'settings.update']);
    }

    public function test_appearance_saves_colors_and_branding(): void
    {
        $admin = $this->admin();
        Livewire::actingAs($admin)->test(Appearance::class)
            ->set('form.logo_text', 'برند تازه')
            ->set('form.color_light_primary', '#123456')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('"برند تازه"', Setting::where('key', 'logo_text')->value('value'));
    }

    public function test_appearance_rejects_invalid_color(): void
    {
        $admin = $this->admin();
        Livewire::actingAs($admin)->test(Appearance::class)
            ->set('form.color_light_primary', 'red')
            ->call('save')
            ->assertHasErrors('form.color_light_primary');
    }

    public function test_support_reply_notifies_customer_and_marks_pending(): void
    {
        $admin = $this->admin();
        $customer = User::where('mobile', '09120000000')->firstOrFail();
        $conv = SupportConversation::create(['user_id' => $customer->id, 'subject' => 'سوال', 'status' => 'open', 'last_message_at' => now()]);
        SupportMessage::create(['conversation_id' => $conv->id, 'sender_type' => 'customer', 'sender_id' => $customer->id, 'body' => 'سلام', 'created_at' => now()]);

        Livewire::actingAs($admin)->test(Support::class)
            ->call('select', $conv->id)
            ->set('body', 'سلام، پاسخ پشتیبانی')
            ->call('send')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('support_messages', ['conversation_id' => $conv->id, 'sender_type' => 'admin', 'body' => 'سلام، پاسخ پشتیبانی']);
        $this->assertSame('pending', $conv->fresh()->status);
        $this->assertTrue(UserNotification::where('user_id', $customer->id)->where('title', 'پاسخ جدید پشتیبانی')->exists());
    }

    public function test_internal_note_is_hidden_from_customer_and_does_not_change_status(): void
    {
        $admin = $this->admin();
        $customer = User::where('mobile', '09120000000')->firstOrFail();
        $conv = SupportConversation::create(['user_id' => $customer->id, 'subject' => 'سوال', 'status' => 'open', 'last_message_at' => now()]);

        Livewire::actingAs($admin)->test(Support::class)
            ->call('select', $conv->id)
            ->set('body', 'یادداشت')
            ->set('internalNote', true)
            ->call('send');

        $this->assertDatabaseHas('support_messages', ['conversation_id' => $conv->id, 'is_internal_note' => true]);
        $this->assertSame('open', $conv->fresh()->status);
        $this->assertFalse(UserNotification::where('user_id', $customer->id)->exists());
    }

    public function test_homepage_section_can_be_edited(): void
    {
        $admin = $this->admin();
        $section = HomepageSection::where('key', 'new_arrivals')->firstOrFail();

        Livewire::actingAs($admin)->test(Content::class)
            ->call('editSection', $section->id)
            ->set('form.title', 'جدیدهای فصل')
            ->set('form.limit', 6)
            ->call('save')
            ->assertHasNoErrors();

        $section->refresh();
        $this->assertSame('جدیدهای فصل', $section->title);
        $this->assertSame(6, $section->settings['limit']);
    }

    public function test_new_admin_can_be_created_and_role_permissions_updated(): void
    {
        $admin = $this->admin();
        $role = Role::where('slug', 'content-editor')->first() ?? Role::create(['name' => 'سردبیر', 'slug' => 'content-editor', 'description' => 'محتوا']);

        Livewire::actingAs($admin)->test(Staff::class)
            ->call('create')
            ->set('form.name', 'نویسنده')
            ->set('form.email', 'writer@eli.test')
            ->set('form.mobile', '09125555555')
            ->set('form.role_id', (string) $role->id)
            ->set('form.password', 'Writer@123456')
            ->call('save')
            ->assertHasNoErrors();

        $writer = User::where('email', 'writer@eli.test')->first();
        $this->assertNotNull($writer);
        $this->assertTrue($writer->is_admin);
        $this->assertSame($role->id, $writer->role_id);

        $perms = Permission::whereIn('slug', ['dashboard.view', 'support.view'])->pluck('id')->all();
        // editingRoleId is not fillable from outside; select through the action.
        Livewire::actingAs($admin)->test(Staff::class)
            ->call('editRole', $role->id)
            ->set('rolePermissions', $perms)
            ->call('saveRole')
            ->assertHasNoErrors();
        $this->assertSame(2, $role->permissions()->count());
    }

    public function test_product_visibility_toggle_and_delete(): void
    {
        $admin = $this->admin();
        $product = Product::active()->firstOrFail();
        $wasActive = $product->is_active;

        Livewire::actingAs($admin)->test(Products::class)->call('toggleActive', $product->id);
        $this->assertSame(! $wasActive, $product->fresh()->is_active);

        Livewire::actingAs($admin)->test(Products::class)->call('delete', $product->id);
        $this->assertNull(Product::find($product->id));
    }

    public function test_audit_trail_records_actions(): void
    {
        $admin = $this->admin();
        Livewire::actingAs($admin)->test(Settings::class)->call('save');
        $log = AdminAuditLog::latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('settings.update', $log->action);
    }
}
