@php
    $images = $product->images;
    $discount = $product->discountPercent();
    $available = $selectedVariant ? $selectedVariant->availableQuantity() : $product->totalAvailable();
@endphp
<div>
    <div class="container-eli pt-6">
        <nav class="text-xs muted flex items-center gap-2 flex-wrap" aria-label="مسیر صفحه">
            <a href="{{ route('home') }}" class="hover:text-accent">خانه</a>
            <span>/</span>
            <a href="{{ route('products.index') }}" class="hover:text-accent">فروشگاه</a>
            @if ($product->category)
                <span>/</span>
                <a href="{{ route('category.show', $product->category->slug) }}" class="hover:text-accent">{{ $product->category->name }}</a>
            @endif
            <span>/</span>
            <span style="color: var(--ink)">{{ $product->name }}</span>
        </nav>
    </div>

    <div class="container-eli py-8 grid gap-10 lg:grid-cols-2">
        {{-- Gallery --}}
        <div>
            <div class="editorial-frame relative" style="aspect-ratio: 4/5; background: var(--surface-2)">
                @php $mainImage = $images[$galleryIndex] ?? null; @endphp
                @if ($mainImage)
                    <img src="{{ media_url($mainImage->path) }}" alt="{{ $mainImage->alt ?: $product->name }}" width="880" height="1184" class="w-full h-full object-cover" style="position:absolute;inset:0">
                @else
                    <img src="{{ asset('images/placeholder.svg') }}" alt="{{ $product->name }}" class="w-full h-full object-cover" style="position:absolute;inset:0">
                @endif
                @if ($discount)
                    <span class="off-badge absolute top-4 start-4">{{ \App\Support\Persian::digits($discount) }}٪ تخفیف</span>
                @endif
            </div>
            @if ($images->count() > 1)
                <div class="flex gap-3 mt-4 overflow-x-auto no-scrollbar">
                    @foreach ($images as $i => $image)
                        <button type="button" wire:click="$set('galleryIndex', {{ $i }})" class="w-20 h-24 rounded-xl overflow-hidden border-2 transition-all {{ $galleryIndex === $i ? '' : 'opacity-60' }}" style="border-color: {{ $galleryIndex === $i ? 'var(--accent)' : 'transparent' }}; background: var(--surface-2)" aria-label="تصویر {{ $i + 1 }}">
                            <img src="{{ media_url($image->path) }}" alt="{{ $image->alt ?: $product->name }}" class="w-full h-full object-cover" loading="lazy">
                        </button>
                    @endforeach
                </div>
            @endif
            @if ($product->video_url)
                <a href="{{ $product->video_url }}" target="_blank" rel="noopener" class="btn btn-soft btn-sm mt-4">مشاهده ویدیوی محصول</a>
            @endif
        </div>

        {{-- Info --}}
        <div>
            @if ($product->brand)
                <a href="{{ route('products.index') }}?brand={{ $product->brand->slug }}" class="eyebrow">{{ $product->brand->name }}</a>
            @endif
            <h1 class="text-2xl md:text-3xl font-bold mt-2 mb-3">{{ $product->name }}</h1>
            @if ($product->rating_count > 0)
                <div class="flex items-center gap-2 mb-4 text-sm">
                    <span class="flex items-center gap-0.5">
                        @for ($i = 1; $i <= 5; $i++)
                            <x-icon name="star" class="w-4 h-4" style="color: var(--accent-2); {{ $i <= round($product->rating_avg) ? 'fill: currentColor' : '' }}" />
                        @endfor
                    </span>
                    <span class="ltr-num">{{ number_format($product->rating_avg, 1) }}</span>
                    <span class="muted">({{ \App\Support\Persian::digits($product->rating_count) }} نظر)</span>
                </div>
            @endif

            <div class="flex items-center gap-3 flex-wrap mb-5">
                <span class="text-2xl font-bold">{{ toman($unitPrice) }}</span>
                @if ($product->previous_price && $product->previous_price > $product->price)
                    <span class="price-old text-base">{{ toman($product->previous_price) }}</span>
                @endif
                @if ($selectedVariant && $selectedVariant->price_adjustment != 0)
                    <span class="text-xs muted">شامل {{ toman($selectedVariant->price_adjustment) }} اختلاف قیمت سایز</span>
                @endif
            </div>

            @if ($product->short_description)
                <p class="muted leading-8 mb-6">{{ $product->short_description }}</p>
            @endif

            <div class="mb-5">
                @if ($available > 5)
                    <span class="badge badge-success">موجود در انبار</span>
                @elseif ($available > 0)
                    <span class="badge badge-warning">تنها {{ \App\Support\Persian::digits($available) }} عدد باقی مانده</span>
                @else
                    <span class="badge badge-danger">ناموجود</span>
                @endif
            </div>

            @if ($colors->isNotEmpty())
                <div class="mb-5">
                    <span class="label">رنگ: <span class="font-semibold" style="color: var(--ink)">{{ $selectedColor ?: 'انتخاب کنید' }}</span></span>
                    <div class="flex flex-wrap gap-2 mt-1">
                        @foreach ($colors as $c)
                            <button type="button" wire:click="selectColor(@js($c['color']))" class="chip {{ $selectedColor === $c['color'] ? 'chip-active' : '' }}" aria-pressed="{{ $selectedColor === $c['color'] ? 'true' : 'false' }}">
                                <span class="w-3.5 h-3.5 rounded-full inline-block border" style="background: {{ $c['hex'] ?: '#ccc' }}; border-color: var(--line)"></span>
                                {{ $c['color'] }}
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($sizes->isNotEmpty())
                <div class="mb-6">
                    <div class="flex items-center justify-between">
                        <span class="label">سایز: <span class="font-semibold" style="color: var(--ink)">{{ $selectedSize ?: 'انتخاب کنید' }}</span></span>
                        @if ($product->size_guide)
                            <button type="button" class="text-xs text-accent" wire:click="$toggle('showSizeGuide')">راهنمای سایز</button>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-2 mt-1">
                        @foreach ($sizes as $s)
                            @php
                                $variantForSize = $product->variants->where('is_active', true)->where('size', $s)->first(fn ($v) => $selectedColor === null || $v->color === $selectedColor) ?? $product->variants->where('is_active', true)->where('size', $s)->first();
                            @endphp
                            <button type="button" wire:click="selectSize(@js($s))" class="chip {{ $selectedSize === $s ? 'chip-active' : '' }} {{ $variantForSize && $variantForSize->availableQuantity() <= 0 ? 'opacity-45 line-through' : '' }}" aria-pressed="{{ $selectedSize === $s ? 'true' : 'false' }}">
                                {{ $s }}
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($showSizeGuide && $product->size_guide)
                <div class="panel mb-5 text-sm leading-8" style="background: var(--surface-2)">
                    {!! nl2br(e($product->size_guide)) !!}
                </div>
            @endif

            @error('cart') <p class="error-text mb-3">{{ $message }}</p> @enderror

            <div class="flex flex-wrap gap-3 mb-6">
                <div class="flex items-center rounded-full border" style="border-color: var(--line)">
                    <button type="button" class="w-11 h-11 grid place-items-center" wire:click="$set('quantity', {{ max(1, $quantity - 1) }})" aria-label="کاهش تعداد"><x-icon name="minus" class="w-4 h-4" /></button>
                    <span class="w-10 text-center font-semibold ltr-num" aria-live="polite">{{ \App\Support\Persian::digits($quantity) }}</span>
                    <button type="button" class="w-11 h-11 grid place-items-center" wire:click="$set('quantity', {{ min(10, $quantity + 1) }})" aria-label="افزایش تعداد"><x-icon name="plus" class="w-4 h-4" /></button>
                </div>
                <button type="button" class="btn btn-primary btn-lg flex-1 min-w-[200px]" wire:click="addToCart" wire:loading.attr="disabled" @disabled($available <= 0)>
                    <x-icon name="bag" />
                    <span wire:loading.remove wire:target="addToCart">افزودن به سبد خرید</span>
                    <span wire:loading wire:target="addToCart">در حال افزودن...</span>
                </button>
                <button type="button" class="btn btn-outline btn-lg" wire:click="toggleWishlist" aria-label="{{ $inWishlist ? 'حذف از علاقه‌مندی‌ها' : 'افزودن به علاقه‌مندی‌ها' }}">
                    <x-icon name="heart" style="{{ $inWishlist ? 'fill: currentColor' : '' }}" />
                </button>
            </div>

            <div class="space-y-3 text-sm muted mb-6">
                <p class="flex items-center gap-2"><x-icon name="truck" class="w-4 h-4 text-accent" /> ارسال به سراسر ایران؛ ارسال رایگان برای سفارش‌های بالای {{ toman(3000000) }}</p>
                <p class="flex items-center gap-2"><x-icon name="shield" class="w-4 h-4 text-accent" /> تضمین اصالت و کیفیت؛ امکان مرجوعی تا ۷ روز</p>
            </div>

            @if ($product->sku ?? false) @endif
            <div class="space-y-1">
                <div class="rounded-2xl overflow-hidden" style="border: 1px solid var(--line)">
                    <details class="group" open>
                        <summary class="cursor-pointer list-none p-4 font-medium flex items-center justify-between">توضیحات محصول <x-icon name="chevron-down" class="w-4 h-4 transition-transform group-open:rotate-180" /></summary>
                        <div class="px-4 pb-4 text-sm leading-8 muted">{!! \App\Support\HtmlSanitizer::clean($product->description) !!}</div>
                    </details>
                    @if ($product->material || $product->fabric_details)
                        <details class="group border-t" style="border-color: var(--line)">
                            <summary class="cursor-pointer list-none p-4 font-medium flex items-center justify-between">جنس و پارچه <x-icon name="chevron-down" class="w-4 h-4 transition-transform group-open:rotate-180" /></summary>
                            <div class="px-4 pb-4 text-sm leading-8 muted">
                                @if ($product->material)<p>جنس: {{ $product->material }}</p>@endif
                                @if ($product->fabric_details)<p>{{ $product->fabric_details }}</p>@endif
                                @foreach ($product->attributeValues as $av)
                                    <p>{{ $av->attribute?->name }}: {{ $av->value }}</p>
                                @endforeach
                            </div>
                        </details>
                    @endif
                    @if ($product->care_instructions)
                        <details class="group border-t" style="border-color: var(--line)">
                            <summary class="cursor-pointer list-none p-4 font-medium flex items-center justify-between">نحوه نگهداری و شستشو <x-icon name="chevron-down" class="w-4 h-4 transition-transform group-open:rotate-180" /></summary>
                            <div class="px-4 pb-4 text-sm leading-8 muted">{{ $product->care_instructions }}</div>
                        </details>
                    @endif
                    <details class="group border-t" style="border-color: var(--line)">
                        <summary class="cursor-pointer list-none p-4 font-medium flex items-center justify-between">مشخصات و کد کالا <x-icon name="chevron-down" class="w-4 h-4 transition-transform group-open:rotate-180" /></summary>
                        <div class="px-4 pb-4 text-sm leading-8 muted space-y-1">
                            @if ($selectedVariant)<p>کد کالا (SKU): <bdi class="ltr-num">{{ $selectedVariant->sku }}</bdi></p>@endif
                            @if ($product->category)<p>دسته‌بندی: {{ $product->category->name }}</p>@endif
                            @if ($product->material)<p>جنس: {{ $product->material }}</p>@endif
                            <p>جنسیت: {{ ['women' => 'زنانه', 'men' => 'مردانه', 'unisex' => 'یونیسکس', 'kids' => 'بچگانه'][$product->gender] ?? $product->gender }}</p>
                        </div>
                    </details>
                </div>
            </div>
        </div>
    </div>

    {{-- Reviews --}}
    <section class="container-eli py-12" style="border-top: 1px solid var(--line)">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-8">
            <div>
                <h2 class="section-title">نظرات مشتریان</h2>
                <p class="muted text-sm mt-1">{{ \App\Support\Persian::digits($reviews->count()) }} نظر تاییدشده</p>
            </div>
            @auth
                <button type="button" class="btn btn-outline" wire:click="$toggle('showReviewForm')">{{ $showReviewForm ? 'بستن فرم' : 'ثبت نظر' }}</button>
            @else
                <a href="{{ route('login') }}" class="btn btn-outline">برای ثبت نظر وارد شوید</a>
            @endauth
        </div>

        @if ($showReviewForm && auth()->check())
            <form wire:submit="submitReview" class="panel mb-8 max-w-2xl space-y-4" style="background: var(--surface-2)">
                <div>
                    <span class="label">امتیاز شما</span>
                    <div class="flex gap-1" role="radiogroup" aria-label="امتیاز">
                        @for ($i = 1; $i <= 5; $i++)
                            <button type="button" wire:click="$set('rating', {{ $i }})" aria-label="{{ $i }} ستاره" aria-checked="{{ $rating === $i ? 'true' : 'false' }}" role="radio">
                                <x-icon name="star" class="w-7 h-7" style="color: var(--accent-2); {{ $i <= $rating ? 'fill: currentColor' : '' }}" />
                            </button>
                        @endfor
                    </div>
                    @error('rating') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="review-title" class="label">عنوان نظر (اختیاری)</label>
                    <input id="review-title" type="text" class="input" wire:model="reviewTitle" maxlength="150">
                    @error('reviewTitle') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="review-body" class="label">متن نظر</label>
                    <textarea id="review-body" class="textarea" wire:model="reviewBody" maxlength="1500" placeholder="تجربه خود از کیفیت، سایزبندی و دوخت محصول را بنویسید..."></textarea>
                    @error('reviewBody') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">ثبت نظر برای بررسی</button>
            </form>
        @endif

        @if ($reviews->isEmpty())
            <p class="muted text-sm">هنوز نظری برای این محصول ثبت نشده است. اولین نفری باشید که تجربه خود را می‌نویسد.</p>
        @else
            <div class="grid gap-4 md:grid-cols-2">
                @foreach ($reviews as $review)
                    <article class="panel" wire:key="review-{{ $review->id }}">
                        <div class="flex items-center justify-between gap-2 mb-2">
                            <div class="flex items-center gap-2">
                                <span class="font-medium text-sm">{{ $review->user?->displayName() }}</span>
                                @if ($review->is_verified_purchase)
                                    <span class="badge badge-success">خرید تاییدشده</span>
                                @endif
                            </div>
                            <span class="flex items-center gap-0.5">
                                @for ($i = 1; $i <= 5; $i++)
                                    <x-icon name="star" class="w-3.5 h-3.5" style="color: var(--accent-2); {{ $i <= $review->rating ? 'fill: currentColor' : '' }}" />
                                @endfor
                            </span>
                        </div>
                        @if ($review->title)<h3 class="font-semibold text-sm mb-1">{{ $review->title }}</h3>@endif
                        <p class="text-sm leading-8 muted">{{ $review->body }}</p>
                        <div class="flex items-center justify-between mt-3 text-xs muted">
                            <span>{{ jalali($review->created_at) }}</span>
                            @unless ($review->is_reported)
                                <button type="button" wire:click="reportReview({{ $review->id }})" class="hover:text-danger">گزارش تخلف</button>
                            @endunless
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    @if ($related->isNotEmpty())
        <section class="container-eli py-12" style="border-top: 1px solid var(--line)">
            <div class="mb-8"><span class="eyebrow">پیشنهاد الی گالری</span><h2 class="section-title mt-2">محصولات مرتبط</h2></div>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 md:gap-6">
                @foreach ($related as $item)
                    <x-product-card :product="$item" wire:key="rel-{{ $item->id }}" />
                @endforeach
            </div>
        </section>
    @endif

    @if ($recentlyViewed->isNotEmpty())
        <section class="container-eli py-12" style="border-top: 1px solid var(--line)">
            <div class="mb-8"><span class="eyebrow">بازدیدهای اخیر شما</span><h2 class="section-title mt-2">اخیرا دیده‌اید</h2></div>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 md:gap-6">
                @foreach ($recentlyViewed as $item)
                    <x-product-card :product="$item" wire:key="recent-{{ $item->id }}" />
                @endforeach
            </div>
        </section>
    @endif
</div>
