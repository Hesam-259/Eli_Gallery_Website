<?php

namespace App\Livewire\Admin;

use App\Models\Banner;
use App\Models\HomepageSection;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Services\AuditService;
use App\Services\MediaService;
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
    use WithFileUploads, WithPagination;

    #[Url(except: 'sections')]
    public string $tab = 'sections';

    public bool $showForm = false;

    public ?int $editingId = null;

    public array $form = [];

    public $image = null;

    public function setTab(string $tab): void
    {
        $this->tab = $tab;
        $this->showForm = false;
        $this->editingId = null;
        $this->resetErrorBag();
    }

    public function create(): void
    {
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
        $this->resetErrorBag();
        $section = HomepageSection::findOrFail($id);
        $this->editingId = $section->id;
        $s = $section->settings ?? [];
        $this->form = [
            'title' => $section->title, 'subtitle' => $section->subtitle, 'is_active' => $section->is_active, 'sort_order' => $section->sort_order,
            'starts_at' => $section->starts_at?->format('Y-m-d\TH:i') ?? '', 'ends_at' => $section->ends_at?->format('Y-m-d\TH:i') ?? '',
            'settings_title' => $s['title'] ?? '', 'eyebrow' => $s['eyebrow'] ?? '', 'settings_subtitle' => $s['subtitle'] ?? '',
            'image' => $s['image'] ?? '', 'text' => $s['text'] ?? '', 'button' => $s['button'] ?? '', 'link' => $s['link'] ?? '',
            'source' => $s['source'] ?? '', 'limit' => $s['limit'] ?? 8, 'type' => $section->type, 'key' => $section->key,
        ];
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->resetErrorBag();
        $this->image = null;
        $model = match ($this->tab) {
            'banners' => Banner::findOrFail($id),
            'pages' => Page::findOrFail($id),
            'posts' => Post::findOrFail($id),
            default => null,
        };
        $this->editingId = $id;
        $this->form = $model->only(array_keys(match ($this->tab) {
            'banners' => ['title' => '', 'subtitle' => '', 'link' => '', 'button_text' => '', 'position' => '', 'is_active' => '', 'sort_order' => ''],
            'pages' => ['slug' => '', 'title' => '', 'body' => '', 'meta_title' => '', 'meta_description' => '', 'is_active' => '', 'show_in_footer' => '', 'sort_order' => ''],
            default => ['title' => '', 'slug' => '', 'post_category_id' => '', 'excerpt' => '', 'body' => '', 'meta_title' => '', 'meta_description' => '', 'status' => '', 'published_at' => ''],
        }));
        if ($model instanceof Post) {
            $this->form['published_at'] = $model->published_at?->format('Y-m-d\TH:i') ?? '';
        }
        $this->showForm = true;
    }

    public function save(AuditService $audit, MediaService $media): void
    {
        $this->resetErrorBag();
        if ($this->tab === 'sections') {
            $data = $this->validate(['form.title' => ['nullable', 'string', 'max:190'], 'form.subtitle' => ['nullable', 'string', 'max:500'], 'form.sort_order' => ['required', 'integer', 'min:0', 'max:999']]);
            $section = HomepageSection::findOrFail($this->editingId);
            $settings = $section->settings ?? [];
            foreach (['eyebrow', 'text', 'button', 'link', 'source', 'image'] as $key) {
                if (array_key_exists($key, $this->form)) {
                    $settings[$key] = $this->form[$key] ?: null;
                }
            }
            if (isset($this->form['settings_title'])) {
                $settings['title'] = $this->form['settings_title'] ?: null;
            }
            if (isset($this->form['settings_subtitle'])) {
                $settings['subtitle'] = $this->form['settings_subtitle'] ?: null;
            }
            if ($section->type === 'products') {
                $settings['limit'] = max(1, min(24, (int) ($this->form['limit'] ?? 8)));
            }
            $settings = array_filter($settings, fn ($v) => $v !== null);
            $section->update([
                'title' => $data['form']['title'] ?: null, 'subtitle' => $data['form']['subtitle'] ?: null,
                'is_active' => (bool) ($this->form['is_active'] ?? false), 'sort_order' => (int) $data['form']['sort_order'],
                'starts_at' => $this->form['starts_at'] ?: null, 'ends_at' => $this->form['ends_at'] ?: null, 'settings' => $settings,
            ]);
            $audit->log('homepage_section.update', 'HomepageSection', $section->id);
            $this->showForm = false;
            $this->dispatch('toast', message: 'بخش صفحه اصلی ذخیره شد.', type: 'success');

            return;
        }

        if ($this->tab === 'banners') {
            $data = $this->validate(['form.title' => ['required', 'string', 'max:190'], 'form.link' => ['nullable', 'string', 'max:255'], 'image' => ['nullable', 'image', 'max:4096']]);
            $model = $this->editingId ? Banner::findOrFail($this->editingId) : new Banner;
            $payload = ['title' => $data['form']['title'], 'subtitle' => $this->form['subtitle'] ?: null, 'link' => $this->form['link'] ?: null, 'button_text' => $this->form['button_text'] ?: null, 'position' => $this->form['position'] ?: 'home_middle', 'is_active' => (bool) $this->form['is_active'], 'sort_order' => (int) $this->form['sort_order']];
            if ($this->image) {
                $payload['image'] = $media->storeImage($this->image, 'banners');
            }
            $model->fill($payload)->save();
            $audit->log('banner.save', 'Banner', $model->id);
        } elseif ($this->tab === 'pages') {
            $data = $this->validate(['form.title' => ['required', 'string', 'max:190'], 'form.body' => ['nullable', 'string', 'max:200000']]);
            $model = $this->editingId ? Page::findOrFail($this->editingId) : new Page;
            $slug = trim((string) $this->form['slug']) ?: (Str::slug($data['form']['title']) ?: 'page');
            if (Page::where('slug', $slug)->when($model->exists, fn ($q) => $q->where('id', '!=', $model->id))->exists()) {
                $slug .= '-'.Str::lower(Str::random(4));
            }
            $model->fill(['slug' => $slug, 'title' => $data['form']['title'], 'body' => $this->form['body'] ?: null, 'meta_title' => $this->form['meta_title'] ?: null, 'meta_description' => $this->form['meta_description'] ?: null, 'is_active' => (bool) $this->form['is_active'], 'show_in_footer' => (bool) $this->form['show_in_footer'], 'sort_order' => (int) $this->form['sort_order']])->save();
            $audit->log('page.save', 'Page', $model->id);
        } else {
            $data = $this->validate(['form.title' => ['required', 'string', 'max:190'], 'form.body' => ['required', 'string', 'min:20']], ['form.body.required' => 'متن مقاله لازم است.']);
            $model = $this->editingId ? Post::findOrFail($this->editingId) : new Post;
            $slug = trim((string) $this->form['slug']) ?: (Str::slug($data['form']['title']) ?: 'post-'.Str::lower(Str::random(5)));
            if (Post::where('slug', $slug)->when($model->exists, fn ($q) => $q->where('id', '!=', $model->id))->exists()) {
                $slug .= '-'.Str::lower(Str::random(4));
            }
            $payload = ['title' => $data['form']['title'], 'slug' => $slug, 'post_category_id' => $this->form['post_category_id'] ?: null, 'excerpt' => $this->form['excerpt'] ?: null, 'body' => $data['form']['body'], 'meta_title' => $this->form['meta_title'] ?: null, 'meta_description' => $this->form['meta_description'] ?: null, 'status' => $this->form['status'] === 'published' ? 'published' : 'draft', 'published_at' => $this->form['published_at'] ?: null, 'author_id' => $model->author_id ?: auth()->id()];
            if ($this->image) {
                $payload['featured_image'] = $media->storeImage($this->image, 'posts');
            }
            $model->fill($payload)->save();
            $audit->log('post.save', 'Post', $model->id);
        }
        $this->showForm = false;
        $this->image = null;
        $this->dispatch('toast', message: 'ذخیره شد.', type: 'success');
    }

    public function addPostCategory(string $name): void
    {
        $name = trim($name);
        if ($name === '') {
            return;
        }
        PostCategory::firstOrCreate(['slug' => Str::slug($name) ?: 'cat-'.Str::lower(Str::random(5))], ['name' => $name]);
    }

    public function delete(int $id, AuditService $audit): void
    {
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
        return view('livewire.admin.content', [
            'sections' => HomepageSection::orderBy('sort_order')->get(),
            'banners' => Banner::orderBy('sort_order')->get(),
            'pages' => Page::orderBy('sort_order')->get(),
            'posts' => Post::with('category')->latest()->paginate(10),
            'postCategories' => PostCategory::orderBy('name')->get(),
        ]);
    }
}
