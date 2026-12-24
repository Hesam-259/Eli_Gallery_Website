@php
    $themeDefault = setting('theme_default', 'light');
    $pref = request()->cookie('eli_theme', $themeDefault);
    $resolvedTheme = in_array($pref, ['light', 'dark', 'signature'], true) ? $pref : ($themeDefault === 'dark' ? 'dark' : 'light');
    $storeName = setting('store_name', 'الی گالری');
    $pageTitle = $title ?? $storeName.' | '.setting('store_tagline', '');
    $desc = $metaDescription ?? setting('seo_description', '');
    $canonicalUrl = $canonical ?? url()->current();
    $ogImg = $ogImage ?? asset('images/demo/hero.jpg');
    $ogType = $ogType ?? 'website';
    $fallbackCollection = null;
    try {
        $fallbackCollection = \App\Models\Collection::where('is_active', true)->orderBy('sort_order')->first();
    } catch (\Throwable) {
    }
    $collectionLink = $fallbackCollection ? route('collection.show', $fallbackCollection->slug) : route('products.index');
    $collectionLabel = $fallbackCollection?->name ?: 'کالکشن‌ها';
    $cspNonce = request()->attributes->get('csp_nonce');
    $orgSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        'name' => $storeName,
        'alternateName' => 'Eli Gallery',
        'url' => url('/'),
        'logo' => asset('icons/icon-512.png'),
        'sameAs' => array_values(array_filter([setting('instagram'), setting('telegram'), setting('whatsapp'), setting('pinterest')])),
    ];
@endphp
<!DOCTYPE html>
<html lang="fa" dir="rtl" data-theme="{{ $resolvedTheme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags((string) $desc), 160) }}">
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="index, follow">
    @if (setting('google_verification'))
        <meta name="google-site-verification" content="{{ setting('google_verification') }}">
    @endif
    <meta property="og:site_name" content="{{ $storeName }}">
    <meta property="og:locale" content="fa_IR">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit(strip_tags((string) $desc), 160) }}">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    <meta property="og:type" content="{{ $ogType }}">
    <meta property="og:image" content="{{ $ogImg }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="theme-color" content="{{ $resolvedTheme === 'light' ? '#FAF6F0' : '#2B161B' }}">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('icons/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
    <link rel="preload" href="{{ asset('fonts/Vazirmatn-Regular.woff2') }}" as="font" type="font/woff2" crossorigin>
    <script nonce="{{ $cspNonce }}">
        (function () {
            try {
                var pref = localStorage.getItem('eli-theme') || @json($pref);
                var theme = pref === 'system' ? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : pref;
                if (['light', 'dark', 'signature'].indexOf(theme) === -1) theme = @json($themeDefault);
                document.documentElement.setAttribute('data-theme', theme);
            } catch (e) {}
        })();
    </script>
    <style nonce="{{ $cspNonce }}">
        :root { --accent: {{ setting('color_light_primary', '#7A2E3B') }}; --accent-2: {{ setting('color_light_accent', '#B98B5E') }}; --bg: {{ setting('color_light_bg', '#FAF6F0') }}; }
        [data-theme='dark'] { --accent: {{ setting('color_dark_primary', '#D9A5A5') }}; --bg: {{ setting('color_dark_bg', '#14110F') }}; }
        [data-theme='signature'] { --accent: {{ setting('color_signature_primary', '#E3B7A0') }}; --bg: {{ setting('color_signature_bg', '#2B161B') }}; }
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <script type="application/ld+json" nonce="{{ $cspNonce }}">{!! json_encode($orgSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    @if (! empty($jsonLd))
        <script type="application/ld+json" nonce="{{ $cspNonce }}">{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    @endif
</head>
<body class="min-h-screen flex flex-col">
<a href="#main" class="skip-link">رفتن به محتوای اصلی</a>

@if (session('cart_warnings'))
    <div class="container-eli pt-4">
        <div class="panel text-sm leading-8" style="background: color-mix(in srgb, var(--warning) 12%, transparent); border: 1px dashed var(--warning)">
            @foreach ((array) session('cart_warnings') as $warning)
                <div>{{ $warning }}</div>
            @endforeach
        </div>
    </div>
@endif

@if (setting('announcement_active', true) && setting('announcement_text'))
    <div class="announcement" role="status">{{ setting('announcement_text') }}</div>
@endif

<header class="site-header" x-data>
    <div class="container-eli">
        <div class="flex items-center justify-between gap-4" style="height: var(--header-h)">
            <div class="flex items-center gap-2">
                <button type="button" class="icon-btn lg:hidden" @click="$store.ui.openMenu()" aria-label="باز کردن منو">
                    <x-icon name="menu" />
                </button>
                <a href="{{ route('home') }}" class="flex items-center gap-2.5 no-underline" aria-label="{{ $storeName }}">
                    <span class="w-10 h-10 rounded-full grid place-items-center font-bold text-lg" style="background: var(--accent); color: var(--accent-ink); font-family: var(--font-serif)">E</span>
                    <span class="leading-tight hidden sm:block">
                        <span class="block font-bold text-[1.05rem] tracking-tight" style="color: var(--ink)">{{ setting('logo_text', 'الی گالری') }}</span>
                        <span class="block text-[9px] tracking-[.32em]" style="color: var(--muted); font-family: var(--font-serif)">{{ setting('logo_english', 'ELI GALLERY') }}</span>
                    </span>
                </a>
            </div>

            <nav class="hidden lg:flex items-center gap-1" aria-label="منوی اصلی">
                <a href="{{ route('home') }}" class="nav-link {{ request()->routeIs('home') ? 'active' : '' }}">خانه</a>
                <div class="has-mega relative">
                    <a href="{{ route('products.index') }}" class="nav-link {{ request()->routeIs('products.index') ? 'active' : '' }}">فروشگاه</a>
                    <div class="mega-menu" role="region" aria-label="دسته‌بندی محصولات">
                        <div class="container-eli py-8 grid grid-cols-4 gap-8">
                            @foreach ($menuCategories as $cat)
                                <div>
                                    <a href="{{ route('category.show', $cat->slug) }}" class="block font-semibold mb-3" style="color: var(--ink)">{{ $cat->name }}</a>
                                    <ul class="space-y-2 text-sm" style="color: var(--muted)">
                                        @foreach ($cat->children as $child)
                                            <li><a href="{{ route('category.show', $child->slug) }}" class="hover:text-accent">{{ $child->name }}</a></li>
                                        @endforeach
                                        <li><a href="{{ route('category.show', $cat->slug) }}" class="text-accent">همه محصولات {{ $cat->name }}</a></li>
                                    </ul>
                                </div>
                            @endforeach
                            <a href="{{ $collectionLink }}" class="col-span-1 relative rounded-2xl overflow-hidden group editorial-frame" style="min-height: 190px">
                                <img src="{{ asset('images/demo/coat.jpg') }}" alt="{{ $collectionLabel }}" class="absolute inset-0 w-full h-full object-cover" loading="lazy" width="880" height="1184">
                                <span class="absolute inset-0" style="background: linear-gradient(to top, rgb(20 14 10 / .75), transparent 70%)"></span>
                                <span class="absolute bottom-4 start-4 text-white font-semibold">کالکشن پاییز و زمستان</span>
                            </a>
                        </div>
                    </div>
                </div>
                @foreach ($menuCategories->take(3) as $cat)
                    <a href="{{ route('category.show', $cat->slug) }}" class="nav-link">{{ $cat->name }}</a>
                @endforeach
                <a href="{{ route('blog.index') }}" class="nav-link {{ request()->routeIs('blog.*') ? 'active' : '' }}">مجله</a>
                <a href="{{ route('page.show', 'about') }}" class="nav-link">درباره ما</a>
            </nav>

            <div class="flex items-center gap-0.5">
                <button type="button" class="icon-btn" @click="$store.ui.openSearch()" aria-label="جستجو در فروشگاه">
                    <x-icon name="search" />
                </button>

                <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false">
                    <button type="button" class="icon-btn" @click="open = !open" :aria-expanded="open.toString()" aria-label="انتخاب پوسته">
                        <x-icon name="sun" />
                    </button>
                    <div x-show="open" x-cloak @click.outside="open = false" class="absolute end-0 mt-2 w-48 card p-2 z-50" role="menu" aria-label="پوسته سایت">
                        <button type="button" class="chip w-full justify-start mb-1" data-theme-option="light" @click="window.eliTheme.set('light'); open = false">روشن</button>
                        <button type="button" class="chip w-full justify-start mb-1" data-theme-option="dark" @click="window.eliTheme.set('dark'); open = false">تاریک</button>
                        <button type="button" class="chip w-full justify-start mb-1" data-theme-option="signature" @click="window.eliTheme.set('signature'); open = false">امضای الی</button>
                        <button type="button" class="chip w-full justify-start" data-theme-option="system" @click="window.eliTheme.set('system'); open = false">هماهنگ با سیستم</button>
                    </div>
                </div>

                @auth
                    <a href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('account.dashboard') }}" class="icon-btn" aria-label="حساب کاربری">
                        <x-icon name="user" />
                    </a>
                @else
                    <a href="{{ route('login') }}" class="icon-btn" aria-label="ورود به حساب کاربری">
                        <x-icon name="user" />
                    </a>
                @endauth

                <a href="{{ auth()->check() ? route('account.wishlist') : route('login') }}" class="icon-btn hidden sm:inline-flex" aria-label="علاقه‌مندی‌ها">
                    <x-icon name="heart" />
                </a>

                <button type="button" class="icon-btn" @click="$store.ui.openCart()" aria-label="سبد خرید">
                    <x-icon name="bag" />
                    <livewire:store.cart-badge />
                </button>
            </div>
        </div>
    </div>
</header>

{{-- Search overlay --}}
<div x-data x-cloak x-show="$store.ui.searchOpen" @keydown.escape.window="$store.ui.closeSearch()" class="fixed inset-0 z-[85]" role="dialog" aria-modal="true" aria-label="جستجو">
    <div class="absolute inset-0" style="background: rgb(15 10 8 / .55); backdrop-filter: blur(4px)" @click="$store.ui.closeSearch()"></div>
    <div class="relative container-eli pt-24">
        <div class="card p-4 animate-fade-up">
            <livewire:store.search-box />
            <div class="text-end mt-2">
                <button type="button" class="btn btn-ghost btn-sm" @click="$store.ui.closeSearch()">بستن</button>
            </div>
        </div>
    </div>
</div>

{{-- Mobile menu --}}
<div x-data x-cloak>
    <div class="overlay" :class="$store.ui.menuOpen && 'open'" @click="$store.ui.closeMenu()"></div>
    <aside class="drawer drawer-start" :class="$store.ui.menuOpen && 'open'" aria-label="منوی موبایل">
        <div class="flex items-center justify-between p-5 border-b" style="border-color: var(--line)">
            <span class="font-bold text-lg">{{ setting('logo_text', 'الی گالری') }}</span>
            <button type="button" class="icon-btn" @click="$store.ui.closeMenu()" aria-label="بستن منو"><x-icon name="close" /></button>
        </div>
        <div class="p-5 overflow-y-auto flex-1">
            <a href="{{ route('home') }}" class="block py-2.5 font-medium">خانه</a>
            <a href="{{ route('products.index') }}" class="block py-2.5 font-medium">همه محصولات</a>
            @foreach ($menuCategories as $cat)
                <div class="py-2 border-t" style="border-color: var(--line)">
                    <a href="{{ route('category.show', $cat->slug) }}" class="block py-2 font-semibold">{{ $cat->name }}</a>
                    @foreach ($cat->children as $child)
                        <a href="{{ route('category.show', $child->slug) }}" class="block py-1.5 ps-4 text-sm muted">{{ $child->name }}</a>
                    @endforeach
                </div>
            @endforeach
            <a href="{{ route('blog.index') }}" class="block py-2.5 font-medium">مجله استایل</a>
            <a href="{{ route('track') }}" class="block py-2.5 font-medium">پیگیری سفارش</a>
            @auth
                <a href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('account.dashboard') }}" class="btn btn-primary btn-block mt-5">حساب کاربری</a>
            @else
                <a href="{{ route('login') }}" class="btn btn-primary btn-block mt-5">ورود / ثبت‌نام</a>
            @endauth
        </div>
    </aside>
</div>

<main id="main" class="page-enter flex-1">
    {{ $slot }}
</main>

<footer class="mt-auto" style="background: var(--surface); border-top: 1px solid var(--line)">
    <div class="container-eli py-14 grid gap-10 md:grid-cols-2 lg:grid-cols-4">
        <div>
            <div class="flex items-center gap-2.5 mb-4">
                <span class="w-10 h-10 rounded-full grid place-items-center font-bold text-lg" style="background: var(--accent); color: var(--accent-ink); font-family: var(--font-serif)">E</span>
                <span class="font-bold text-lg">{{ setting('logo_text', 'الی گالری') }}</span>
            </div>
            <p class="text-sm leading-8 muted max-w-xs">{{ setting('store_tagline') }}. انتخاب‌هایی خاص برای استایلی که ماندگار است.</p>
            <div class="flex gap-2 mt-5">
                @if (setting('instagram'))<a href="{{ setting('instagram') }}" class="icon-btn" target="_blank" rel="noopener" aria-label="اینستاگرام"><x-icon name="image" /></a>@endif
                @if (setting('telegram'))<a href="{{ setting('telegram') }}" class="icon-btn" target="_blank" rel="noopener" aria-label="تلگرام"><x-icon name="chat" /></a>@endif
                @if (setting('whatsapp'))<a href="{{ setting('whatsapp') }}" class="icon-btn" target="_blank" rel="noopener" aria-label="واتساپ"><x-icon name="phone" /></a>@endif
            </div>
        </div>
        <div>
            <h3 class="font-semibold mb-4">دسترسی سریع</h3>
            <ul class="space-y-2.5 text-sm muted">
                <li><a href="{{ route('products.index') }}" class="hover:text-accent">همه محصولات</a></li>
                @foreach ($menuCategories as $cat)
                    <li><a href="{{ route('category.show', $cat->slug) }}" class="hover:text-accent">{{ $cat->name }}</a></li>
                @endforeach
                <li><a href="{{ route('blog.index') }}" class="hover:text-accent">مجله استایل</a></li>
                <li><a href="{{ route('track') }}" class="hover:text-accent">پیگیری سفارش</a></li>
            </ul>
        </div>
        <div>
            <h3 class="font-semibold mb-4">خدمات مشتریان</h3>
            <ul class="space-y-2.5 text-sm muted">
                @foreach ($footerPages as $page)
                    <li><a href="{{ route('page.show', $page->slug) }}" class="hover:text-accent">{{ $page->title }}</a></li>
                @endforeach
                @auth<a href="{{ route('account.support') }}" class="hover:text-accent">گفتگو با پشتیبانی</a>@endauth
            </ul>
            <ul class="space-y-2.5 text-sm muted mt-5">
                <li class="flex items-center gap-2"><x-icon name="phone" class="w-4 h-4" /> <span class="ltr-num">{{ setting('support_phone') }}</span></li>
                <li class="flex items-center gap-2"><x-icon name="mail" class="w-4 h-4" /> <span class="ltr-num">{{ setting('support_email') }}</span></li>
                <li class="flex items-center gap-2"><x-icon name="clock" class="w-4 h-4" /> {{ setting('support_hours') }}</li>
            </ul>
        </div>
        <div>
            <h3 class="font-semibold mb-4">خبرنامه الی گالری</h3>
            <p class="text-sm muted mb-4 leading-8">برای دریافت خبر کالکشن‌های جدید و پیشنهادهای ویژه، ایمیل خود را ثبت کنید.</p>
            <livewire:store.newsletter-form />
        </div>
    </div>
    <div class="border-t" style="border-color: var(--line)">
        <div class="container-eli py-5 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs muted">
            <span>© {{ \App\Support\Persian::digits(\App\Support\Jalali::fromGregorian((int) date('Y'), (int) date('n'), (int) date('j'))[0]) }} {{ setting('store_name', 'الی گالری') }} — تمام حقوق محفوظ است.</span>
            <span class="flex items-center gap-2"><x-icon name="shield" class="w-4 h-4" /> پرداخت‌ها فعلا در حالت آزمایشی هستند و هیچ مبلغی برداشت نمی‌شود.</span>
        </div>
    </div>
</footer>

<div id="eli-toasts" class="toast-wrap" aria-live="polite"></div>

<livewire:store.cart-drawer />

@livewireScripts
</body>
</html>
