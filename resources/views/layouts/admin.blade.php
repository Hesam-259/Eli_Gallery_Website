@php
    $admin = auth()->user();
    $nav = [
        ['admin.dashboard', 'dashboard.view', 'chart', 'داشبورد'],
        ['admin.products', 'products.view', 'box', 'محصولات'],
        ['admin.categories', 'categories.manage', 'filter', 'دسته‌بندی‌ها'],
        ['admin.inventory', 'inventory.view', 'truck', 'موجودی و انبار'],
        ['admin.orders', 'orders.view', 'bag', 'سفارش‌ها'],
        ['admin.customers', 'customers.view', 'users', 'مشتریان'],
        ['admin.marketing', 'marketing.view', 'ticket', 'بازاریابی و تخفیف'],
        ['admin.support', 'support.view', 'chat', 'پشتیبانی'],
        ['admin.reviews', 'reviews.manage', 'star', 'نظرات'],
        ['admin.content', 'content.manage', 'image', 'محتوا و صفحه‌ها'],
        ['admin.appearance', 'appearance.manage', 'sparkles', 'ظاهر سایت'],
        ['admin.reports', 'reports.view', 'chart', 'گزارش‌ها'],
        ['admin.staff', 'staff.manage', 'shield', 'مدیران و نقش‌ها'],
        ['admin.logs', 'logs.view', 'eye', 'رویدادها'],
        ['admin.settings', 'settings.view', 'settings', 'تنظیمات'],
    ];
@endphp
<!DOCTYPE html>
<html lang="fa" dir="rtl" data-theme="{{ request()->cookie('eli_theme', 'light') === 'signature' ? 'signature' : (request()->cookie('eli_theme') === 'dark' ? 'dark' : 'light') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? 'پنل مدیریت' }} | {{ setting('store_name', 'الی گالری') }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('icons/icon-192.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <style nonce="{{ request()->attributes->get('csp_nonce') }}">
        [x-cloak] { display: none !important; }
        .admin-main { padding: clamp(1rem, 2.5vw, 2rem); }
    </style>
</head>
<body style="background: var(--bg)">
<a href="#admin-main" class="skip-link">رفتن به محتوای اصلی</a>
<div class="flex min-h-screen" x-data="{ sidebar: false }">
    <div class="overlay lg:hidden" :class="sidebar && 'open'" @click="sidebar = false"></div>
    <aside class="admin-side w-[250px] shrink-0 fixed lg:sticky top-0 h-screen overflow-y-auto z-[60] transition-transform lg:translate-x-0" :class="sidebar ? 'translate-x-0' : 'translate-x-full lg:translate-x-0'" style="background: var(--surface)">
        <div class="p-5 flex items-center gap-2.5 border-b" style="border-color: var(--line)">
            <span class="w-9 h-9 rounded-full grid place-items-center font-bold" style="background: var(--accent); color: var(--accent-ink); font-family: var(--font-serif)">E</span>
            <div class="leading-tight">
                <span class="block font-bold text-sm">{{ setting('store_name', 'الی گالری') }}</span>
                <span class="block text-[11px] muted">پنل مدیریت</span>
            </div>
        </div>
        <nav class="p-3 space-y-1" aria-label="منوی مدیریت">
            @foreach ($nav as [$route, $perm, $icon, $label])
                @if ($admin?->hasPermission($perm))
                    <a href="{{ route($route) }}" class="admin-link {{ request()->routeIs($route) || request()->routeIs(str_replace('.', '.', $route).'.*') ? 'active' : '' }}">
                        <x-icon :name="$icon" class="w-4.5 h-4.5" style="width:18px;height:18px" /> {{ $label }}
                    </a>
                @endif
            @endforeach
        </nav>
        <div class="p-3 mt-4 border-t" style="border-color: var(--line)">
            <a href="{{ route('home') }}" class="admin-link" target="_blank"><x-icon name="eye" style="width:18px;height:18px" /> مشاهده فروشگاه</a>
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit" class="admin-link w-full text-start"><x-icon name="logout" style="width:18px;height:18px" /> خروج از حساب</button>
            </form>
        </div>
    </aside>

    <div class="flex-1 min-w-0">
        <header class="sticky top-0 z-40 flex items-center justify-between gap-3 px-4 py-3 border-b" style="background: color-mix(in srgb, var(--bg) 88%, transparent); backdrop-filter: blur(12px); border-color: var(--line)">
            <div class="flex items-center gap-2">
                <button type="button" class="icon-btn lg:hidden" @click="sidebar = !sidebar" aria-label="منوی مدیریت"><x-icon name="menu" /></button>
                <h1 class="font-semibold text-base sm:text-lg">{{ $title ?? 'پنل مدیریت' }}</h1>
            </div>
            <div class="flex items-center gap-2 text-sm">
                <span class="hidden sm:inline muted">{{ $admin?->displayName() }} — {{ $admin?->role?->name }}</span>
                <span class="w-9 h-9 rounded-full grid place-items-center text-xs font-bold" style="background: var(--accent-soft); color: var(--accent)">{{ mb_substr($admin?->displayName() ?? 'م', 0, 1) }}</span>
            </div>
        </header>

        <main id="admin-main" class="admin-main page-enter">
            {{ $slot }}
        </main>
    </div>
</div>
<div id="eli-toasts" class="toast-wrap" aria-live="polite"></div>
@livewireScripts
</body>
</html>
