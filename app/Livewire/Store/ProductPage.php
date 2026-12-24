<?php

namespace App\Livewire\Store;

use App\Models\OrderItem;
use App\Models\Product;
use App\Models\RecentlyViewed;
use App\Models\Review;
use App\Services\CartService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.store')]
class ProductPage extends Component
{
    public Product $product;

    public ?int $variantId = null;

    public ?string $selectedColor = null;

    public ?string $selectedSize = null;

    public int $quantity = 1;

    public int $galleryIndex = 0;

    public bool $showSizeGuide = false;

    public int $rating = 5;

    public string $reviewTitle = '';

    public string $reviewBody = '';

    public bool $showReviewForm = false;

    public function mount(Product $product): void
    {
        abort_unless($product->is_active, 404);
        $this->product = $product->load(['images', 'variants', 'category', 'brand', 'attributeValues.attribute']);

        $variants = $this->product->variants->where('is_active', true)->values();
        $firstInStock = $variants->first(fn ($v) => $v->availableQuantity() > 0) ?? $variants->first();
        if ($firstInStock) {
            $this->variantId = $firstInStock->id;
            $this->selectedColor = $firstInStock->color;
            $this->selectedSize = $firstInStock->size;
        }

        // Recently viewed (session based)
        try {
            RecentlyViewed::updateOrCreate(
                ['session_key' => session()->getId(), 'product_id' => $product->id],
                ['user_id' => auth()->id(), 'viewed_at' => now()]
            );
            Product::whereKey($product->id)->increment('views_count');
        } catch (\Throwable) {
        }
    }

    public function updatedSelectedColor(?string $color): void
    {
        $match = $this->product->variants->where('is_active', true)->where('color', $color)
            ->first(fn ($v) => $this->selectedSize === null || $v->size === $this->selectedSize);
        if (! $match) {
            $match = $this->product->variants->where('is_active', true)->where('color', $color)->first(fn ($v) => $v->availableQuantity() > 0)
                ?? $this->product->variants->where('is_active', true)->where('color', $color)->first();
            $this->selectedSize = $match?->size;
        }
        $this->variantId = $match?->id;
    }

    public function updatedSelectedSize(?string $size): void
    {
        $match = $this->product->variants->where('is_active', true)->where('size', $size)
            ->first(fn ($v) => $this->selectedColor === null || $v->color === $this->selectedColor);
        if (! $match) {
            $match = $this->product->variants->where('is_active', true)->where('size', $size)->first(fn ($v) => $v->availableQuantity() > 0)
                ?? $this->product->variants->where('is_active', true)->where('size', $size)->first();
            $this->selectedColor = $match?->color;
        }
        $this->variantId = $match?->id;
    }

    public function selectColor(string $color): void
    {
        $this->selectedColor = $color;
        $this->updatedSelectedColor($color);
    }

    public function selectSize(string $size): void
    {
        $this->selectedSize = $size;
        $this->updatedSelectedSize($size);
    }

    public function selectVariant(int $id): void
    {
        $variant = $this->product->variants->firstWhere('id', $id);
        if ($variant) {
            $this->variantId = $variant->id;
            $this->selectedColor = $variant->color;
            $this->selectedSize = $variant->size;
        }
    }

    public function getSelectedVariantProperty()
    {
        return $this->product->variants->firstWhere('id', $this->variantId);
    }

    public function getUnitPriceProperty(): int
    {
        return max(0, (int) $this->product->price + (int) ($this->selectedVariant?->price_adjustment ?? 0));
    }

    public function addToCart(CartService $cart): void
    {
        $this->resetErrorBag();
        try {
            $variantId = $this->product->variants->isNotEmpty() ? $this->selectedVariant?->id : null;
            $cart->add($this->product->id, $variantId, max(1, min(10, $this->quantity)));
            $this->dispatch('cart-updated');
            $this->dispatch('open-cart');
            $this->dispatch('toast', message: 'محصول به سبد خرید اضافه شد.', type: 'success');
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?? 'افزودن به سبد خرید ناموفق بود.';
            $this->addError('cart', $message);
            $this->dispatch('toast', message: $message, type: 'error');
        }
    }

    public function toggleWishlist(): void
    {
        if (! auth()->check()) {
            $this->redirectRoute('login', navigate: false);

            return;
        }
        $user = auth()->user();
        $exists = $user->wishlist()->where('products.id', $this->product->id)->exists();
        $exists ? $user->wishlist()->detach($this->product->id) : $user->wishlist()->attach($this->product->id);
        $this->dispatch('toast', message: $exists ? 'از علاقه‌مندی‌ها حذف شد.' : 'به علاقه‌مندی‌ها اضافه شد.', type: 'success');
    }

    public function submitReview(): void
    {
        if (! auth()->check()) {
            $this->redirectRoute('login', navigate: false);

            return;
        }
        $data = $this->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'reviewTitle' => ['nullable', 'string', 'max:150'],
            'reviewBody' => ['required', 'string', 'min:10', 'max:1500'],
        ], [
            'reviewBody.required' => 'متن نظر را بنویسید.',
            'reviewBody.min' => 'متن نظر باید حداقل ۱۰ کاراکتر باشد.',
        ]);

        $existing = Review::where('product_id', $this->product->id)->where('user_id', auth()->id())->first();
        if ($existing) {
            $this->addError('reviewBody', 'شما قبلا برای این محصول نظر ثبت کرده‌اید.');

            return;
        }
        $verified = OrderItem::where('product_id', $this->product->id)
            ->whereHas('order', fn ($q) => $q->where('user_id', auth()->id())->where('is_test_transaction', false)->whereIn('payment_status', ['paid'])->whereIn('status', ['delivered', 'shipped', 'payment_confirmed', 'processing', 'preparing', 'ready_for_shipment']))
            ->exists();

        Review::create([
            'product_id' => $this->product->id,
            'user_id' => auth()->id(),
            'rating' => (int) $data['rating'],
            'title' => $data['reviewTitle'] ?: null,
            'body' => $data['reviewBody'],
            'status' => 'pending',
            'is_verified_purchase' => $verified,
        ]);

        $this->reset(['reviewTitle', 'reviewBody', 'showReviewForm', 'rating']);
        $this->rating = 5;
        $this->dispatch('toast', message: 'نظر شما ثبت شد و پس از بررسی منتشر می‌شود.', type: 'success');
    }

    public function reportReview(int $reviewId): void
    {
        $review = Review::where('product_id', $this->product->id)->where('status', 'approved')->find($reviewId);
        if ($review && ! $review->is_reported) {
            $review->update(['is_reported' => true, 'report_reason' => 'گزارش توسط کاربر']);
            $this->dispatch('toast', message: 'گزارش شما ثبت شد. با تشکر.', type: 'success');
        }
    }

    public function render()
    {
        $related = Product::active()->where('id', '!=', $this->product->id)
            ->when($this->product->category_id, fn ($q) => $q->where('category_id', $this->product->category_id))
            ->with(['images', 'variants', 'category'])->inRandomOrder()->limit(4)->get();
        if ($related->count() < 4) {
            $extra = Product::active()->where('id', '!=', $this->product->id)->whereNotIn('id', $related->pluck('id'))
                ->with(['images', 'variants', 'category'])->latest('id')->limit(4 - $related->count())->get();
            $related = $related->concat($extra);
        }

        $recentlyViewed = RecentlyViewed::where('session_key', session()->getId())
            ->where('product_id', '!=', $this->product->id)
            ->with(['product.images', 'product.category'])->latest('viewed_at')->limit(4)->get()
            ->pluck('product')->filter(fn ($p) => $p && $p->is_active);

        $reviews = $this->product->approvedReviews()->with('user')->limit(20)->get();
        $inWishlist = auth()->check() && auth()->user()->wishlist()->where('products.id', $this->product->id)->exists();
        $selectedVariant = $this->selectedVariant;
        $unitPrice = $this->unitPrice;
        $colors = $this->product->variants->where('is_active', true)->whereNotNull('color')->unique('color')
            ->map(fn ($v) => ['color' => $v->color, 'hex' => $v->color_hex])->values();
        $sizes = $this->product->variants->where('is_active', true)->whereNotNull('size')->unique('size')->pluck('size')->values();

        $product = $this->product;
        $title = $product->meta_title ?: $product->name.' | '.setting('store_name', 'الی گالری');
        $description = $product->meta_description ?: $product->short_description;

        return view('livewire.store.product-page', compact('related', 'recentlyViewed', 'reviews', 'inWishlist', 'selectedVariant', 'unitPrice', 'colors', 'sizes'))
            ->title($title)
            ->layoutData([
                'metaDescription' => $description,
                'canonical' => route('product.show', $product->slug),
                'ogImage' => $product->imageUrl(),
                'ogType' => 'product',
                'jsonLd' => $this->productSchema(),
            ]);
    }

    private function productSchema(): array
    {
        $product = $this->product;
        // Prices are stored in Toman. ISO 4217 currency for Iran is IRR (Rial): 1 Toman = 10 Rial.
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'description' => strip_tags((string) ($product->short_description ?: $product->description)),
            'image' => [$product->imageUrl()],
            'sku' => $product->variants->first()?->sku ?? 'ELI-'.$product->id,
            'brand' => ['@type' => 'Brand', 'name' => $product->brand?->name ?? setting('store_name', 'الی گالری')],
            'offers' => [
                '@type' => 'Offer',
                'url' => route('product.show', $product->slug),
                'priceCurrency' => 'IRR',
                'price' => (int) $product->price * 10,
                'availability' => $product->isInStock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'itemCondition' => 'https://schema.org/NewCondition',
            ],
        ];
        if ($product->rating_count > 0) {
            $schema['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => $product->rating_avg, 'reviewCount' => $product->rating_count];
        }

        return $schema;
    }
}
