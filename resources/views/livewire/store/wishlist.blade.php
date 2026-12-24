<div class="container-eli py-10">
    <h1 class="section-title mb-8">علاقه‌مندی‌های من</h1>
    @if ($products->isEmpty())
        <div class="panel text-center py-16">
            <span class="w-16 h-16 rounded-full grid place-items-center mx-auto mb-4" style="background: var(--surface-2)"><x-icon name="heart" class="w-7 h-7 text-accent" /></span>
            <p class="muted">هنوز محصولی به علاقه‌مندی‌ها اضافه نکرده‌اید.</p>
            <a href="{{ route('products.index') }}" class="btn btn-primary mt-5">مشاهده محصولات</a>
        </div>
    @else
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-4 md:gap-6">
            @foreach ($products as $product)
                <div wire:key="wish-{{ $product->id }}" class="relative">
                    <x-product-card :product="$product" />
                    <button type="button" class="btn btn-sm btn-soft absolute top-3 end-3" style="background: var(--surface)" wire:click="remove({{ $product->id }})" aria-label="حذف {{ $product->name }} از علاقه‌مندی‌ها">
                        <x-icon name="trash" class="w-4 h-4" />
                    </button>
                </div>
            @endforeach
        </div>
    @endif
</div>
