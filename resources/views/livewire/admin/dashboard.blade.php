<div class="space-y-6">
    @if (! app()->environment('production') || config('eli.payment.test_mode'))
        <div class="p-3 rounded-2xl text-sm" style="background: color-mix(in srgb, var(--warning) 14%, transparent); border: 1px dashed var(--warning)">
            درگاه پرداخت فعلی <strong>آزمایشی</strong> است. مبالغ «درآمد آزمایشی» واقعی نیستند و تراکنش‌های تستی از درآمد واقعی جدا شده‌اند.
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="stat-card"><span class="muted text-xs">سفارش‌های امروز</span><div class="stat-value">{{ \App\Support\Persian::digits($stats['orders_today']) }}</div><span class="text-xs muted">کل سفارش‌ها: {{ \App\Support\Persian::digits($stats['orders_total']) }}</span></div>
        <div class="stat-card"><span class="muted text-xs">سفارش‌های در جریان</span><div class="stat-value">{{ \App\Support\Persian::digits($stats['pending_orders']) }}</div><span class="text-xs muted">این ماه: {{ \App\Support\Persian::digits($stats['orders_month']) }} سفارش</span></div>
        <div class="stat-card"><span class="muted text-xs">درآمد واقعی این ماه</span><div class="stat-value">{{ toman($stats['paid_real_revenue']) }}</div><span class="text-xs muted">تراکنش آزمایشی: {{ toman($stats['test_revenue']) }}</span></div>
        <div class="stat-card"><span class="muted text-xs">مشتریان</span><div class="stat-value">{{ \App\Support\Persian::digits($stats['customers']) }}</div><span class="text-xs muted">محصولات: {{ \App\Support\Persian::digits($stats['products']) }}</span></div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <a href="{{ route('admin.inventory') }}" class="stat-card block" style="text-decoration:none;color:inherit"><span class="muted text-xs">هشدار موجودی</span><div class="stat-value">{{ \App\Support\Persian::digits($stats['low_stock']) }}</div></a>
        <a href="{{ route('admin.support') }}" class="stat-card block" style="text-decoration:none;color:inherit"><span class="muted text-xs">گفتگوهای باز پشتیبانی</span><div class="stat-value">{{ \App\Support\Persian::digits($stats['open_support']) }}</div></a>
        <a href="{{ route('admin.reviews') }}" class="stat-card block" style="text-decoration:none;color:inherit"><span class="muted text-xs">نظرات در انتظار تایید</span><div class="stat-value">{{ \App\Support\Persian::digits($stats['pending_reviews']) }}</div></a>
        <div class="stat-card"><span class="muted text-xs">درخواست‌های مرجوعی باز</span><div class="stat-value">{{ \App\Support\Persian::digits($stats['return_requests']) }}</div></div>
    </div>

    <div class="grid gap-6 xl:grid-cols-[1.4fr_1fr]">
        <section class="panel">
            <h2 class="font-semibold mb-4">سفارش‌های ۱۴ روز اخیر</h2>
            <div class="flex items-end gap-1.5 h-40" role="img" aria-label="نمودار سفارش‌های ۱۴ روز اخیر">
                @foreach ($days as $day)
                    <div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end" title="{{ $day['label'] }}: {{ $day['count'] }} سفارش">
                        <span class="text-[10px] muted ltr-num">{{ $day['count'] }}</span>
                        <div class="w-full rounded-t-lg" style="height: {{ max(4, (int) round(($day['count'] / $maxCount) * 100)) }}%; background: var(--accent); opacity: {{ $day['count'] > 0 ? 0.85 : 0.25 }}"></div>
                    </div>
                @endforeach
            </div>
            <div class="flex justify-between text-[10px] muted mt-2"><span>{{ $days[0]['label'] }}</span><span>{{ $days[13]['label'] }}</span></div>
        </section>

        <section class="panel">
            <h2 class="font-semibold mb-4">وضعیت سفارش‌ها</h2>
            <div class="space-y-3">
                @foreach (\App\Models\Order::STATUSES as $key => $label)
                    @php $c = (int) ($statusCounts[$key] ?? 0); @endphp
                    @if ($c > 0)
                        <div>
                            <div class="flex justify-between text-xs mb-1"><span>{{ $label }}</span><span class="ltr-num">{{ \App\Support\Persian::digits($c) }}</span></div>
                            <div class="bar"><span style="width: {{ min(100, $stats['orders_total'] ? ($c / $stats['orders_total']) * 100 : 0) }}%"></span></div>
                        </div>
                    @endif
                @endforeach
                @if ($stats['orders_total'] === 0)<p class="text-sm muted">هنوز سفارشی ثبت نشده است.</p>@endif
            </div>
        </section>
    </div>

    <div class="grid gap-6 xl:grid-cols-[1.4fr_1fr]">
        <section class="panel">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-semibold">آخرین سفارش‌ها</h2>
                <a href="{{ route('admin.orders') }}" class="text-sm text-accent">همه سفارش‌ها</a>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>شماره</th><th>مشتری</th><th>مبلغ</th><th>وضعیت</th><th>تاریخ</th></tr></thead>
                    <tbody>
                        @forelse ($recentOrders as $order)
                            <tr>
                                <td><a href="{{ route('admin.orders', ['show' => $order->id]) }}" class="text-accent ltr-num" dir="ltr">{{ $order->order_number }}</a> @if($order->isTest())<span class="badge badge-warning">تست</span>@endif</td>
                                <td>{{ $order->user?->displayName() }}</td>
                                <td>{{ toman($order->total) }}</td>
                                <td><span class="badge badge-soft">{{ $order->statusLabel() }}</span></td>
                                <td class="text-xs muted">{{ jalali($order->created_at) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center muted py-6">سفارشی ثبت نشده است.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <div class="space-y-6">
            <section class="panel">
                <h2 class="font-semibold mb-4">پرفروش‌ترین محصولات</h2>
                <ul class="space-y-3">
                    @forelse ($topProducts as $product)
                        <li class="flex items-center gap-3">
                            <img src="{{ $product->imageUrl() }}" alt="" class="w-10 h-12 object-cover rounded-lg" loading="lazy">
                            <span class="flex-1 min-w-0 text-sm truncate">{{ $product->name }}</span>
                            <span class="text-xs muted ltr-num">{{ \App\Support\Persian::digits($product->sold_count) }} فروش</span>
                        </li>
                    @empty
                        <li class="text-sm muted">محصولی وجود ندارد.</li>
                    @endforelse
                </ul>
            </section>
            <section class="panel">
                <h2 class="font-semibold mb-4">هشدار موجودی</h2>
                <ul class="space-y-2 text-sm">
                    @forelse ($lowStock as $variant)
                        <li class="flex items-center justify-between gap-2">
                            <span class="truncate">{{ $variant->product?->name }} <span class="text-xs muted">({{ $variant->label() }})</span></span>
                            <span class="badge {{ $variant->stock_quantity <= 0 ? 'badge-danger' : 'badge-warning' }} ltr-num">{{ \App\Support\Persian::digits($variant->stock_quantity) }}</span>
                        </li>
                    @empty
                        <li class="text-sm muted">همه اقلام موجودی کافی دارند.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>

    <section class="panel">
        <h2 class="font-semibold mb-4">آخرین فعالیت مدیران</h2>
        <ul class="space-y-2 text-sm">
            @forelse ($recentLogs as $log)
                <li class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b" style="border-color: var(--line)">
                    <span><strong>{{ $log->user?->displayName() ?? 'سیستم' }}</strong> — <bdi class="ltr-num">{{ $log->action }}</bdi></span>
                    <span class="text-xs muted">{{ jalali($log->created_at, true) }}</span>
                </li>
            @empty
                <li class="text-sm muted">فعالیتی ثبت نشده است.</li>
            @endforelse
        </ul>
    </section>
</div>
