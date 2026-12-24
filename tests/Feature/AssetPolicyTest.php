<?php

namespace Tests\Feature;

use App\Models\HomepageSection;
use App\Models\Page;
use App\Models\Post;
use App\Support\HtmlSanitizer;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class AssetPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_media_url_rejects_remote_urls_and_returns_local_placeholder(): void
    {
        $this->assertStringEndsWith('/images/placeholder.svg', media_url('https://cdn.example.com/a.jpg'));
        $this->assertStringEndsWith('/images/placeholder.svg', media_url('http://cdn.example.com/a.jpg'));
        $this->assertStringEndsWith('/images/placeholder.svg', media_url('//cdn.example.com/a.jpg'));
        $this->assertStringEndsWith('/images/placeholder.svg', media_url('data:image/png;base64,AAAA'));
        $this->assertStringEndsWith('/images/placeholder.svg', media_url('../../.env'));
        $this->assertStringContainsString('/images/demo/coat.jpg', media_url('images/demo/coat.jpg'));
        $this->assertStringContainsString('/media/products/test.jpg', media_url('products/test.jpg'));
    }

    public function test_html_sanitizer_replaces_external_images_but_keeps_safe_external_links(): void
    {
        $clean = HtmlSanitizer::clean('<p><img src="https://cdn.example.com/pic.jpg" alt="x"><a href="https://example.com/docs">docs</a><a href="javascript:alert(1)">bad</a></p>');

        $this->assertStringContainsString('src="/images/placeholder.svg"', $clean);
        $this->assertStringNotContainsString('cdn.example.com', $clean);
        $this->assertStringContainsString('href="https://example.com/docs"', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertTrue(HtmlSanitizer::isLocalMediaUrl('/images/demo/coat.jpg'));
        $this->assertTrue(HtmlSanitizer::isLocalMediaUrl('products/a.webp'));
        $this->assertFalse(HtmlSanitizer::isLocalMediaUrl('https://example.com/a.jpg'));
    }

    public function test_legacy_remote_page_image_renders_placeholder_without_external_request(): void
    {
        $page = Page::create([
            'slug' => 'remote-media-test',
            'title' => 'تست تصویر خارجی',
            'body' => '<p><img src="https://images.example.com/legacy.jpg" alt="legacy"></p><p><a href="https://example.com/docs">لینک خارجی</a></p>',
            'is_active' => true,
            'show_in_footer' => false,
            'sort_order' => 0,
        ]);

        $response = $this->get(route('page.show', $page->slug));
        $response->assertOk();
        $response->assertSee('/images/placeholder.svg', false);
        $response->assertDontSee('images.example.com', false);
        $response->assertSee('href="https://example.com/docs"', false);
    }

    public function test_legacy_remote_homepage_section_and_post_media_use_local_placeholder(): void
    {
        $section = HomepageSection::where('type', 'hero')->first() ?? HomepageSection::firstOrFail();
        $settings = $section->settings ?? [];
        $settings['image'] = 'https://cdn.example.com/hero.jpg';
        $section->update(['settings' => $settings, 'is_active' => true]);

        Post::create([
            'title' => 'مقاله تصویر خارجی', 'slug' => 'remote-post-media', 'excerpt' => 'خلاصه',
            'body' => '<p>متن</p>', 'featured_image' => 'https://cdn.example.com/post.jpg',
            'status' => 'published', 'published_at' => now(),
        ]);

        $home = $this->get(route('home'));
        $home->assertOk();
        $home->assertDontSee('cdn.example.com', false);
        $home->assertSee('/images/placeholder.svg', false);

        $blog = $this->get(route('blog.show', 'remote-post-media'));
        $blog->assertOk();
        $blog->assertDontSee('cdn.example.com', false);
        $blog->assertSee('/images/placeholder.svg', false);
    }

    public function test_remote_media_audit_command_reports_and_clears_safely(): void
    {
        $post = Post::create([
            'title' => 'مقاله خارجی', 'slug' => 'audit-remote-post', 'excerpt' => 'x',
            'body' => '<p><img src="https://cdn.example.com/x.jpg"></p>', 'featured_image' => 'https://cdn.example.com/x.jpg',
            'status' => 'published', 'published_at' => now(),
        ]);

        $exit = Artisan::call('eli:audit-remote-media');
        $this->assertSame(0, $exit);
        $output = Artisan::output();
        $this->assertStringContainsString('posts.featured_image', $output);
        $this->assertStringContainsString('posts.body', $output);
        $this->assertSame('https://cdn.example.com/x.jpg', $post->fresh()->featured_image);

        Artisan::call('eli:audit-remote-media', ['--clear-media' => true]);
        $fresh = $post->fresh();
        $this->assertNull($fresh->featured_image);
        $this->assertStringNotContainsString('cdn.example.com', (string) $fresh->body);
    }

    public function test_build_time_cdn_guard_passes_and_pwa_manifest_is_local(): void
    {
        $output = [];
        $code = 0;
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(base_path('scripts/scan_cdn_assets.php')).' 2>&1', $output, $code);
        $this->assertSame(0, $code, implode("\n", $output));
        $this->assertStringContainsString('0 external runtime assets', implode("\n", $output));

        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertIsArray($manifest);
        foreach ($manifest['icons'] as $icon) {
            $this->assertStringStartsWith('/', $icon['src']);
        }
        $sw = (string) file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("VERSION = 'eli-v2'", $sw);
        $this->assertStringContainsString("'/checkout'", $sw);
        $this->assertStringContainsString("'/admin'", $sw);
        $this->assertStringContainsString("request.method !== 'GET'", $sw);
    }
}
