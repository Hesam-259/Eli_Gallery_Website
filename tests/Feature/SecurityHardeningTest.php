<?php

namespace Tests\Feature;

use App\Livewire\Admin\Reports;
use App\Livewire\Store\Catalog;
use App\Models\Collection;
use App\Models\NewsletterSubscriber;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Support\HtmlSanitizer;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_html_sanitizer_removes_scripts_handlers_and_dangerous_urls(): void
    {
        $dirty = '<p onclick="evil()">سلام <strong>دنیا</strong></p><script>alert(1)</script><img src="x" onerror="alert(2)"><a href="javascript:alert(3)">بد</a><a href="data:text/html;base64,abc">داده</a><a href="https://eligallery.ir">خوب</a><iframe src="https://evil.example"></iframe><style>body{display:none}</style>';
        $clean = HtmlSanitizer::clean($dirty);
        $this->assertStringContainsString('<p>سلام <strong>دنیا</strong></p>', $clean);
        $this->assertStringContainsString('href="https://eligallery.ir"', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringNotContainsString('data:text/html', $clean);
        $this->assertStringNotContainsString('<iframe', $clean);
        $this->assertStringNotContainsString('<style', $clean);

        $this->assertTrue(HtmlSanitizer::isSafeUrl('https://example.com/a?b=1'));
        $this->assertTrue(HtmlSanitizer::isSafeUrl('/products'));
        $this->assertFalse(HtmlSanitizer::isSafeUrl('javascript:alert(1)'));
        $this->assertFalse(HtmlSanitizer::isSafeUrl('data:text/html,<script>'));
        $this->assertFalse(HtmlSanitizer::isSafeUrl('vbscript:msgbox(1)'));
    }

    public function test_stored_xss_in_page_body_is_sanitized_on_render(): void
    {
        $page = Page::create([
            'slug' => 'xss-page', 'title' => 'صفحه تست XSS', 'is_active' => true, 'show_in_footer' => false, 'sort_order' => 0,
            'body' => '<p>محتوای سالم</p><script>window.__xss=1</script><img src=x onerror="window.__xss=2"><a href="javascript:alert(1)">کلیک</a>',
        ]);
        $response = $this->get('/pages/'.$page->slug);
        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('محتوای سالم', $html);
        $this->assertStringNotContainsString('window.__xss', $html);
        $this->assertStringNotContainsString('<script>window.__xss', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringNotContainsString('javascript:alert', $html);
    }

    public function test_csv_export_neutralizes_formula_injection(): void
    {
        $this->actingAs(User::where('email', 'admin@eli.test')->firstOrFail());
        User::create(['mobile' => '09120000123', 'name' => '=HYPERLINK("http://evil.example")', 'email' => 'x@eli.test', 'is_active' => true]);
        User::create(['mobile' => '09120000124', 'name' => '+SUM(1,1)', 'email' => 'y@eli.test', 'is_active' => true]);
        User::create(['mobile' => '09120000125', 'name' => 'مشتری فارسی', 'email' => 'fa@eli.test', 'is_active' => true]);

        $component = new Reports;
        $component->from = now()->subDays(5)->toDateString();
        $component->to = now()->toDateString();
        $response = $component->export('customers');
        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'+SUM(1,1)", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $this->assertStringNotContainsString(',+SUM', $csv);
        $this->assertStringContainsString('مشتری فارسی', $csv);
    }

    public function test_private_support_attachment_requires_ownership_or_permission(): void
    {
        Storage::fake('media');
        Storage::disk('media')->put('support/doc.pdf', "%PDF-1.4\nprivate test");
        $customer = User::where('mobile', '09120000000')->firstOrFail();
        $other = User::create(['mobile' => '09129990001', 'name' => 'دیگر', 'is_active' => true]);
        $admin = User::where('email', 'admin@eli.test')->firstOrFail();
        $conv = SupportConversation::create(['user_id' => $customer->id, 'subject' => 'تست پیوست', 'status' => 'open']);
        $message = SupportMessage::create([
            'conversation_id' => $conv->id, 'sender_type' => 'customer', 'sender_id' => $customer->id,
            'body' => 'پیوست', 'attachment_path' => 'support/doc.pdf', 'attachment_name' => 'doc.pdf',
            'attachment_mime' => 'application/pdf', 'is_internal_note' => false,
        ]);

        $this->actingAs($other)->get(route('account.support.attachment', $message))->assertForbidden();
        $this->actingAs($customer)->get(route('account.support.attachment', $message))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $disposition = $this->actingAs($customer)->get(route('account.support.attachment', $message))->headers->get('Content-Disposition');
        $this->assertStringStartsWith('attachment;', (string) $disposition);
        $this->actingAs($admin)->get(route('account.support.attachment', $message))->assertOk();

        // Path traversal or files outside support/ are never served.
        $bad = SupportMessage::create([
            'conversation_id' => $conv->id, 'sender_type' => 'customer', 'sender_id' => $customer->id,
            'body' => 'بد', 'attachment_path' => '../.env', 'attachment_name' => '.env',
            'attachment_mime' => 'text/plain', 'is_internal_note' => false,
        ]);
        $this->actingAs($customer)->get(route('account.support.attachment', $bad))->assertNotFound();
    }

    public function test_newsletter_get_never_unsubscribes_and_post_is_idempotent(): void
    {
        $sub = NewsletterSubscriber::create(['email' => 'sub@eli.test', 'token' => 'ABCDEF123456', 'is_active' => true, 'subscribed_at' => now()]);
        $this->get('/newsletter/unsubscribe/BADTOKEN')->assertOk()->assertSee('معتبر نیست');
        $this->assertTrue((bool) $sub->fresh()->is_active);

        // GET is the confirmation page only (mail scanners must not unsubscribe).
        $this->get('/newsletter/unsubscribe/ABCDEF123456')->assertOk()->assertSee('تایید و لغو عضویت');
        $this->assertTrue((bool) $sub->fresh()->is_active);

        // POST performs the unsubscribe and stays idempotent on repeat.
        $this->post(route('newsletter.unsubscribe.post', ['token' => 'ABCDEF123456']))->assertOk()->assertSee('لغو شد');
        $this->assertFalse((bool) $sub->fresh()->is_active);
        $this->post(route('newsletter.unsubscribe.post', ['token' => 'ABCDEF123456']))->assertOk()->assertSee('لغو شد');
        $this->assertFalse((bool) $sub->fresh()->is_active);
    }

    public function test_security_headers_and_csp_nonce_are_sent(): void
    {
        $response = $this->get('/');
        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9+\\/=]+'/", $csp);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
    }

    public function test_admin_idle_timeout_logs_out_session(): void
    {
        $admin = User::where('email', 'admin@eli.test')->firstOrFail();
        $this->actingAs($admin)->withSession(['admin_last_activity' => time() - 100000]);
        $response = $this->get('/admin');
        $response->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }

    public function test_persian_price_filter_normalizes_digits(): void
    {
        auth()->logout();
        Product::where('is_active', true)->update(['is_active' => false]);
        Product::create(['name' => 'محصول ارزان تست', 'slug' => 'cheap-test', 'price' => 500000, 'gender' => 'women', 'is_active' => true, 'published_at' => now()]);
        Product::create(['name' => 'محصول گران تست', 'slug' => 'expensive-test', 'price' => 5000000, 'gender' => 'women', 'is_active' => true, 'published_at' => now()]);
        // Give both a variant so the catalog lists them.
        foreach (Product::whereIn('slug', ['cheap-test', 'expensive-test'])->get() as $p) {
            ProductVariant::create(['product_id' => $p->id, 'sku' => 'SKU-'.$p->id, 'color' => 'مشکی', 'size' => 'M', 'price_adjustment' => 0, 'stock_quantity' => 5, 'is_active' => true]);
        }

        Livewire::test(Catalog::class)
            ->set('minPrice', '۳۰۰۰۰۰۰')
            ->assertSee('محصول گران تست')
            ->assertDontSee('محصول ارزان تست');

        Livewire::test(Catalog::class)
            ->set('maxPrice', '۱۰۰۰۰۰۰')
            ->assertSee('محصول ارزان تست')
            ->assertDontSee('محصول گران تست');
    }

    public function test_product_structured_data_uses_irr_rial_and_home_has_no_missing_collection_link(): void
    {
        $product = Product::active()->firstOrFail();
        $response = $this->get('/product/'.$product->slug);
        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('"priceCurrency":"IRR"', $html);
        $this->assertStringContainsString('"price":'.((int) $product->price * 10), $html);

        $home = $this->get('/');
        $home->assertOk();
        $expected = Collection::where('slug', 'autumn-winter')->where('is_active', true)->exists()
            ? route('collection.show', 'autumn-winter')
            : route('products.index');
        $home->assertSee($expected, false);
    }

    public function test_favicon_is_a_valid_non_empty_ico(): void
    {
        $path = public_path('favicon.ico');
        $this->assertFileExists($path);
        $bytes = file_get_contents($path);
        $this->assertGreaterThan(100, strlen($bytes));
        $header = unpack('vreserved/vtype/vcount', substr($bytes, 0, 6));
        $this->assertSame(0, $header['reserved']);
        $this->assertSame(1, $header['type']);
        $this->assertGreaterThanOrEqual(1, $header['count']);
    }
}
