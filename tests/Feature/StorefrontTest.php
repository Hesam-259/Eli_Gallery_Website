<?php

namespace Tests\Feature;

use App\Models\LoginEvent;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_home_page_renders_with_seeded_content(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('الی گالری')
            ->assertSee('dir="rtl"', false)
            ->assertSee('<h1>', false)
            ->assertDontSee('&lt;div', false);
    }

    public function test_catalog_and_search_pages(): void
    {
        $this->get('/products')->assertOk()->assertSee('محصولات');
        $this->get('/search?q='.urlencode('پیراهن'))->assertOk();
        $first = Product::active()->first();
        $this->get('/product/'.$first->slug)->assertOk()->assertSee($first->name);
    }

    public function test_category_collection_blog_track_and_sitemap(): void
    {
        $product = Product::active()->with('category')->first();
        if ($product->category) {
            $this->get('/category/'.$product->category->slug)->assertOk();
        }
        $this->get('/blog')->assertOk();
        $post = Post::where('status', 'published')->first();
        $this->assertNotNull($post);
        $this->get('/blog/'.$post->slug)->assertOk();
        $this->get('/pages/about')->assertOk();
        $this->get('/track')->assertOk();
        $this->get('/sitemap.xml')->assertOk();
        $this->assertFileExists(public_path('manifest.webmanifest'));
    }

    public function test_cart_and_login_pages_render_for_guest(): void
    {
        $this->get('/cart')->assertOk();
        $this->get('/login')->assertOk();
    }

    public function test_account_requires_login(): void
    {
        $this->get('/account')->assertRedirect('/login');
        $this->get('/checkout')->assertRedirect('/login');
    }

    public function test_admin_login_page_renders(): void
    {
        $this->get('/admin/login')->assertOk();
    }

    public function test_customer_cannot_access_admin_area(): void
    {
        $customer = User::where('mobile', '09120000000')->firstOrFail();
        $this->actingAs($customer)->get('/admin')->assertForbidden();
        $this->actingAs($customer)->get('/admin/products')->assertForbidden();
    }

    public function test_demo_admin_can_open_every_admin_page(): void
    {
        $admin = User::where('email', 'admin@eli.test')->firstOrFail();
        LoginEvent::create(['user_id' => $admin->id, 'identifier' => $admin->email, 'ip' => '127.0.0.1', 'success' => true, 'event' => 'login', 'created_at' => now()]);
        foreach (['/admin', '/admin/products', '/admin/categories', '/admin/inventory', '/admin/orders', '/admin/customers', '/admin/marketing', '/admin/support', '/admin/reviews', '/admin/content', '/admin/appearance', '/admin/staff', '/admin/reports', '/admin/logs', '/admin/settings'] as $path) {
            $response = $this->actingAs($admin)->get($path);
            $this->assertSame(200, $response->status(), 'Failed page: '.$path.' -> '.$response->status());
        }
    }
}
