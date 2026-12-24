<div>
    @foreach ($sections as $section)
        @php $s = $section->settings ?? []; $items = $data[$section->key] ?? null; @endphp

        @if ($section->type === 'hero')
            <section class="hero reveal in" aria-label="بنر اصلی">
                <img src="{{ media_url($s['image'] ?? 'images/demo/hero.jpg') }}" alt="{{ $s['title'] ?? 'الی گالری' }}" width="1392" height="752" fetchpriority="high">
                <div class="hero-overlay"></div>
                <div class="container-eli">
                    <div class="hero-content">
                        @if (! empty($s['eyebrow']))<span class="eyebrow" style="color: var(--accent-2)">{{ $s['eyebrow'] }}</span>@endif
                        <h1>{{ $s['title'] ?? $section->title }}</h1>
                        @if (! empty($s['subtitle']))<p class="mb-7">{{ $s['subtitle'] }}</p>@endif
                        <div class="flex flex-wrap gap-3">
                            @if (! empty($s['link']))
                                <a href="{{ url($s['link']) }}" class="btn btn-primary btn-lg">{{ $s['button'] ?? 'مشاهده کالکشن' }}</a>
                            @endif
                            <a href="{{ route('products.index') }}" class="btn btn-lg" style="border: 1px solid rgb(255 255 255 / .6); color: #fff">همه محصولات</a>
                        </div>
                    </div>
                </div>
            </section>

        @elseif ($section->type === 'categories')
            <section class="section container-eli">
                <div class="text-center max-w-xl mx-auto mb-10 reveal">
                    <span class="eyebrow">دسته‌بندی‌ها</span>
                    <h2 class="section-title mt-3">{{ $section->title }}</h2>
                    @if ($section->subtitle)<p class="muted mt-2">{{ $section->subtitle }}</p>@endif
                </div>
                <div class="grid gap-5 md:grid-cols-3">
                    @foreach ($menuCategories->take($s['limit'] ?? 3) as $cat)
                        <a href="{{ route('category.show', $cat->slug) }}" class="editorial-link group reveal {{ $loop->index === 1 ? 'reveal-delay-1' : ($loop->index === 2 ? 'reveal-delay-2' : '') }}">
                            <div class="editorial-frame" style="aspect-ratio: 4/5">
                                <img src="{{ media_url($cat->image ?: 'images/placeholder.svg') }}" alt="{{ $cat->name }}" loading="lazy" width="880" height="1184">
                                <span class="absolute inset-0" style="background: linear-gradient(to top, rgb(20 14 10 / .72), transparent 55%)"></span>
                                <span class="absolute bottom-5 inset-inline-5 text-white">
                                    <span class="block text-xl font-bold">{{ $cat->name }}</span>
                                    <span class="block text-sm opacity-85 mt-1">{{ $cat->description }}</span>
                                    <span class="inline-flex items-center gap-1 text-sm mt-3 text-white/90">مشاهده محصولات <x-icon name="arrow-left" class="w-4 h-4" /></span>
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>

        @elseif ($section->type === 'products' && $items)
            <section class="section" style="background: {{ $loop->index % 2 === 0 ? 'var(--surface)' : 'transparent' }}; border-block: 1px solid var(--line)">
                <div class="container-eli">
                    <div class="flex flex-wrap items-end justify-between gap-4 mb-9 reveal">
                        <div>
                            <span class="eyebrow">الی گالری</span>
                            <h2 class="section-title mt-2">{{ $section->title }}</h2>
                            @if ($section->subtitle)<p class="muted mt-1 text-sm">{{ $section->subtitle }}</p>@endif
                        </div>
                        <a href="{{ route('products.index') }}" class="btn btn-outline btn-sm">مشاهده همه <x-icon name="arrow-left" class="w-4 h-4" /></a>
                    </div>
                    @if ($items->isEmpty())
                        <p class="muted text-sm">هنوز محصولی در این بخش ثبت نشده است.</p>
                    @else
                        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-4 md:gap-6">
                            @foreach ($items as $product)
                                <div class="reveal {{ $loop->index % 4 === 1 ? 'reveal-delay-1' : ($loop->index % 4 === 2 ? 'reveal-delay-2' : ($loop->index % 4 === 3 ? 'reveal-delay-3' : '')) }}">
                                    <x-product-card :product="$product" />
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>

        @elseif ($section->type === 'editorial')
            <section class="section container-eli">
                <div class="grid lg:grid-cols-2 gap-10 items-center">
                    <a href="{{ url($s['link'] ?? '/products') }}" class="editorial-frame reveal" style="aspect-ratio: 4/5; max-height: 620px">
                        <img src="{{ media_url($s['image'] ?? 'images/demo/coat.jpg') }}" alt="{{ $section->title }}" loading="lazy" width="880" height="1184">
                    </a>
                    <div class="reveal reveal-delay-1">
                        <span class="eyebrow">داستان کالکشن</span>
                        <h2 class="section-title mt-3">{{ $section->title }}</h2>
                        <p class="muted mt-3">{{ $section->subtitle }}</p>
                        <p class="leading-9 mt-5" style="color: var(--ink-soft)">{{ $s['text'] ?? '' }}</p>
                        @if (! empty($s['link']))
                            <a href="{{ url($s['link']) }}" class="btn btn-dark mt-7">{{ $s['button'] ?? 'دیدن کالکشن' }}</a>
                        @endif
                    </div>
                </div>
            </section>

        @elseif ($section->type === 'story')
            <section class="section" style="background: var(--surface); border-block: 1px solid var(--line)">
                <div class="container-eli grid lg:grid-cols-[1.1fr_1fr] gap-10 items-center">
                    <div class="reveal">
                        <span class="eyebrow">درباره ما</span>
                        <h2 class="section-title mt-3">{{ $section->title }}</h2>
                        <div class="leading-9 mt-4" style="color: var(--ink-soft)">
                            {!! \Illuminate\Support\Str::limit(strip_tags($about?->body ?? ''), 420) !!}
                        </div>
                        <a href="{{ route('page.show', 'about') }}" class="btn btn-outline mt-6">داستان الی گالری</a>
                    </div>
                    <div class="editorial-frame reveal reveal-delay-1" style="aspect-ratio: 4/3">
                        <img src="{{ media_url($s['image'] ?? 'images/demo/dress.jpg') }}" alt="درباره الی گالری" loading="lazy" width="880" height="1184">
                    </div>
                </div>
            </section>

        @elseif ($section->type === 'reviews')
            <section class="section container-eli">
                <div class="text-center max-w-xl mx-auto mb-10 reveal">
                    <span class="eyebrow">تجربه خرید</span>
                    <h2 class="section-title mt-3">{{ $section->title }}</h2>
                    @if ($section->subtitle)<p class="muted mt-2">{{ $section->subtitle }}</p>@endif
                </div>
                @if ($reviews->isEmpty())
                    <p class="muted text-sm text-center">هنوز نظری ثبت نشده است.</p>
                @else
                    <div class="grid gap-5 md:grid-cols-3">
                        @foreach ($reviews as $review)
                            <article class="panel reveal {{ $loop->index % 3 === 1 ? 'reveal-delay-1' : ($loop->index % 3 === 2 ? 'reveal-delay-2' : '') }}">
                                <div class="flex items-center gap-1 mb-3">
                                    @for ($i = 1; $i <= 5; $i++)
                                        <x-icon name="star" class="w-4 h-4" style="color: var(--accent-2); {{ $i <= $review->rating ? 'fill: currentColor' : '' }}" />
                                    @endfor
                                </div>
                                <p class="text-sm leading-8" style="color: var(--ink-soft)">«{{ \Illuminate\Support\Str::limit($review->body, 150) }}»</p>
                                <div class="flex items-center justify-between mt-4 text-xs muted">
                                    <span>{{ $review->user?->displayName() }}</span>
                                    @if ($review->product)<a href="{{ route('product.show', $review->product->slug) }}" class="hover:text-accent">{{ \Illuminate\Support\Str::limit($review->product->name, 26) }}</a>@endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>

        @elseif ($section->type === 'posts' && $posts->isNotEmpty())
            <section class="section" style="background: var(--surface); border-block: 1px solid var(--line)">
                <div class="container-eli">
                    <div class="flex flex-wrap items-end justify-between gap-4 mb-9 reveal">
                        <div>
                            <span class="eyebrow">مجله استایل</span>
                            <h2 class="section-title mt-2">{{ $section->title }}</h2>
                            @if ($section->subtitle)<p class="muted mt-1 text-sm">{{ $section->subtitle }}</p>@endif
                        </div>
                        <a href="{{ route('blog.index') }}" class="btn btn-outline btn-sm">همه مقالات <x-icon name="arrow-left" class="w-4 h-4" /></a>
                    </div>
                    <div class="grid gap-6 md:grid-cols-3">
                        @foreach ($posts as $post)
                            <article class="reveal {{ $loop->index === 1 ? 'reveal-delay-1' : ($loop->index === 2 ? 'reveal-delay-2' : '') }}">
                                <a href="{{ route('blog.show', $post->slug) }}" class="editorial-link">
                                    <div class="editorial-frame" style="aspect-ratio: 16/10">
                                        <img src="{{ media_url($post->featured_image ?: 'images/demo/coat.jpg') }}" alt="{{ $post->title }}" loading="lazy" width="880" height="1184">
                                    </div>
                                    <div class="editorial-caption mt-4">
                                        <span class="text-xs muted">{{ jalali($post->published_at) }}</span>
                                        <h3 class="font-semibold text-lg mt-1 leading-8">{{ $post->title }}</h3>
                                        <p class="muted text-sm mt-1 leading-8">{{ \Illuminate\Support\Str::limit($post->excerpt, 110) }}</p>
                                    </div>
                                </a>
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif
    @endforeach

    {{-- Services strip --}}
    <section class="container-eli pb-16">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([['truck', 'ارسال سریع', 'پست پیشتاز، تیپاکس و پیک تهران'], ['shield', 'تضمین کیفیت', 'بررسی دقیق هر محصول پیش از ارسال'], ['refresh', 'مرجوعی آسان', 'تا ۷ روز پس از تحویل'], ['gift', 'باشگاه مشتریان', 'امتیاز از هر خرید و پاداش معرفی دوستان']] as [$icon, $title, $text])
                <div class="panel flex items-start gap-3 reveal">
                    <span class="w-11 h-11 rounded-full grid place-items-center shrink-0" style="background: var(--accent-soft)"><x-icon :name="$icon" class="w-5 h-5 text-accent" /></span>
                    <div>
                        <h3 class="font-semibold text-sm">{{ $title }}</h3>
                        <p class="text-xs muted mt-1 leading-7">{{ $text }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
</div>
