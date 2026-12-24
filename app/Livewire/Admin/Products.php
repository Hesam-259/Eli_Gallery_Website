<?php

namespace App\Livewire\Admin;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\AuditService;
use App\Services\InventoryService;
use App\Services\MediaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('مدیریت محصولات')]
class Products extends Component
{
    use WithFileUploads, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $category = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public array $form = [];

    public array $variants = [];

    public array $newImages = [];

    public function mount(): void
    {
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->form = [
            'name' => '', 'slug' => '', 'category_id' => '', 'brand_id' => '', 'price' => 0, 'previous_price' => '',
            'gender' => 'women', 'short_description' => '', 'description' => '', 'material' => '',
            'fabric_details' => '', 'care_instructions' => '', 'size_guide' => '', 'badge' => '',
            'is_active' => true, 'is_featured' => false, 'show_in_new_arrivals' => false, 'show_in_best_sellers' => false,
            'meta_title' => '', 'meta_description' => '',
        ];
        $this->variants = [];
        $this->newImages = [];
        $this->editingId = null;
    }

    public function create(): void
    {
        $this->resetErrorBag();
        $this->resetForm();
        $this->variants = [['id' => null, 'sku' => '', 'color' => '', 'color_hex' => '#000000', 'size' => '', 'price_adjustment' => 0, 'stock_quantity' => 0, 'is_active' => true]];
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->resetErrorBag();
        $product = Product::with('variants', 'images')->findOrFail($id);
        $this->editingId = $product->id;
        $this->form = [
            'name' => $product->name, 'slug' => $product->slug, 'category_id' => $product->category_id, 'brand_id' => $product->brand_id,
            'price' => $product->price, 'previous_price' => $product->previous_price, 'gender' => $product->gender,
            'short_description' => $product->short_description, 'description' => $product->description, 'material' => $product->material,
            'fabric_details' => $product->fabric_details, 'care_instructions' => $product->care_instructions, 'size_guide' => $product->size_guide,
            'badge' => $product->badge, 'is_active' => $product->is_active, 'is_featured' => $product->is_featured,
            'show_in_new_arrivals' => $product->show_in_new_arrivals, 'show_in_best_sellers' => $product->show_in_best_sellers,
            'meta_title' => $product->meta_title, 'meta_description' => $product->meta_description,
        ];
        $this->variants = $product->variants->map(fn ($v) => [
            'id' => $v->id, 'sku' => $v->sku, 'color' => $v->color, 'color_hex' => $v->color_hex ?: '#000000',
            'size' => $v->size, 'price_adjustment' => $v->price_adjustment, 'stock_quantity' => $v->stock_quantity, 'is_active' => $v->is_active,
        ])->all();
        if (empty($this->variants)) {
            $this->variants = [['id' => null, 'sku' => '', 'color' => '', 'color_hex' => '#000000', 'size' => '', 'price_adjustment' => 0, 'stock_quantity' => 0, 'is_active' => true]];
        }
        $this->newImages = [];
        $this->showForm = true;
    }

    public function addVariantRow(): void
    {
        $this->variants[] = ['id' => null, 'sku' => '', 'color' => '', 'color_hex' => '#000000', 'size' => '', 'price_adjustment' => 0, 'stock_quantity' => 0, 'is_active' => true];
    }

    public function removeVariantRow(int $index): void
    {
        $row = $this->variants[$index] ?? null;
        if ($row && ! empty($row['id'])) {
            $variant = ProductVariant::find($row['id']);
            if ($variant) {
                if ($variant->reserved_quantity > 0) {
                    $this->dispatch('toast', message: 'این تنوع رزرو فعال دارد و حذف نمی‌شود؛ آن را غیرفعال کنید.', type: 'error');

                    return;
                }
                $variant->delete();
            }
        }
        unset($this->variants[$index]);
        $this->variants = array_values($this->variants);
    }

    public function removeImage(int $imageId, MediaService $media): void
    {
        $image = \App\Models\ProductImage::find($imageId);
        if ($image) {
            $media->delete($image->path);
            $image->delete();
        }
        $this->dispatch('toast', message: 'تصویر حذف شد.');
    }

    public function save(InventoryService $inventory, MediaService $media, AuditService $audit): void
    {
        $this->resetErrorBag();
        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:200'],
            'form.slug' => ['nullable', 'string', 'max:200', 'regex:/^[a-z0-9\-]*$/'],
            'form.category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'form.brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'form.price' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'form.previous_price' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'form.gender' => ['required', 'in:women,men,unisex,kids'],
            'form.short_description' => ['nullable', 'string', 'max:500'],
            'form.description' => ['nullable', 'string', 'max:60000'],
            'form.material' => ['nullable', 'string', 'max:120'],
            'form.badge' => ['nullable', 'string', 'max:40'],
            'form.meta_title' => ['nullable', 'string', 'max:190'],
            'form.meta_description' => ['nullable', 'string', 'max:500'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.sku' => ['nullable', 'string', 'max:64'],
            'variants.*.color' => ['nullable', 'string', 'max:60'],
            'variants.*.size' => ['nullable', 'string', 'max:30'],
            'variants.*.price_adjustment' => ['nullable', 'integer', 'min:-999999999', 'max:999999999'],
            'variants.*.stock_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'newImages.*' => ['nullable', 'image', 'max:4096'],
        ], [
            'form.name.required' => 'نام محصول را وارد کنید.',
            'form.price.required' => 'قیمت محصول را وارد کنید.',
            'variants.min' => 'حداقل یک تنوع (رنگ/سایز) لازم است.',
        ]);

        $product = DB::transaction(function () use ($data, $inventory, $media) {
            $slug = trim((string) ($data['form']['slug'] ?? '')) ?: (Str::slug($data['form']['name']) ?: 'product');
            if ($slug === 'product' || Product::where('slug', $slug)->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId))->exists()) {
                $slug .= '-'.Str::lower(Str::random(5));
            }
            $payload = [
                'name' => $data['form']['name'], 'slug' => $slug, 'category_id' => $data['form']['category_id'] ?: null,
                'brand_id' => $data['form']['brand_id'] ?: null, 'price' => (int) $data['form']['price'],
                'previous_price' => $data['form']['previous_price'] !== '' && $data['form']['previous_price'] !== null ? (int) $data['form']['previous_price'] : null,
                'gender' => $data['form']['gender'], 'short_description' => $data['form']['short_description'] ?: null,
                'description' => $data['form']['description'] ?: null, 'material' => $data['form']['material'] ?: null,
                'fabric_details' => $data['form']['fabric_details'] ?: null, 'care_instructions' => $data['form']['care_instructions'] ?: null,
                'size_guide' => $data['form']['size_guide'] ?: null, 'badge' => $data['form']['badge'] ?: null,
                'is_active' => (bool) $data['form']['is_active'], 'is_featured' => (bool) $data['form']['is_featured'],
                'show_in_new_arrivals' => (bool) $data['form']['show_in_new_arrivals'], 'show_in_best_sellers' => (bool) $data['form']['show_in_best_sellers'],
                'meta_title' => $data['form']['meta_title'] ?: null, 'meta_description' => $data['form']['meta_description'] ?: null,
            ];
            if ($this->editingId) {
                $product = Product::findOrFail($this->editingId);
                $product->update($payload);
            } else {
                $product = Product::create($payload + ['published_at' => now()]);
            }

            foreach ($this->variants as $row) {
                $sku = trim((string) ($row['sku'] ?? ''));
                if ($sku === '') {
                    $sku = 'ELI-'.$product->id.'-'.Str::upper(Str::random(5));
                }
                $meta = [
                    'sku' => $sku, 'color' => ($row['color'] ?? '') ?: null, 'color_hex' => ($row['color_hex'] ?? '') ?: null,
                    'size' => ($row['size'] ?? '') ?: null, 'price_adjustment' => (int) ($row['price_adjustment'] ?? 0),
                    'is_active' => (bool) ($row['is_active'] ?? true),
                ];
                if (! empty($row['id'])) {
                    $variant = ProductVariant::where('product_id', $product->id)->findOrFail($row['id']);
                    $variant->update($meta);
                    if ((int) $variant->stock_quantity !== (int) $row['stock_quantity']) {
                        $inventory->adjust($variant->id, (int) $row['stock_quantity'], 'admin_adjust', auth()->id(), null, 'ویرایش از فرم محصول');
                    }
                } else {
                    $variant = ProductVariant::create($meta + ['product_id' => $product->id, 'stock_quantity' => 0]);
                    if ((int) $row['stock_quantity'] > 0) {
                        $inventory->adjust($variant->id, (int) $row['stock_quantity'], 'initial_stock', auth()->id(), null, 'ثبت اولیه محصول');
                    }
                }
            }

            foreach ($this->newImages as $upload) {
                $path = $media->storeImage($upload, 'products');
                $product->images()->create([
                    'path' => $path, 'alt' => $product->name,
                    'is_primary' => $product->images()->count() === 0,
                    'sort_order' => (int) $product->images()->max('sort_order') + 1,
                ]);
            }

            return $product;
        });

        $audit->log($this->editingId ? 'product.update' : 'product.create', 'Product', $product->id, ['name' => $product->name]);
        $this->showForm = false;
        $this->resetForm();
        $this->dispatch('toast', message: 'محصول ذخیره شد.', type: 'success');
    }

    public function toggleActive(int $id, AuditService $audit): void
    {
        $product = Product::findOrFail($id);
        $product->update(['is_active' => ! $product->is_active]);
        $audit->log('product.toggle_active', 'Product', $product->id, ['is_active' => $product->is_active]);
        $this->dispatch('toast', message: $product->is_active ? 'محصول منتشر شد.' : 'محصول از فروشگاه برداشته شد.');
    }

    public function delete(int $id, AuditService $audit, MediaService $media): void
    {
        $product = Product::with('images')->findOrFail($id);
        if ($product->variants()->where('reserved_quantity', '>', 0)->exists()) {
            $this->dispatch('toast', message: 'این محصول رزرو فعال دارد و قابل حذف نیست.', type: 'error');

            return;
        }
        foreach ($product->images as $image) {
            $media->delete($image->path);
        }
        $product->delete();
        $audit->log('product.delete', 'Product', $id, ['name' => $product->name]);
        $this->dispatch('toast', message: 'محصول حذف شد.');
    }

    public function render()
    {
        $products = Product::with(['images', 'category', 'variants'])
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$this->search.'%')->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', '%'.$this->search.'%'))))
            ->when($this->category !== '', fn ($q) => $q->where('category_id', $this->category))
            ->latest('id')->paginate(10);
        $categories = Category::orderBy('name')->get();
        $brands = Brand::orderBy('name')->get();
        $editing = $this->editingId ? Product::with('images')->find($this->editingId) : null;

        return view('livewire.admin.products', compact('products', 'categories', 'brands', 'editing'));
    }
}
