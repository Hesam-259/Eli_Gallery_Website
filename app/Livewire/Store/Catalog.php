<?php

namespace App\Livewire\Store;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Persian;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.store')]
class Catalog extends Component
{
    use WithPagination;

    public ?int $categoryId = null;

    public ?int $collectionId = null;

    public ?string $categoryName = null;

    public ?string $collectionName = null;

    #[Url(as: 'q', except: '')]
    public string $q = '';

    #[Url(except: [])]
    public array $color = [];

    #[Url(except: [])]
    public array $size = [];

    #[Url(except: '')]
    public string $gender = '';

    #[Url(except: '')]
    public string $brand = '';

    #[Url(except: '')]
    public string $minPrice = '';

    #[Url(except: '')]
    public string $maxPrice = '';

    #[Url(except: 'newest')]
    public string $sort = 'newest';

    #[Url(except: false)]
    public bool $inStock = false;

    #[Url(except: false)]
    public bool $discounted = false;

    public bool $showFilters = false;

    public function mount(?Category $category = null, ?Collection $collection = null): void
    {
        if ($category) {
            abort_unless($category->is_active, 404);
            $this->categoryId = $category->id;
            $this->categoryName = $category->name;
        }
        if ($collection) {
            abort_unless($collection->is_active, 404);
            $this->collectionId = $collection->id;
            $this->collectionName = $collection->name;
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['color', 'size', 'gender', 'brand', 'minPrice', 'maxPrice', 'sort', 'inStock', 'discounted', 'q'], true)) {
            $this->resetPage();
        }
    }

    public function toggleColor(string $value): void
    {
        $this->color = in_array($value, $this->color, true) ? array_values(array_diff($this->color, [$value])) : [...$this->color, $value];
        $this->resetPage();
    }

    public function toggleSize(string $value): void
    {
        $this->size = in_array($value, $this->size, true) ? array_values(array_diff($this->size, [$value])) : [...$this->size, $value];
        $this->resetPage();
    }

    public function selectCategory(?int $id): void
    {
        $this->categoryId = $id;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->color = [];
        $this->size = [];
        $this->gender = '';
        $this->brand = '';
        $this->minPrice = '';
        $this->maxPrice = '';
        $this->inStock = false;
        $this->discounted = false;
        $this->resetPage();
    }

    public function removeFilter(string $key): void
    {
        match ($key) {
            'color' => $this->color = [],
            'size' => $this->size = [],
            'gender' => $this->gender = '',
            'brand' => $this->brand = '',
            'price' => [$this->minPrice, $this->maxPrice] = ['', ''],
            'inStock' => $this->inStock = false,
            'discounted' => $this->discounted = false,
            default => null,
        };
        $this->resetPage();
    }

    public function render()
    {
        $query = Product::active()->with(['images', 'category', 'variants']);

        if ($this->categoryId) {
            $category = Category::find($this->categoryId);
            $ids = $category ? $category->descendantIds() : [$this->categoryId];
            $query->whereIn('category_id', $ids);
        }
        if ($this->collectionId) {
            $query->whereHas('collections', fn ($c) => $c->where('collections.id', $this->collectionId));
        }
        if (trim($this->q) !== '') {
            $query->search($this->q);
        }
        if ($this->color) {
            $query->whereHas('variants', fn ($v) => $v->where('is_active', true)->whereIn('color', $this->color));
        }
        if ($this->size) {
            $query->whereHas('variants', fn ($v) => $v->where('is_active', true)->whereIn('size', $this->size));
        }
        if ($this->gender !== '') {
            $query->where('gender', $this->gender);
        }
        if ($this->brand !== '') {
            $query->whereHas('brand', fn ($b) => $b->where('slug', $this->brand));
        }
        $minPrice = Persian::toLatinDigits(trim((string) $this->minPrice));
        $maxPrice = Persian::toLatinDigits(trim((string) $this->maxPrice));
        if ($minPrice !== '' && is_numeric($minPrice)) {
            $query->where('price', '>=', (int) $minPrice);
        }
        if ($maxPrice !== '' && is_numeric($maxPrice)) {
            $query->where('price', '<=', (int) $maxPrice);
        }
        if ($this->inStock) {
            $query->whereHas('variants', fn ($v) => $v->where('is_active', true)->whereColumn('stock_quantity', '>', 'reserved_quantity'));
        }
        if ($this->discounted) {
            $query->whereNotNull('previous_price')->whereColumn('previous_price', '>', 'price');
        }

        $query = match ($this->sort) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'popular' => $query->orderByDesc('sold_count'),
            'rating' => $query->orderByDesc('rating_avg'),
            'discount' => $query->orderByRaw('(previous_price - price) DESC'),
            default => $query->latest('id'),
        };

        $products = $query->paginate(12)->withQueryString();

        $colors = ProductVariant::where('is_active', true)->whereNotNull('color')->select('color', 'color_hex')->distinct()->orderBy('color')->get();
        $sizes = ProductVariant::where('is_active', true)->whereNotNull('size')->distinct()->orderBy('size')->pluck('size');
        $brands = Brand::where('is_active', true)->orderBy('name')->get();
        $categories = Category::active()->topLevel()->with('children')->get();
        $genders = ['women' => 'زنانه', 'men' => 'مردانه', 'unisex' => 'یونیسکس'];

        $activeFilters = $this->activeFilters();

        $title = $this->collectionName ? $this->collectionName
            : ($this->categoryName ? $this->categoryName
            : ($this->q !== '' ? 'جستجو برای «'.$this->q.'»' : 'همه محصولات'));

        return view('livewire.store.catalog', compact('products', 'colors', 'sizes', 'brands', 'categories', 'genders', 'activeFilters', 'title'))
            ->title($title.' | '.setting('store_name', 'الی گالری'));
    }

    private function activeFilters(): array
    {
        $filters = [];
        foreach ($this->color as $c) {
            $filters[] = ['key' => 'color', 'value' => $c, 'label' => 'رنگ: '.$c];
        }
        foreach ($this->size as $s) {
            $filters[] = ['key' => 'size', 'value' => $s, 'label' => 'سایز: '.$s];
        }
        if ($this->gender !== '') {
            $filters[] = ['key' => 'gender', 'value' => $this->gender, 'label' => 'جنسیت: '.(['women' => 'زنانه', 'men' => 'مردانه', 'unisex' => 'یونیسکس'][$this->gender] ?? $this->gender)];
        }
        if ($this->brand !== '') {
            $filters[] = ['key' => 'brand', 'value' => $this->brand, 'label' => 'برند: '.$this->brand];
        }
        if ($this->minPrice !== '' || $this->maxPrice !== '') {
            $filters[] = ['key' => 'price', 'value' => '', 'label' => 'محدوده قیمت'];
        }
        if ($this->inStock) {
            $filters[] = ['key' => 'inStock', 'value' => '', 'label' => 'فقط موجود'];
        }
        if ($this->discounted) {
            $filters[] = ['key' => 'discounted', 'value' => '', 'label' => 'فقط تخفیف‌دار'];
        }

        return $filters;
    }
}
