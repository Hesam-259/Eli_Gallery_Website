@php
    $links = [
        ['account.dashboard', 'dashboard', 'پیشخوان'],
        ['account.orders.index', 'box', 'سفارش‌ها'],
        ['account.profile', 'user', 'پروفایل'],
        ['account.addresses', 'pin', 'نشانی‌ها'],
        ['account.wishlist', 'heart', 'علاقه‌مندی‌ها'],
        ['account.loyalty', 'gift', 'باشگاه مشتریان'],
        ['account.support', 'chat', 'پشتیبانی'],
        ['account.notifications', 'mail', 'اعلان‌ها'],
        ['account.security', 'shield', 'امنیت حساب'],
    ];
@endphp
<nav class="flex gap-2 overflow-x-auto no-scrollbar pb-2 mb-8" aria-label="منوی حساب کاربری">
    @foreach ($links as [$route, $icon, $label])
        <a href="{{ route($route) }}" class="chip shrink-0 {{ request()->routeIs(str_replace('.index', '.*', $route)) || request()->routeIs($route) ? 'chip-active' : '' }}">
            <x-icon :name="$icon" class="w-4 h-4" /> {{ $label }}
        </a>
    @endforeach
</nav>
