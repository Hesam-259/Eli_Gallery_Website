<?php

namespace App\Livewire\Admin;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Collection;
use App\Services\AuditService;
use App\Services\MediaService;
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
    use WithFileUploads;

    #[Url(except: 'categories')]
    public string $tab = 'categories';

    public bool $showForm = false;

    public ?int $editingId = null;

    public array $form = [];

    public $image = null;

    public function setTab(string $tab): void
    {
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
        $this->resetErrorBag();
        $this->editingId = null;
        $this->form = $this->base();
        $this->image = null;
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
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
        $this->resetErrorBag();
        $rules = [
            'form.name' => ['required', 'string', 'max:150'],
            'form.slug' => ['nullable', 'string', 'max:150', 'regex:/^[a-z0-9\-]*$/'],
            'image' => ['nullable', 'image', 'max:4096'],
        ];
        if ($this->tab === 'categories') {
            $rules['form.parent_id'] = ['nullable', 'integer', 'exists:categories,id'];
        }
        $data = $this->validate($rules);
        $name = $data['form']['name'];
        $slug = trim((string) ($data['form']['slug'] ?? '')) ?: (Str::slug($name) ?: $this->tab.'-'.Str::lower(Str::random(5)));

        if ($this->tab === 'categories') {
            if ($this->editingId && (int) $data['form']['parent_id'] === $this->editingId) {
                $this->addError('form.parent_id', 'دسته نمی‌تواند والد خودش باشد.');

                return;
            }
            $payload = [
                'name' => $name, 'slug' => $slug, 'parent_id' => $data['form']['parent_id'] ?: null,
                'description' => $data['form']['description'] ?: null, 'is_active' => (bool) $data['form']['is_active'],
                'show_in_menu' => (bool) $data['form']['show_in_menu'], 'sort_order' => (int) $data['form']['sort_order'],
                'meta_title' => $data['form']['meta_title'] ?: null, 'meta_description' => $data['form']['meta_description'] ?: null,
            ];
            if ($this->editingId && (int) $data['form']['parent_id'] && in_array((int) $data['form']['parent_id'], Category::findOrFail($this->editingId)->descendantIds(), true)) {
                $this->addError('form.parent_id', 'والد انتخاب‌شده زیرمجموعه این دسته است.');

                return;
            }
            $model = $this->editingId ? Category::findOrFail($this->editingId) : new Category;
        } elseif ($this->tab === 'brands') {
            $payload = ['name' => $name, 'slug' => $slug, 'is_active' => (bool) $data['form']['is_active']];
            $model = $this->editingId ? Brand::findOrFail($this->editingId) : new Brand;
        } else {
            $payload = [
                'name' => $name, 'slug' => $slug, 'description' => $data['form']['description'] ?: null,
                'is_active' => (bool) $data['form']['is_active'], 'is_featured' => (bool) $data['form']['is_featured'],
                'sort_order' => (int) $data['form']['sort_order'],
            ];
            $model = $this->editingId ? Collection::findOrFail($this->editingId) : new Collection;
        }

        if ($slug !== $model->slug) {
            $table = $model->getTable();
            $exists = \Illuminate\Support\Facades\DB::table($table)->where('slug', $slug)->when($model->exists, fn ($q) => $q->where('id', '!=', $model->id))->exists();
            if ($exists) {
                $slug .= '-'.Str::lower(Str::random(4));
            }
            $payload['slug'] = $slug;
        }

        if ($this->image) {
            $path = $media->storeImage($this->image, $this->tab === 'brands' ? 'content' : 'categories');
            $payload[$this->tab === 'brands' ? 'logo' : 'image'] = $path;
        }

        $model->fill($payload)->save();
        $audit->log($this->tab.'.'.($this->editingId ? 'update' : 'create'), class_basename($model), $model->id, ['name' => $name]);
        $this->showForm = false;
        $this->image = null;
        $this->dispatch('toast', message: 'با موفقیت ذخیره شد.', type: 'success');
    }

    public function delete(int $id, AuditService $audit): void
    {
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
        $categories = Category::with('parent')->withCount('products')->orderBy('sort_order')->get();
        $brands = Brand::withCount('products')->orderBy('name')->get();
        $collections = Collection::withCount('products')->orderBy('sort_order')->get();
        $parents = Category::whereNull('parent_id')->orderBy('name')->get();

        return view('livewire.admin.categories', compact('categories', 'brands', 'collections', 'parents'));
    }
}
