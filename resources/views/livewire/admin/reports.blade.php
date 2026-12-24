<div class="space-y-6">
    <form wire:submit="apply" class="panel flex flex-wrap items-end gap-3">
        <div><label class="label" for="rp-from">از تاریخ</label><input id="rp-from" type="date" dir="ltr" class="input ltr-num !w-auto" wire:model="from"></div>
        <div><label class="label" for="rp-to">تا تاریخ</label><input id="rp-to" type="date" dir="ltr" class="input ltr-num !w-auto" wire:model="to">@error('to')<p class="error-text">{{ $message }}</p>@enderror</div>
        <button type="submit" class="btn btn-primary btn-sm">اعمال بازه</button>
        <div class="flex gap-2 ms-auto flex-wrap">
            <button type="button" class="btn btn-soft btn-sm" wire:click="export('orders')"><x-icon name="download" class="w-4 h-4" /> خروجی CSV سفارش‌ها</button>
            <button type="button" class="btn btn-soft btn-sm" wire:click="export('products')"><x-icon name="download" class="w-4 h-4" /> CSV محصولات</button>
            <button type="button" class="btn btn-soft btn-sm" wire:click="export('customers')"><x-icon name="download" class="w-4 h-4" /> CSV مشتریان</button>
        </div>
    </form>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="stat-card"><span class="muted text-xs">سفارش‌ها در بازه</span><div class="stat-value">{{ \App\Support\Persian::digits($summary['orders']) }}</div><span class="text-xs muted">پرداخت‌شده: {{ \App\Support\Persian::digits($summary['paid_orders']) }}</span></div>
        <div class="stat-card"><span class="muted text-xs">درآمد واقعی</span><div class="stat-value">{{ toman($summary['real_revenue']) }}</div><span class="text-xs muted">فقط سفارش‌های واقعی</span></div>
        <div class="stat-card"><span class="muted text-xs">درآمد آزمایشی</span><div class="stat-value">{{ toman($summary['test_revenue']) }}</div><span class="text-xs muted">واقعی نیست — درگاه تست</span></div>
        <div class="stat-card"><span class="muted text-xs">تخفیف‌ها / بازگشت وجه</span><div class="stat-value">{{ toman($summary['discounts']) }}</div><span class="text-xs muted">بازگشت وجه: {{ toman($summary['refunds']) }}</span></div>
        <div class="stat-card"><span class="muted text-xs">مشتریان جدید</span><div class="stat-value">{{ \App\Support\Persian::digits($summary['new_customers']) }}</div></div>
        <div class="stat-card"><span class="muted text-xs">سفارش‌های لغوشده</span><div class="stat-value">{{ \App\Support\Persian::digits($summary['cancelled']) }}</div></div>
        <div class="stat-card"><span class="muted text-xs">درخواست‌های مرجوعی</span><div class="stat-value">{{ \App\Support\Persian::digits($summary['returns']) }}</div></div>
        <div class="stat-card"><span class="muted text-xs">معرفی‌ها / پاداش‌داده‌شده</span><div class="stat-value">{{ \App\Support\Persian::digits($loyalty['referrals']) }}</div><span class="text-xs muted">موفق: {{ \App\Support\Persian::digits($loyalty['referrals_rewarded']) }}</span></div>
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <section class="panel">
            <h2 class="font-semibold mb-3">پرفروش‌ترین محصولات</h2>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>محصول</th><th>تعداد</th><th>فروش</th></tr></thead>
                <tbody>
                    @forelse ($topProducts as $row)
                        <tr><td>{{ $row->product_name }}</td><td class="ltr-num">{{ \App\Support\Persian::digits($row->qty) }}</td><td>{{ toman($row->revenue) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-center muted py-5">فروشی در این بازه ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        <section class="panel">
            <h2 class="font-semibold mb-3">عملکرد کدهای تخفیف</h2>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>کد</th><th>استفاده در بازه</th><th>مجموع تخفیف</th></tr></thead>
                <tbody>
                    @forelse ($couponPerf as $c)
                        <tr><td><bdi class="ltr-num">{{ $c->code }}</bdi></td><td class="ltr-num">{{ \App\Support\Persian::digits($c->usages_count) }}</td><td>{{ toman((int) $c->usages_sum_amount) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-center muted py-5">کد تخفیفی وجود ندارد.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        <section class="panel">
            <h2 class="font-semibold mb-3">تفکیک بر اساس روش ارسال</h2>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>روش ارسال</th><th>تعداد سفارش</th><th>هزینه ارسال</th></tr></thead>
                <tbody>
                    @forelse ($shippingRows as $row)
                        <tr><td>{{ $row->shipping_method_name ?: '—' }}</td><td class="ltr-num">{{ \App\Support\Persian::digits($row->c) }}</td><td>{{ toman((int) $row->cost) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-center muted py-5">داده‌ای نیست.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        <section class="panel">
            <h2 class="font-semibold mb-3">وضعیت سفارش‌ها و باشگاه وفاداری</h2>
            <div class="table-wrap mb-4"><table class="table">
                <thead><tr><th>وضعیت</th><th>تعداد</th><th>مبلغ</th></tr></thead>
                <tbody>
                    @foreach ($statusRows as $row)
                        <tr><td>{{ \App\Models\Order::STATUSES[$row->status] ?? $row->status }}</td><td class="ltr-num">{{ \App\Support\Persian::digits($row->c) }}</td><td>{{ toman((int) $row->total) }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
            <div class="grid grid-cols-3 gap-3 text-sm">
                <div class="p-3 rounded-xl" style="background: var(--surface-2)"><span class="muted text-xs block">امتیاز واقعی کسب‌شده</span><strong>{{ \App\Support\Persian::digits($loyalty['earned']) }}</strong></div>
                <div class="p-3 rounded-xl" style="background: var(--surface-2)"><span class="muted text-xs block">امتیاز آزمایشی</span><strong>{{ \App\Support\Persian::digits($loyalty['test_earned']) }}</strong></div>
                <div class="p-3 rounded-xl" style="background: var(--surface-2)"><span class="muted text-xs block">امتیاز مصرف‌شده/منقضی</span><strong>{{ \App\Support\Persian::digits($loyalty['redeemed']) }}</strong></div>
            </div>
        </section>
    </div>
</div>
