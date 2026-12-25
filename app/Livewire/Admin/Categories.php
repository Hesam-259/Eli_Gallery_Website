<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Collection;
use App\Services\AuditService;
use App\Services\MediaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.admin')]
#[Title('دسته‌بندی‌ها، برندها و کالکشن‌ها')]
class Categories extends Component
{
    use AuthorizesAdmin, WithFileUploads;

    #[Url(except: 'categories')]
    public string $tab = 'categories';

    public bool $showForm = false;

    public ?int $editingId = null;

    public array $form = [];

    public $image = null;

    public function setTab(string $tab): void
    {
        $this->authorizeAdmin('categories.manage');
        $this->tab = $tab;
        $this->showForm = false;
        $this->resetErrorBag();
    }

    private function base(): array
    {
        return match ($this->tab) {
            'brands' => ['name' => '', 'slug' => '', 'is_active' => true],
            'collections' => ['name' => '', 'slug' => '', 'description' => '', 'is_active' => true, 'is_featured' => false, 'sort_order' => 0],
            default => ['name' => '', 'slug' => '', 'parent_id' => '', 'description' => '', 'is_active' => true, 'show_in_menu' => true, 'sort_order' => 0, 'meta_title' => '', 'meta_description' => ''],
        };
    }

    public function create(): void
    {
        $this->authorizeAdmin('categories.manage');
        $this->resetErrorBag();
        $this->editingId = null;
        $this->form = $this->base();
        $this->image = null;
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeAdmin('categories.manage');
        $this->resetErrorBag();
        $model = match ($this->tab) {
            'brands' => Brand::findOrFail($id),
            'collections' => Collection::findOrFail($id),
            default => Category::findOrFail($id),
        };
        $this->editingId = $model->id;
        $this->form = array_merge($this->base(), $model->only(array_keys($this->base())));
        $this->image = null;
        $this->showForm = true;
    }

    public function save(MediaService $media, AuditService $audit): void
    {
        $this->authorizeAdmin('categories.manage');
        $this->resetErrorBag();
        $rules = [
            'form.name' => ['required', 'string', 'max:150'],
            'form.slug' => ['nullable', 'string', 'max:150', 'regex:/^[a-z0-9\-]*$/'],
            'form.is_active' => ['boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
        if ($this->tab === 'categories') {
            $rules['form.parent_id'] = ['nullable', 'integer', 'exists:categories,id'];
            $rules['form.description'] = ['nullable', 'string', 'max:5000'];
            $rules['form.show_in_menu'] = ['boolean'];
            $rules['form.sort_order'] = ['required', 'integer', 'min:0', 'max:9999'];
            $rules['form.meta_title'] = ['nullable', 'string', 'max:190'];
            $rules['form.meta_description'] = ['nullable', 'string', 'max:500'];
        } elseif ($this->tab === 'collections') {
            $rules['form.description'] = ['nullable', 'string', 'max:5000'];
            $rules['form.is_featured'] = ['boolean'];
            $rules['form.sort_order'] = ['required', 'integer', 'min:0', 'max:9999'];
        }
        $validated = $this->validate($rules);
        $form = $validated['form'];
        $name = $form['name'];
        $slug = trim((string) ($form['slug'] ?? '')) ?: (Str::slug($name) ?: $this->tab.'-'.Str::lower(Str::random(5)));

        if ($this->tab === 'categories') {
            if ($this->editingId) {
                $editing = Category::findOrFail($this->editingId);
                $parentId = ! empty($form['parent_id']) ? (int) $form['parent_id'] : null;
                if ($parentId !== null && in_array($parentId, $editing->descendantIds(), true)) {
                    $this->addError('form.parent_id', $parentId === $editing->id
                        ? 'دسته نمی‌تواند والد خودش باشد.'
                        : 'والد انتخاب‌شده زیرمجموعه این دسته است.');

                    return;
                }
            }
            $payload = [
                'name' => $name, 'slug' => $slug, 'parent_id' => ($form['parent_id'] ?? null) ?: null,
                'description' => ($form['description'] ?? '') ?: null,
                'is_active' => (bool) ($form['is_active'] ?? false),
                'show_in_menu' => (bool) ($form['show_in_menu'] ?? false),
                'sort_order' => (int) ($form['sort_order'] ?? 0),
                'meta_title' => ($form['meta_title'] ?? '') ?: null,
                'meta_description' => ($form['meta_description'] ?? '') ?: null,
            ];
            $model = $this->editingId ? Category::findOrFail($this->editingId) : new Category;
        } elseif ($this->tab === 'brands') {
            $payload = [
                'name' => $name, 'slug' => $slug,
                'is_active' => (bool) ($form['is_active'] ?? false),
            ];
            $model = $this->editingId ? Brand::findOrFail($this->editingId) : new Brand;
        } else {
            $payload = [
                'name' => $name, 'slug' => $slug, 'description' => ($form['description'] ?? '') ?: null,
                'is_active' => (bool) ($form['is_active'] ?? false),
                'is_featured' => (bool) ($form['is_featured'] ?? false),
                'sort_order' => (int) ($form['sort_order'] ?? 0),
            ];
            $model = $this->editingId ? Collection::findOrFail($this->editingId) : new Collection;
        }

        $table = $model->getTable();
        $exists = DB::table($table)->where('slug', $slug)
            ->when($model->exists, fn ($q) => $q->where('id', '!=', $model->id))->exists();
        if ($exists) {
            $slug .= '-'.Str::lower(Str::random(4));
        }
        $payload['slug'] = $slug;

        $storedPath = null;
        try {
            if ($this->image) {
                $storedPath = $media->storeImage($this->image, $this->tab === 'brands' ? 'content' : 'categories');
                $payload[$this->tab === 'brands' ? 'logo' : 'image'] = $storedPath;
            }
            $model->fill($payload)->save();
        } catch (\Throwable $e) {
            if ($storedPath) {
                $media->delete($storedPath);
            }
            throw $e;
        }

        $audit->log($this->tab.'.'.($this->editingId ? 'update' : 'create'), class_basename($model), $model->id, ['name' => $name]);
        $this->showForm = false;
        $this->image = null;
        $this->dispatch('toast', message: 'با موفقیت ذخیره شد.', type: 'success');
    }

    public function delete(int $id, AuditService $audit): void
    {
        $this->authorizeAdmin('categories.manage');
        if ($this->tab === 'categories') {
            $model = Category::findOrFail($id);
            if ($model->children()->exists() || $model->products()->exists()) {
                $this->dispatch('toast', message: 'ابتدا زیرمجموعه‌ها و محصولات این دسته را جابه‌جا کنید.', type: 'error');

                return;
            }
        } elseif ($this->tab === 'brands') {
            $model = Brand::findOrFail($id);
            if ($model->products()->exists()) {
                $this->dispatch('toast', message: 'این برند محصول دارد و حذف نمی‌شود.', type: 'error');

                return;
            }
        } else {
            $model = Collection::find($id);
        }
        if ($model) {
            $model->delete();
            $audit->log($this->tab.'.delete', class_basename($model), $id);
        }
        $this->dispatch('toast', message: 'حذف شد.');
    }

    public function render()
    {
        $this->authorizeAdmin('categories.manage');
        $categories = Category::with('parent')->withCount('products')->orderBy('sort_order')->get();
        $brands = Brand::withCount('products')->orderBy('name')->get();
        $collections = Collection::withCount('products')->orderBy('sort_order')->get();
        $parents = Category::whereNull('parent_id')->orderBy('name')->get();

        return view('livewire.admin.categories', compact('categories', 'brands', 'collections', 'parents'));
    }
}
