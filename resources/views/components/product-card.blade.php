@props(['product', 'priority' => false])
@php
    $discount = $product->discountPercent();
    $inStock = $product->relationLoaded('variants') ? $product->totalAvailable() > 0 : $product->isInStock();
@endphp
<article class="product-card group">
    <a href="{{ route('product.show', $product->slug) }}" class="product-media" aria-label="{{ $product->name }}">
        <img src="{{ $product->imageUrl() }}" alt="{{ $product->name }}" loading="{{ $priority ? 'eager' : 'lazy' }}" decoding="async" width="600" height="800">
        @if ($discount)
            <span class="badge badge-accent">{{ \App\Support\Persian::digits($discount) }}٪ تخفیف</span>
        @elseif ($product->badge)
            <span class="badge">{{ $product->badge }}</span>
        @elseif ($product->created_at && $product->created_at->gt(now()->subDays(14)))
            <span class="badge badge-soft">جدید</span>
        @endif
        @unless ($inStock)
            <span class="absolute inset-0 bg-black/45 text-white flex items-center justify-center text-sm font-medium" style="background: rgb(20 14 10 / .45)">ناموجود</span>
        @endunless
    </a>
    <div class="product-body">
        @if ($product->category)
            <span class="text-[11px] muted">{{ $product->category->name }}</span>
        @endif
        <a href="{{ route('product.show', $product->slug) }}" class="product-name">{{ $product->name }}</a>
        <div class="flex items-center gap-2 flex-wrap mt-1">
            <span class="price-current">{{ toman($product->price) }}</span>
            @if ($discount)
                <span class="price-old">{{ toman($product->previous_price) }}</span>
            @endif
        </div>
        @if ($product->rating_count > 0)
            <div class="flex items-center gap-1 text-xs muted">
                <x-icon name="star" class="w-3.5 h-3.5 text-accent-2" style="fill: currentColor" />
                <span class="ltr-num">{{ number_format($product->rating_avg, 1) }}</span>
                <span>({{ \App\Support\Persian::digits($product->rating_count) }} نظر)</span>
            </div>
        @endif
    </div>
</article>
