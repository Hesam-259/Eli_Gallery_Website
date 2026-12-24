<?php

namespace Tests\Feature;

use App\Livewire\Admin\Appearance;
use App\Livewire\Admin\Categories;
use App\Livewire\Admin\Content;
use App\Livewire\Admin\Marketing;
use App\Livewire\Admin\Products;
use App\Livewire\Admin\Settings;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Coupon;
use App\Models\GiftCard;
use App\Models\HomepageSection;
use App\Models\LoyaltyTier;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use App\Services\SettingsService;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class AdminCrudSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@eli.test')->firstOrFail());
    }

    private function admin(): User
    {
        return User::where('email', 'admin@eli.test')->firstOrFail();
    }

    public function test_product_create_edit_variants_and_validation(): void
    {
        $admin = $this->admin();
        Livewire::actingAs($admin)->test(Products::class)
            ->call('create')
            ->set('form.name', 'کت تست مدیریت')
            ->set('form.slug', 'admin-test-coat')
            ->set('form.price', 2500000)
            ->set('form.gender', 'women')
            ->set('form.fabric_details', 'پشم')
            ->set('form.care_instructions', 'شستشوی خشک')
            ->set('form.size_guide', 'راهنمای سایز')
            ->set('form.badge', 'جدید')
            ->set('form.is_active', true)
            ->set('form.is_featured', true)
            ->set('form.show_in_new_arrivals', true)
            ->set('form.show_in_best_sellers', false)
            ->set('form.meta_title', 'کت تست')
            ->set('form.meta_description', 'توضیح متا')
            ->set('variants.0.sku', 'ADMIN-COAT-M')
            ->set('variants.0.color', 'مشکی')
            ->set('variants.0.color_hex', '#111111')
            ->set('variants.0.size', 'M')
            ->set('variants.0.price_adjustment', 100000)
            ->set('variants.0.stock_quantity', 7)
            ->set('variants.0.is_active', true)
            ->call('save')
            ->assertHasNoErrors();

        $product = Product::where('slug', 'admin-test-coat')->firstOrFail();
        $this->assertSame('پشم', $product->fabric_details);
        $this->assertTrue((bool) $product->show_in_new_arrivals);
        $variant = ProductVariant::where('sku', 'ADMIN-COAT-M')->firstOrFail();
        $this->assertSame(7, (int) $variant->stock_quantity);
        $this->assertSame(100000, (int) $variant->price_adjustment);

        // Editing existing product and variant updates values and stock movement.
        Livewire::actingAs($admin)->test(Products::class)
            ->call('edit', $product->id)
            ->set('form.is_active', false)
            ->set('form.fabric_details', 'پشم و کشمیر')
            ->set('variants.0.stock_quantity', 3)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertFalse((bool) $product->fresh()->is_active);
        $this->assertSame('پشم و کشمیر', $product->fresh()->fabric_details);
        $this->assertSame(3, (int) $variant->fresh()->stock_quantity);

        // Negative final variant price must be rejected.
        Livewire::actingAs($admin)->test(Products::class)
            ->call('create')
            ->set('form.name', 'محصول قیمت منفی')
            ->set('form.price', 100000)
            ->set('form.gender', 'women')
            ->set('variants.0.sku', 'ADMIN-NEG-1')
            ->set('variants.0.price_adjustment', -500000)
            ->set('variants.0.stock_quantity', 1)
            ->call('save')
            ->assertHasErrors();
        $this->assertNull(Product::where('name', 'محصول قیمت منفی')->first());
    }

    public function test_categories_brands_collections_and_circular_parent_prevention(): void
    {
        $admin = $this->admin();
        $parent = Category::create(['name' => 'دسته والد', 'slug' => 'parent-cat', 'is_active' => true, 'show_in_menu' => true]);
        $child = Category::create(['name' => 'دسته فرزند', 'slug' => 'child-cat', 'parent_id' => $parent->id, 'is_active' => true, 'show_in_menu' => true]);

        Livewire::actingAs($admin)->test(Categories::class)
            ->call('setTab', 'categories')
            ->call('create')
            ->set('form.name', 'دسته جدید تست')
            ->set('form.slug', 'new-test-cat')
            ->set('form.parent_id', $parent->id)
            ->set('form.sort_order', 5)
            ->set('form.is_active', true)
            ->set('form.show_in_menu', true)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertDatabaseHas('categories', ['slug' => 'new-test-cat', 'parent_id' => $parent->id]);

        // A category cannot become its own parent.
        Livewire::actingAs($admin)->test(Categories::class)
            ->call('setTab', 'categories')
            ->call('edit', $parent->id)
            ->set('form.parent_id', $parent->id)
            ->call('save')
            ->assertHasErrors('form.parent_id');

        // A category cannot become a descendant of itself.
        Livewire::actingAs($admin)->test(Categories::class)
            ->call('setTab', 'categories')
            ->call('edit', $parent->id)
            ->set('form.parent_id', $child->id)
            ->call('save')
            ->assertHasErrors('form.parent_id');

        Livewire::actingAs($admin)->test(Categories::class)
            ->call('setTab', 'brands')
            ->call('create')
            ->set('form.name', 'برند تست')
            ->set('form.slug', 'test-brand')
            ->set('form.is_active', true)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue(Brand::where('slug', 'test-brand')->exists());

        Livewire::actingAs($admin)->test(Categories::class)
            ->call('setTab', 'collections')
            ->call('create')
            ->set('form.name', 'کالکشن تست')
            ->set('form.slug', 'test-collection')
            ->set('form.description', 'توضیح')
            ->set('form.is_active', true)
            ->set('form.is_featured', true)
            ->set('form.sort_order', 2)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue(Collection::where('slug', 'test-collection')->exists());
    }

    public function test_coupon_edit_preserves_usage_and_giftcard_edit_does_not_issue_second_card(): void
    {
        $admin = $this->admin();
        Livewire::actingAs($admin)->test(Marketing::class)
            ->call('setTab', 'coupons')
            ->call('create')
            ->set('form.code', 'SAVE-TEST')
            ->set('form.description', 'تخفیف تست')
            ->set('form.type', 'percent')
            ->set('form.value', 15)
            ->set('form.min_order_total', 100000)
            ->set('form.max_discount', 500000)
            ->set('form.usage_limit', 100)
            ->set('form.per_user_limit', 2)
            ->set('form.is_active', true)
            ->set('form.is_automatic', false)
            ->call('save')
            ->assertHasNoErrors();
        $coupon = Coupon::where('code', 'SAVE-TEST')->firstOrFail();
        $coupon->update(['used_count' => 9]);

        Livewire::actingAs($admin)->test(Marketing::class)
            ->call('setTab', 'coupons')
            ->call('edit', $coupon->id)
            ->set('form.description', 'توضیح ویرایش‌شده')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame(9, (int) $coupon->fresh()->used_count);
        $this->assertSame('توضیح ویرایش‌شده', $coupon->fresh()->description);

        // Invalid percent > 100 rejected.
        Livewire::actingAs($admin)->test(Marketing::class)
            ->call('setTab', 'coupons')
            ->call('create')
            ->set('form.code', 'BAD-PERCENT')
            ->set('form.type', 'percent')
            ->set('form.value', 150)
            ->set('form.per_user_limit', 1)
            ->set('form.is_active', true)
            ->call('save')
            ->assertHasErrors('form.value');
        $this->assertNull(Coupon::where('code', 'BAD-PERCENT')->first());

        Livewire::actingAs($admin)->test(Marketing::class)
            ->call('setTab', 'giftcards')
            ->call('create')
            ->set('form.code', 'GIFT-CRUD-1')
            ->set('form.initial_balance', 250000)
            ->set('form.recipient_note', 'برای دوست')
            ->set('form.is_test', false)
            ->set('form.is_active', true)
            ->call('save')
            ->assertHasNoErrors();
        $card = GiftCard::where('code', 'GIFT-CRUD-1')->firstOrFail();
        $this->assertSame(250000, (int) $card->balance);
        $countBefore = GiftCard::count();

        Livewire::actingAs($admin)->test(Marketing::class)
            ->call('setTab', 'giftcards')
            ->call('edit', $card->id)
            ->set('form.recipient_note', 'یادداشت جدید')
            ->set('form.initial_balance', 9000000)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame($countBefore, GiftCard::count());
        $this->assertSame('یادداشت جدید', $card->fresh()->recipient_note);
        $this->assertSame(250000, (int) $card->fresh()->balance);

        // Loyalty tier editing.
        Livewire::actingAs($admin)->test(Marketing::class)
            ->call('setTab', 'tiers')
            ->call('edit', LoyaltyTier::where('slug', 'silver')->firstOrFail()->id)
            ->set('form.name', 'نقره‌ای ویژه')
            ->set('form.sort_order', 7)
            ->set('form.is_active', true)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('نقره‌ای ویژه', LoyaltyTier::where('slug', 'silver')->firstOrFail()->name);
        $this->assertSame(7, (int) LoyaltyTier::where('slug', 'silver')->firstOrFail()->sort_order);
    }

    public function test_content_crud_sanitizes_html_and_protects_immutable_section_fields(): void
    {
        $admin = $this->admin();
        Livewire::actingAs($admin)->test(Content::class)
            ->call('setTab', 'banners')
            ->call('create')
            ->set('form.title', 'بنر تست')
            ->set('form.link', 'https://example.com/landing')
            ->set('form.position', 'home_middle')
            ->set('form.is_active', true)
            ->set('form.sort_order', 3)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue(Banner::where('title', 'بنر تست')->exists());

        // Dangerous banner link rejected.
        Livewire::actingAs($admin)->test(Content::class)
            ->call('setTab', 'banners')
            ->call('create')
            ->set('form.title', 'بنر لینک بد')
            ->set('form.link', 'javascript:alert(1)')
            ->set('form.position', 'home_middle')
            ->set('form.is_active', true)
            ->set('form.sort_order', 1)
            ->call('save')
            ->assertHasErrors('form.link');
        $this->assertFalse(Banner::where('title', 'بنر لینک بد')->exists());

        Livewire::actingAs($admin)->test(Content::class)
            ->call('setTab', 'pages')
            ->call('create')
            ->set('form.title', 'صفحه تست')
            ->set('form.slug', 'test-page')
            ->set('form.sort_order', 1)
            ->set('form.is_active', true)
            ->set('form.show_in_footer', false)
            ->set('form.body', '<p>متن سالم</p><script>alert("xss")</script><a href="javascript:alert(1)">بد</a><a href="https://example.com">خوب</a><img src="x" onerror="alert(1)">')
            ->call('save')
            ->assertHasNoErrors();
        $page = Page::where('slug', 'test-page')->firstOrFail();
        $this->assertStringContainsString('<p>متن سالم</p>', $page->body);
        $this->assertStringContainsString('href="https://example.com"', $page->body);
        $this->assertStringNotContainsString('<script', $page->body);
        $this->assertStringNotContainsString('javascript:', $page->body);
        $this->assertStringNotContainsString('onerror', $page->body);

        Livewire::actingAs($admin)->test(Content::class)
            ->call('setTab', 'posts')
            ->call('create')
            ->set('form.title', 'مقاله تست امنیت')
            ->set('form.slug', 'secure-post')
            ->set('form.excerpt', 'خلاصه')
            ->set('form.body', '<p>متن کامل مقاله امنیتی برای تست</p><script>alert(1)</script>')
            ->set('form.status', 'published')
            ->set('form.published_at', now()->subMinute()->format('Y-m-d\TH:i'))
            ->call('save')
            ->assertHasNoErrors();
        $post = Post::where('slug', 'secure-post')->firstOrFail();
        $this->assertStringNotContainsString('<script', $post->body);
        $this->assertSame('published', $post->status);

        // Immutable homepage section key/type cannot be changed through Livewire state.
        $section = HomepageSection::where('key', 'new_arrivals')->firstOrFail();
        $originalType = $section->type;
        Livewire::actingAs($admin)->test(Content::class)
            ->call('editSection', $section->id)
            ->set('form.key', 'hacked_key')
            ->set('form.type', 'hacked_type')
            ->set('form.title', 'تازه‌ها')
            ->set('form.sort_order', 1)
            ->call('save')
            ->assertHasNoErrors();
        $section->refresh();
        $this->assertSame('new_arrivals', $section->key);
        $this->assertSame($originalType, $section->type);
    }

    public function test_settings_and_appearance_use_allowlist(): void
    {
        $admin = $this->admin();
        Livewire::actingAs($admin)->test(Settings::class)
            ->set('form.store_name', 'الی گالری تست')
            ->set('form.loyalty_enabled', false)
            ->set('form.store_closed', true)
            ->set('form.evil_key', 'hacked')
            ->set('form.admin_note', 'x')
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(SettingsService::class);
        $this->assertSame('الی گالری تست', $settings->get('store_name'));
        $this->assertSame('الی گالری تست', json_decode(Setting::where('key', 'store_name')->firstOrFail()->value, true));
        $this->assertFalse((bool) $settings->get('loyalty_enabled'));
        $this->assertTrue((bool) $settings->get('store_closed'));
        $this->assertNull(Setting::where('key', 'evil_key')->first());
        $this->assertNull(Setting::where('key', 'admin_note')->first());

        // Arbitrary keys cannot be written/overwritten even via the service.
        try {
            $settings->set('evil_key', 'hacked');
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $settings->setMany(['store_tagline' => 'تگ‌لاین جدید', 'evil_key' => 'x']);
        $this->assertSame('تگ‌لاین جدید', $settings->get('store_tagline'));
        $this->assertNull(Setting::where('key', 'evil_key')->first());

        // Validation rejects invalid email/color.
        Livewire::actingAs($admin)->test(Settings::class)
            ->set('form.support_email', 'not-an-email')
            ->call('save')
            ->assertHasErrors('form.support_email');

        Livewire::actingAs($admin)->test(Appearance::class)
            ->set('form.theme_default', 'dark')
            ->set('form.color_light_primary', 'red')
            ->call('save')
            ->assertHasErrors('form.color_light_primary');

        Livewire::actingAs($admin)->test(Appearance::class)
            ->set('form.theme_default', 'dark')
            ->set('form.announcement_active', false)
            ->call('save')
            ->assertHasNoErrors();
        $settings = app(SettingsService::class);
        $this->assertSame('dark', $settings->get('theme_default'));
        $this->assertFalse((bool) $settings->get('announcement_active'));
    }
}
