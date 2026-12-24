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
        <div class="stat-card"><span class="muted text-xs">سفارش‌ها در بازه</span><div class="stat-value">{{ \App\Support\Persian::digits($summary['orders']) }}</div><span class="text-xs muted">واقعی: {{ \App\Support\Persian::digits($summary['real_orders']) }} · آزمایشی: {{ \App\Support\Persian::digits($summary['test_orders']) }}</span></div>
        <div class="stat-card"><span class="muted text-xs">درآمد واقعی (پرداخت‌شده، بدون مرجوعی)</span><div class="stat-value">{{ toman($summary['real_revenue']) }}</div><span class="text-xs muted">سفارش واقعی پرداخت‌شده: {{ \App\Support\Persian::digits($summary['real_paid_orders']) }}</span></div>
        <div class="stat-card"><span class="muted text-xs">درآمد آزمایشی</span><div class="stat-value">{{ toman($summary['test_revenue']) }}</div><span class="text-xs muted">واقعی نیست — درگاه تست · {{ \App\Support\Persian::digits($summary['test_paid_orders']) }} سفارش</span></div>
        <div class="stat-card"><span class="muted text-xs">تخفیف‌ها (واقعی / آزمایشی)</span><div class="stat-value">{{ toman($summary['real_discounts']) }}</div><span class="text-xs muted">آزمایشی: {{ toman($summary['test_discounts']) }}</span></div>
        <div class="stat-card"><span class="muted text-xs">بازگشت وجه (واقعی / آزمایشی)</span><div class="stat-value">{{ toman($summary['real_refunds']) }}</div><span class="text-xs muted">آزمایشی: {{ toman($summary['test_refunds']) }}</span></div>
        <div class="stat-card"><span class="muted text-xs">مشتریان جدید</span><div class="stat-value">{{ \App\Support\Persian::digits($summary['new_customers']) }}</div></div>
        <div class="stat-card"><span class="muted text-xs">سفارش‌های لغوشده</span><div class="stat-value">{{ \App\Support\Persian::digits($summary['cancelled']) }}</div><span class="text-xs muted">واقعی: {{ \App\Support\Persian::digits($summary['cancelled_real']) }} · آزمایشی: {{ \App\Support\Persian::digits($summary['cancelled_test']) }}</span></div>
        <div class="stat-card"><span class="muted text-xs">درخواست‌های مرجوعی</span><div class="stat-value">{{ \App\Support\Persian::digits($summary['returns']) }}</div><span class="text-xs muted">واقعی: {{ \App\Support\Persian::digits($summary['returns_real']) }} · آزمایشی: {{ \App\Support\Persian::digits($summary['returns_test']) }}</span></div>
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <section class="panel">
            <h2 class="font-semibold mb-3">پرفروش‌ترین محصولات (واقعی و آزمایشی جدا)</h2>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>محصول</th><th>تعداد واقعی</th><th>فروش واقعی</th><th>تعداد آزمایشی</th><th>فروش آزمایشی</th></tr></thead>
                <tbody>
                    @forelse ($topProducts as $row)
                        <tr><td>{{ $row->product_name }}</td><td class="ltr-num">{{ \App\Support\Persian::digits($row->real_qty) }}</td><td>{{ toman($row->real_revenue) }}</td><td class="ltr-num">{{ \App\Support\Persian::digits($row->test_qty) }}</td><td>{{ toman($row->test_revenue) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-center muted py-5">فروشی در این بازه ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        <section class="panel">
            <h2 class="font-semibold mb-3">عملکرد کدهای تخفیف (واقعی / آزمایشی)</h2>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>کد</th><th>استفاده واقعی</th><th>تخفیف واقعی</th><th>استفاده آزمایشی</th><th>تخفیف آزمایشی</th></tr></thead>
                <tbody>
                    @forelse ($couponPerf as $c)
                        <tr><td><bdi class="ltr-num">{{ $c->code }}</bdi></td><td class="ltr-num">{{ \App\Support\Persian::digits($c->real_usages_count) }}</td><td>{{ toman((int) $c->real_usages_sum_amount) }}</td><td class="ltr-num">{{ \App\Support\Persian::digits($c->test_usages_count) }}</td><td>{{ toman((int) $c->test_usages_sum_amount) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-center muted py-5">کد تخفیفی وجود ندارد.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        <section class="panel">
            <h2 class="font-semibold mb-3">تفکیک بر اساس روش ارسال (واقعی / آزمایشی)</h2>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>روش ارسال</th><th>سفارش واقعی</th><th>هزینه واقعی</th><th>سفارش آزمایشی</th><th>هزینه آزمایشی</th></tr></thead>
                <tbody>
                    @forelse ($shippingRows as $row)
                        <tr><td>{{ $row->shipping_method_name ?: '—' }}</td><td class="ltr-num">{{ \App\Support\Persian::digits($row->real_count) }}</td><td>{{ toman((int) $row->real_cost) }}</td><td class="ltr-num">{{ \App\Support\Persian::digits($row->test_count) }}</td><td>{{ toman((int) $row->test_cost) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-center muted py-5">داده‌ای نیست.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        <section class="panel">
            <h2 class="font-semibold mb-3">وضعیت سفارش‌ها و باشگاه وفاداری</h2>
            <div class="table-wrap mb-4"><table class="table">
                <thead><tr><th>وضعیت</th><th>تعداد واقعی</th><th>مبلغ واقعی</th><th>تعداد آزمایشی</th><th>مبلغ آزمایشی</th></tr></thead>
                <tbody>
                    @foreach ($statusRows as $row)
                        <tr><td>{{ \App\Models\Order::STATUSES[$row->status] ?? $row->status }}</td><td class="ltr-num">{{ \App\Support\Persian::digits($row->real_count) }}</td><td>{{ toman((int) $row->real_total) }}</td><td class="ltr-num">{{ \App\Support\Persian::digits($row->test_count) }}</td><td>{{ toman((int) $row->test_total) }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-sm">
                <div class="p-3 rounded-xl" style="background: var(--surface-2)"><span class="muted text-xs block">امتیاز واقعی کسب‌شده</span><strong>{{ \App\Support\Persian::digits($loyalty['earned']) }}</strong></div>
                <div class="p-3 rounded-xl" style="background: var(--surface-2)"><span class="muted text-xs block">امتیاز آزمایشی کسب‌شده</span><strong>{{ \App\Support\Persian::digits($loyalty['test_earned']) }}</strong></div>
                <div class="p-3 rounded-xl" style="background: var(--surface-2)"><span class="muted text-xs block">امتیاز واقعی مصرف‌شده</span><strong>{{ \App\Support\Persian::digits($loyalty['redeemed']) }}</strong></div>
                <div class="p-3 rounded-xl" style="background: var(--surface-2)"><span class="muted text-xs block">امتیاز آزمایشی مصرف‌شده</span><strong>{{ \App\Support\Persian::digits($loyalty['test_redeemed']) }}</strong></div>
                <div class="p-3 rounded-xl" style="background: var(--surface-2)"><span class="muted text-xs block">امتیاز واقعی برگشت‌خورده</span><strong>{{ \App\Support\Persian::digits($loyalty['reversed']) }}</strong></div>
                <div class="p-3 rounded-xl" style="background: var(--surface-2)"><span class="muted text-xs block">امتیاز منقضی‌شده</span><strong>{{ \App\Support\Persian::digits($loyalty['expired']) }}</strong></div>
            </div>
            <p class="text-xs muted mt-3">معرفی‌ها: {{ \App\Support\Persian::digits($loyalty['referrals']) }} · پاداش‌داده‌شده: {{ \App\Support\Persian::digits($loyalty['referrals_rewarded']) }}</p>
        </section>
    </div>
</div>
