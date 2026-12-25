<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Banner;
use App\Models\HomepageSection;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Services\AuditService;
use App\Services\MediaService;
use App\Support\HtmlSanitizer;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('محتوا و صفحه‌ها')]
class Content extends Component
{
    use AuthorizesAdmin, WithFileUploads, WithPagination;

    #[Url(except: 'sections')]
    public string $tab = 'sections';

    public bool $showForm = false;

    public ?int $editingId = null;

    public array $form = [];

    public $image = null;

    public function setTab(string $tab): void
    {
        $this->authorizeAdmin('content.manage');
        $this->tab = $tab;
        $this->showForm = false;
        $this->editingId = null;
        $this->resetErrorBag();
    }

    public function create(): void
    {
        $this->authorizeAdmin('content.manage');
        $this->resetErrorBag();
        $this->editingId = null;
        $this->image = null;
        $this->form = match ($this->tab) {
            'banners' => ['title' => '', 'subtitle' => '', 'link' => '', 'button_text' => '', 'position' => 'home_middle', 'is_active' => true, 'sort_order' => 0],
            'pages' => ['slug' => '', 'title' => '', 'body' => '', 'meta_title' => '', 'meta_description' => '', 'is_active' => true, 'show_in_footer' => false, 'sort_order' => 0],
            'posts' => ['title' => '', 'slug' => '', 'post_category_id' => '', 'excerpt' => '', 'body' => '', 'meta_title' => '', 'meta_description' => '', 'status' => 'draft', 'published_at' => ''],
            default => [],
        };
        $this->showForm = true;
    }

    public function editSection(int $id): void
    {
        $this->authorizeAdmin('content.manage');
        $this->resetErrorBag();
        $this->image = null;
        $section = HomepageSection::findOrFail($id);
        $this->editingId = $section->id;
        $s = $section->settings ?? [];
        $this->form = [
            'title' => $section->title, 'subtitle' => $section->subtitle, 'is_active' => $section->is_active, 'sort_order' => $section->sort_order,
            'starts_at' => $section->starts_at?->format('Y-m-d\TH:i') ?? '', 'ends_at' => $section->ends_at?->format('Y-m-d\TH:i') ?? '',
            'settings_title' => $s['title'] ?? '', 'eyebrow' => $s['eyebrow'] ?? '', 'settings_subtitle' => $s['subtitle'] ?? '',
            'image' => $s['image'] ?? '', 'text' => $s['text'] ?? '', 'button' => $s['button'] ?? '', 'link' => $s['link'] ?? '',
            'source' => $s['source'] ?? '', 'limit' => $s['limit'] ?? 8,
        ];
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeAdmin('content.manage');
        $this->resetErrorBag();
        $this->image = null;
        $model = match ($this->tab) {
            'banners' => Banner::findOrFail($id),
            'pages' => Page::findOrFail($id),
            'posts' => Post::findOrFail($id),
            default => null,
        };
        $this->editingId = $id;
        $this->form = array_merge($this->form, $model ? $model->only(array_keys(match ($this->tab) {
            'banners' => ['title' => '', 'subtitle' => '', 'link' => '', 'button_text' => '', 'position' => '', 'is_active' => '', 'sort_order' => ''],
            'pages' => ['slug' => '', 'title' => '', 'body' => '', 'meta_title' => '', 'meta_description' => '', 'is_active' => '', 'show_in_footer' => '', 'sort_order' => ''],
            default => ['title' => '', 'slug' => '', 'post_category_id' => '', 'excerpt' => '', 'body' => '', 'meta_title' => '', 'meta_description' => '', 'status' => '', 'published_at' => ''],
        })) : []);
        if ($model instanceof Post) {
            $this->form['published_at'] = $model->published_at?->format('Y-m-d\TH:i') ?? '';
        }
        $this->showForm = true;
    }

    private function safeLinkRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if ($value === null || $value === '') {
                return;
            }
            if (! is_string($value) || ! HtmlSanitizer::isSafeUrl($value)) {
                $fail('نشانی وارد شده معتبر نیست. فقط مسیر داخلی (با /) یا آدرس https مجاز است.');
            }
        };
    }

    private function safeImagePathRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if ($value === null || $value === '') {
                return;
            }
            $value = (string) $value;
            if (
                str_contains($value, '..') ||
                ! preg_match('#^[A-Za-z0-9_\-/\.]+$#', $value) ||
                ! preg_match('#^(images/|products/|content/|posts/|banners/|categories/)#', $value)
            ) {
                $fail('مسیر تصویر مجاز نیست.');
            }
        };
    }

    public function save(AuditService $audit, MediaService $media): void
    {
        $this->authorizeAdmin('content.manage');
        $this->resetErrorBag();

        if ($this->tab === 'sections') {
            $rules = [
                'form.title' => ['nullable', 'string', 'max:190'],
                'form.subtitle' => ['nullable', 'string', 'max:500'],
                'form.sort_order' => ['required', 'integer', 'min:0', 'max:999'],
                'form.is_active' => ['boolean'],
                'form.starts_at' => ['nullable', 'date'],
                'form.ends_at' => array_merge(['nullable', 'date'], ! empty($this->form['starts_at']) ? ['after:form.starts_at'] : []),
                'form.settings_title' => ['nullable', 'string', 'max:190'],
                'form.settings_subtitle' => ['nullable', 'string', 'max:500'],
                'form.eyebrow' => ['nullable', 'string', 'max:190'],
                'form.text' => ['nullable', 'string', 'max:5000'],
                'form.button' => ['nullable', 'string', 'max:80'],
                'form.link' => ['nullable', 'string', 'max:255', $this->safeLinkRule()],
                'form.image' => ['nullable', 'string', 'max:255', $this->safeImagePathRule()],
                'form.source' => ['nullable', 'in:new,best_sellers,featured,discounted,trending,collection'],
                'form.limit' => ['nullable', 'integer', 'min:1', 'max:24'],
            ];
            $validated = $this->validate($rules);
            $form = $validated['form'];
            $section = HomepageSection::findOrFail($this->editingId);
            $settings = $section->settings ?? [];
            foreach (['eyebrow', 'text', 'button', 'link', 'source', 'image'] as $key) {
                if (array_key_exists($key, $form)) {
                    $settings[$key] = ($form[$key] ?? '') !== '' ? $form[$key] : null;
                }
            }
            if (array_key_exists('settings_title', $form)) {
                $settings['title'] = ($form['settings_title'] ?? '') ?: null;
            }
            if (array_key_exists('settings_subtitle', $form)) {
                $settings['subtitle'] = ($form['settings_subtitle'] ?? '') ?: null;
            }
            if ($section->type === 'products') {
                $settings['limit'] = max(1, min(24, (int) ($form['limit'] ?? 8)));
            }
            $settings = array_filter($settings, fn ($v) => $v !== null);
            // Immutable fields (key and type) are never taken from Livewire state.
            $section->update([
                'title' => ($form['title'] ?? '') ?: null,
                'subtitle' => ($form['subtitle'] ?? '') ?: null,
                'is_active' => (bool) ($form['is_active'] ?? false),
                'sort_order' => (int) $form['sort_order'],
                'starts_at' => ($form['starts_at'] ?? null) ?: null,
                'ends_at' => ($form['ends_at'] ?? null) ?: null,
                'settings' => $settings,
            ]);
            $audit->log('homepage_section.update', 'HomepageSection', $section->id);
            $this->showForm = false;
            $this->dispatch('toast', message: 'بخش صفحه اصلی ذخیره شد.', type: 'success');

            return;
        }

        if ($this->tab === 'banners') {
            $validated = $this->validate([
                'form.title' => ['required', 'string', 'max:190'],
                'form.subtitle' => ['nullable', 'string', 'max:500'],
                'form.link' => ['nullable', 'string', 'max:255', $this->safeLinkRule()],
                'form.button_text' => ['nullable', 'string', 'max:80'],
                'form.position' => ['required', 'string', 'max:40', 'regex:/^[a-z_]+$/'],
                'form.is_active' => ['boolean'],
                'form.sort_order' => ['required', 'integer', 'min:0', 'max:999'],
                'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            ]);
            $form = $validated['form'];
            $model = $this->editingId ? Banner::findOrFail($this->editingId) : new Banner;
            $payload = [
                'title' => $form['title'], 'subtitle' => ($form['subtitle'] ?? '') ?: null,
                'link' => ($form['link'] ?? '') ?: null, 'button_text' => ($form['button_text'] ?? '') ?: null,
                'position' => $form['position'], 'is_active' => (bool) ($form['is_active'] ?? false),
                'sort_order' => (int) $form['sort_order'],
            ];
            $this->saveWithOptionalImage($media, $validated, $payload, $model, 'banners');
            $audit->log('banner.save', 'Banner', $model->id);
        } elseif ($this->tab === 'pages') {
            $validated = $this->validate([
                'form.slug' => ['nullable', 'string', 'max:150', 'regex:/^[a-z0-9\-]*$/'],
                'form.title' => ['required', 'string', 'max:190'],
                'form.body' => ['nullable', 'string', 'max:200000'],
                'form.meta_title' => ['nullable', 'string', 'max:190'],
                'form.meta_description' => ['nullable', 'string', 'max:500'],
                'form.is_active' => ['boolean'],
                'form.show_in_footer' => ['boolean'],
                'form.sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            ]);
            $form = $validated['form'];
            $model = $this->editingId ? Page::findOrFail($this->editingId) : new Page;
            $slug = trim((string) ($form['slug'] ?? '')) ?: (Str::slug($form['title']) ?: 'page');
            if (Page::where('slug', $slug)->when($model->exists, fn ($q) => $q->where('id', '!=', $model->id))->exists()) {
                $slug .= '-'.Str::lower(Str::random(4));
            }
            $model->fill([
                'slug' => $slug, 'title' => $form['title'],
                'body' => HtmlSanitizer::clean($form['body'] ?? '') ?: null,
                'meta_title' => ($form['meta_title'] ?? '') ?: null,
                'meta_description' => ($form['meta_description'] ?? '') ?: null,
                'is_active' => (bool) ($form['is_active'] ?? false),
                'show_in_footer' => (bool) ($form['show_in_footer'] ?? false),
                'sort_order' => (int) $form['sort_order'],
            ])->save();
            $audit->log('page.save', 'Page', $model->id);
        } elseif ($this->tab === 'posts') {
            $validated = $this->validate([
                'form.title' => ['required', 'string', 'max:190'],
                'form.slug' => ['nullable', 'string', 'max:150', 'regex:/^[a-z0-9\-]*$/'],
                'form.post_category_id' => ['nullable', 'integer', 'exists:post_categories,id'],
                'form.excerpt' => ['nullable', 'string', 'max:1000'],
                'form.body' => ['required', 'string', 'min:20', 'max:200000'],
                'form.meta_title' => ['nullable', 'string', 'max:190'],
                'form.meta_description' => ['nullable', 'string', 'max:500'],
                'form.status' => ['required', 'in:draft,published'],
                'form.published_at' => ['nullable', 'date'],
                'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            ], ['form.body.required' => 'متن مقاله لازم است.']);
            $form = $validated['form'];
            $model = $this->editingId ? Post::findOrFail($this->editingId) : new Post;
            $slug = trim((string) ($form['slug'] ?? '')) ?: (Str::slug($form['title']) ?: 'post-'.Str::lower(Str::random(5)));
            if (Post::where('slug', $slug)->when($model->exists, fn ($q) => $q->where('id', '!=', $model->id))->exists()) {
                $slug .= '-'.Str::lower(Str::random(4));
            }
            $payload = [
                'title' => $form['title'], 'slug' => $slug,
                'post_category_id' => ($form['post_category_id'] ?? null) ?: null,
                'excerpt' => ($form['excerpt'] ?? '') ?: null,
                'body' => HtmlSanitizer::clean($form['body']),
                'meta_title' => ($form['meta_title'] ?? '') ?: null,
                'meta_description' => ($form['meta_description'] ?? '') ?: null,
                'status' => $form['status'] === 'published' ? 'published' : 'draft',
                'published_at' => ($form['published_at'] ?? null) ?: null,
                'author_id' => $model->author_id ?: auth()->id(),
            ];
            $this->saveWithOptionalImage($media, $validated, $payload, $model, 'posts');
            $audit->log('post.save', 'Post', $model->id);
        } else {
            $this->showForm = false;

            return;
        }
        $this->showForm = false;
        $this->image = null;
        $this->dispatch('toast', message: 'ذخیره شد.', type: 'success');
    }

    private function saveWithOptionalImage(MediaService $media, array $validated, array $payload, $model, string $folder): void
    {
        $storedPath = null;
        try {
            if (! empty($validated['image'])) {
                $storedPath = $media->storeImage($validated['image'], $folder);
                $payload[$model instanceof Post ? 'featured_image' : 'image'] = $storedPath;
            }
            $model->fill($payload)->save();
        } catch (\Throwable $e) {
            if ($storedPath) {
                $media->delete($storedPath);
            }
            throw $e;
        }
    }

    public function addPostCategory(string $name): void
    {
        $this->authorizeAdmin('content.manage');
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            return;
        }
        PostCategory::firstOrCreate(['slug' => Str::slug($name) ?: 'cat-'.Str::lower(Str::random(5))], ['name' => $name]);
    }

    public function delete(int $id, AuditService $audit): void
    {
        $this->authorizeAdmin('content.manage');
        $model = match ($this->tab) {
            'banners' => Banner::find($id),
            'pages' => Page::find($id),
            'posts' => Post::find($id),
            default => null,
        };
        if ($model && ! ($model instanceof Page && $model->slug === 'about')) {
            $model->delete();
            $audit->log($this->tab.'.delete', class_basename($model), $id);
            $this->dispatch('toast', message: 'حذف شد.');
        } else {
            $this->dispatch('toast', message: 'این مورد قابل حذف نیست.', type: 'error');
        }
    }

    public function render()
    {
        $this->authorizeAdmin('content.manage');

        return view('livewire.admin.content', [
            'sections' => HomepageSection::orderBy('sort_order')->get(),
            'banners' => Banner::orderBy('sort_order')->get(),
            'pages' => Page::orderBy('sort_order')->get(),
            'posts' => Post::with('category')->latest()->paginate(10),
            'postCategories' => PostCategory::orderBy('name')->get(),
        ]);
    }
}
