@component('layouts.store', ['title' => 'حساب کاربری | '.setting('store_name', 'الی گالری')])
    <div class="container-eli py-10">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <div>
                <h1 class="section-title">سلام، {{ $user->displayName() }} 👋</h1>
                <p class="muted text-sm mt-1">به حساب کاربری خود در {{ setting('store_name', 'الی گالری') }} خوش آمدید. <bdi class="ltr-num">{{ \App\Support\Persian::digits($user->mobile) }}</bdi></p>
            </div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="btn btn-ghost btn-sm"><x-icon name="logout" class="w-4 h-4" /> خروج</button></form>
        </div>
        @include('store.account._nav')

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 mb-8">
            <div class="stat-card"><span class="muted text-xs">سفارش‌های من</span><div class="stat-value">{{ \App\Support\Persian::digits($stats['orders']) }}</div></div>
            <div class="stat-card"><span class="muted text-xs">سفارش‌های در جریان</span><div class="stat-value">{{ \App\Support\Persian::digits($stats['active']) }}</div></div>
            <div class="stat-card"><span class="muted text-xs">امتیاز قابل استفاده</span><div class="stat-value">{{ \App\Support\Persian::digits($stats['points']) }}</div></div>
            <div class="stat-card"><span class="muted text-xs">علاقه‌مندی‌ها</span><div class="stat-value">{{ \App\Support\Persian::digits($stats['wishlist']) }}</div></div>
        </div>

        <div class="grid gap-6 lg:grid-cols-[1fr_340px]">
            <section class="panel">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-semibold">آخرین سفارش‌ها</h2>
                    <a href="{{ route('account.orders.index') }}" class="text-sm text-accent">همه سفارش‌ها</a>
                </div>
                @forelse ($orders as $order)
                    <a href="{{ route('account.orders.show', $order) }}" class="flex flex-wrap items-center justify-between gap-3 py-3 border-t" style="border-color: var(--line); text-decoration: none; color: inherit">
                        <span>
                            <span class="block text-sm font-medium">سفارش <bdi class="ltr-num">{{ $order->order_number }}</bdi></span>
                            <span class="block text-xs muted mt-0.5">{{ jalali($order->created_at, true) }} · {{ $order->items()->count() }} قلم</span>
                        </span>
                        <span class="flex items-center gap-3">
                            <span class="badge badge-soft">{{ $order->statusLabel() }}</span>
                            <span class="text-sm font-semibold">{{ toman($order->total) }}</span>
                        </span>
                    </a>
                @empty
                    <p class="muted text-sm py-4">هنوز سفارشی ثبت نکرده‌اید. <a href="{{ route('products.index') }}" class="text-accent">شروع خرید</a></p>
                @endforelse
            </section>

            <aside class="space-y-4">
                <div class="panel">
                    <div class="flex items-center justify-between mb-2">
                        <h2 class="font-semibold">باشگاه مشتریان</h2>
                        <span class="badge badge-accent">{{ $tier?->name ?? 'استاندارد' }}</span>
                    </div>
                    <p class="text-sm muted leading-8">شما {{ \App\Support\Persian::digits($account->points_balance) }} امتیاز دارید و تاکنون {{ \App\Support\Persian::digits($account->lifetime_points) }} امتیاز کسب کرده‌اید.</p>
                    <a href="{{ route('account.loyalty') }}" class="btn btn-soft btn-sm mt-3">جزئیات امتیازها</a>
                </div>
                <div class="panel">
                    <h2 class="font-semibold mb-2">اعلان‌ها</h2>
                    <p class="text-sm muted">{{ $unread > 0 ? \App\Support\Persian::digits($unread).' اعلان خوانده‌نشده دارید.' : 'اعلان جدیدی ندارید.' }}</p>
                    <a href="{{ route('account.notifications') }}" class="btn btn-soft btn-sm mt-3">مشاهده اعلان‌ها</a>
                </div>
                <div class="panel">
                    <h2 class="font-semibold mb-2">پشتیبانی</h2>
                    <p class="text-sm muted leading-8">سوالی دارید؟ از گفتگوی آنلاین با کارشناسان ما در ارتباط باشید.</p>
                    <a href="{{ route('account.support') }}" class="btn btn-primary btn-sm mt-3">گفتگو با پشتیبانی</a>
                </div>
            </aside>
        </div>

        @if ($recent->isNotEmpty())
            <section class="mt-10">
                <h2 class="section-title mb-5">بازدیدهای اخیر</h2>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                    @foreach ($recent as $product)
                        <x-product-card :product="$product" />
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endcomponent
