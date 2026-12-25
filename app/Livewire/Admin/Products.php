<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Services\AuditService;
use App\Services\InventoryService;
use App\Services\MediaService;
use App\Support\HtmlSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
    use AuthorizesAdmin, WithFileUploads, WithPagination;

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
        $this->authorizeAdmin('products.manage');
        $this->resetErrorBag();
        $this->resetForm();
        $this->variants = [['id' => null, 'sku' => '', 'color' => '', 'color_hex' => '#000000', 'size' => '', 'price_adjustment' => 0, 'stock_quantity' => 0, 'is_active' => true]];
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeAdmin('products.manage');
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
        $this->authorizeAdmin('products.manage');
        $this->variants[] = ['id' => null, 'sku' => '', 'color' => '', 'color_hex' => '#000000', 'size' => '', 'price_adjustment' => 0, 'stock_quantity' => 0, 'is_active' => true];
    }

    public function removeVariantRow(int $index): void
    {
        $this->authorizeAdmin('products.manage');
        $row = $this->variants[$index] ?? null;
        if ($row && ! empty($row['id'])) {
            $variant = ProductVariant::where('product_id', $this->editingId)->find($row['id']);
            if ($variant) {
                if ($variant->reserved_quantity > 0) {
                    $this->dispatch('toast', message: 'این تنوع رزرو فعال دارد و حذف نمی‌شود؛ آن را غیرفعال کنید.', type: 'error');

                    return;
                }
                if ($variant->orderItems()->exists()) {
                    $this->dispatch('toast', message: 'این تنوع در سفارش‌ها استفاده شده و حذف نمی‌شود؛ آن را غیرفعال کنید.', type: 'error');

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
        $this->authorizeAdmin('products.manage');
        $image = ProductImage::find($imageId);
        if ($image) {
            $path = $image->path;
            DB::transaction(fn () => $image->delete());
            $media->delete($path);
        }
        $this->dispatch('toast', message: 'تصویر حذف شد.');
    }

    public function save(InventoryService $inventory, MediaService $media, AuditService $audit): void
    {
        $this->authorizeAdmin('products.manage');
        $this->resetErrorBag();
        $validated = $this->validate([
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
            'form.fabric_details' => ['nullable', 'string', 'max:5000'],
            'form.care_instructions' => ['nullable', 'string', 'max:5000'],
            'form.size_guide' => ['nullable', 'string', 'max:5000'],
            'form.badge' => ['nullable', 'string', 'max:40'],
            'form.is_active' => ['boolean'],
            'form.is_featured' => ['boolean'],
            'form.show_in_new_arrivals' => ['boolean'],
            'form.show_in_best_sellers' => ['boolean'],
            'form.meta_title' => ['nullable', 'string', 'max:190'],
            'form.meta_description' => ['nullable', 'string', 'max:500'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.sku' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9\-_]*$/'],
            'variants.*.color' => ['nullable', 'string', 'max:60'],
            'variants.*.color_hex' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'variants.*.size' => ['nullable', 'string', 'max:30'],
            'variants.*.price_adjustment' => ['nullable', 'integer', 'min:-999999999', 'max:999999999'],
            'variants.*.stock_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'variants.*.is_active' => ['boolean'],
            'newImages.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'form.name.required' => 'نام محصول را وارد کنید.',
            'form.price.required' => 'قیمت محصول را وارد کنید.',
            'variants.min' => 'حداقل یک تنوع (رنگ/سایز) لازم است.',
            'variants.*.color_hex.regex' => 'کد رنگ باید به شکل #RRGGBB باشد.',
        ]);

        $form = $validated['form'];
        $variantRows = array_values($validated['variants']);
        $newImages = $validated['newImages'] ?? [];
        $editingId = $this->editingId;

        // Validate variant final price and SKU uniqueness before writing anything.
        $seenSkus = [];
        foreach ($variantRows as $index => $row) {
            $finalPrice = (int) $form['price'] + (int) ($row['price_adjustment'] ?? 0);
            if ($finalPrice <= 0) {
                $this->addError('variants.'.$index.'.price_adjustment', 'قیمت نهایی تنوع باید بیشتر از صفر باشد.');

                return;
            }
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku !== '') {
                if (isset($seenSkus[$sku])) {
                    $this->addError('variants.'.$index.'.sku', 'کد کالا تکراری است.');

                    return;
                }
                $seenSkus[$sku] = true;
                $exists = ProductVariant::where('sku', $sku)
                    ->when(! empty($row['id']), fn ($q) => $q->where('id', '!=', (int) $row['id']))
                    ->exists();
                if ($exists) {
                    $this->addError('variants.'.$index.'.sku', 'این کد کالا قبلا برای تنوع دیگری ثبت شده است.');

                    return;
                }
            }
        }

        $storedPaths = [];
        try {
            $product = DB::transaction(function () use ($form, $variantRows, $newImages, $editingId, $inventory, $media, &$storedPaths) {
                $slug = trim((string) ($form['slug'] ?? '')) ?: (Str::slug($form['name']) ?: 'product');
                if ($slug === 'product' || Product::where('slug', $slug)->when($editingId, fn ($q) => $q->where('id', '!=', $editingId))->exists()) {
                    $slug .= '-'.Str::lower(Str::random(5));
                }
                $payload = [
                    'name' => $form['name'], 'slug' => $slug, 'category_id' => ($form['category_id'] ?? null) ?: null,
                    'brand_id' => ($form['brand_id'] ?? null) ?: null, 'price' => (int) $form['price'],
                    'previous_price' => ($form['previous_price'] ?? '') !== '' && ($form['previous_price'] ?? null) !== null ? (int) $form['previous_price'] : null,
                    'gender' => $form['gender'], 'short_description' => ($form['short_description'] ?? '') ?: null,
                    'description' => HtmlSanitizer::clean($form['description'] ?? '') ?: null,
                    'material' => ($form['material'] ?? '') ?: null,
                    'fabric_details' => ($form['fabric_details'] ?? '') ?: null,
                    'care_instructions' => ($form['care_instructions'] ?? '') ?: null,
                    'size_guide' => ($form['size_guide'] ?? '') ?: null,
                    'badge' => ($form['badge'] ?? '') ?: null,
                    'is_active' => (bool) ($form['is_active'] ?? false),
                    'is_featured' => (bool) ($form['is_featured'] ?? false),
                    'show_in_new_arrivals' => (bool) ($form['show_in_new_arrivals'] ?? false),
                    'show_in_best_sellers' => (bool) ($form['show_in_best_sellers'] ?? false),
                    'meta_title' => ($form['meta_title'] ?? '') ?: null,
                    'meta_description' => ($form['meta_description'] ?? '') ?: null,
                ];
                if ($editingId) {
                    $product = Product::findOrFail($editingId);
                    $product->update($payload);
                } else {
                    $product = Product::create($payload + ['published_at' => now()]);
                }

                foreach ($variantRows as $index => $row) {
                    $variantId = ! empty($row['id']) ? (int) $row['id'] : null;
                    $variant = null;
                    if ($variantId) {
                        $variant = ProductVariant::where('product_id', $product->id)->find($variantId);
                        if (! $variant) {
                            throw ValidationException::withMessages(['variants.'.$index.'.id' => 'تنوع انتخاب‌شده متعلق به این محصول نیست.']);
                        }
                    }
                    $sku = trim((string) ($row['sku'] ?? ''));
                    if ($sku === '') {
                        do {
                            $sku = 'ELI-'.$product->id.'-'.Str::upper(Str::random(6));
                        } while (ProductVariant::where('sku', $sku)->exists());
                    } else {
                        $dup = ProductVariant::where('sku', $sku)
                            ->when($variant, fn ($q) => $q->where('id', '!=', $variant->id))->exists();
                        if ($dup) {
                            throw ValidationException::withMessages(['variants.'.$index.'.sku' => 'این کد کالا قبلا ثبت شده است.']);
                        }
                    }
                    $meta = [
                        'sku' => $sku,
                        'color' => ($row['color'] ?? '') ?: null,
                        'color_hex' => $row['color_hex'] ?? '#000000',
                        'size' => ($row['size'] ?? '') ?: null,
                        'price_adjustment' => (int) ($row['price_adjustment'] ?? 0),
                        'is_active' => (bool) ($row['is_active'] ?? false),
                    ];
                    $targetStock = (int) $row['stock_quantity'];
                    if ($variant) {
                        $variant->update($meta);
                        if ((int) $variant->stock_quantity !== $targetStock) {
                            $inventory->adjust($variant->id, $targetStock, 'admin_adjust', auth()->id(), null, 'ویرایش از فرم محصول');
                        }
                    } else {
                        $variant = ProductVariant::create($meta + ['product_id' => $product->id, 'stock_quantity' => 0]);
                        if ($targetStock > 0) {
                            $inventory->adjust($variant->id, $targetStock, 'initial_stock', auth()->id(), null, 'ثبت اولیه محصول');
                        }
                    }
                }

                foreach ($newImages as $upload) {
                    if (! $upload) {
                        continue;
                    }
                    $path = $media->storeImage($upload, 'products');
                    $storedPaths[] = $path;
                    $product->images()->create([
                        'path' => $path, 'alt' => $product->name,
                        'is_primary' => $product->images()->count() === 0,
                        'sort_order' => (int) $product->images()->max('sort_order') + 1,
                    ]);
                }

                return $product;
            });
        } catch (\Throwable $e) {
            // Roll back orphaned media if the database transaction failed.
            foreach ($storedPaths as $path) {
                $media->delete($path);
            }
            throw $e;
        }

        $audit->log($editingId ? 'product.update' : 'product.create', 'Product', $product->id, ['name' => $product->name]);
        $this->showForm = false;
        $this->resetForm();
        $this->dispatch('toast', message: 'محصول ذخیره شد.', type: 'success');
    }

    public function toggleActive(int $id, AuditService $audit): void
    {
        $this->authorizeAdmin('products.manage');
        $product = Product::findOrFail($id);
        $product->update(['is_active' => ! $product->is_active]);
        $audit->log('product.toggle_active', 'Product', $product->id, ['is_active' => $product->is_active]);
        $this->dispatch('toast', message: $product->is_active ? 'محصول منتشر شد.' : 'محصول از فروشگاه برداشته شد.');
    }

    public function delete(int $id, AuditService $audit, MediaService $media): void
    {
        $this->authorizeAdmin('products.manage');
        $product = Product::with('images')->findOrFail($id);
        if ($product->variants()->where('reserved_quantity', '>', 0)->exists()) {
            $this->dispatch('toast', message: 'این محصول رزرو فعال دارد و قابل حذف نیست.', type: 'error');

            return;
        }
        $imagePaths = $product->images->pluck('path')->all();
        // Delete database rows first; only remove files after the commit succeeds.
        DB::transaction(fn () => $product->delete());
        foreach ($imagePaths as $path) {
            $media->delete($path);
        }
        $audit->log('product.delete', 'Product', $id, ['name' => $product->name]);
        $this->dispatch('toast', message: 'محصول حذف شد.');
    }

    public function render()
    {
        $this->authorizeAdmin('products.view');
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
