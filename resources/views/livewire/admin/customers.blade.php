<div class="space-y-6">
    @if ($selected)
        <section class="panel space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-lg">{{ $selected->displayName() }}</h2>
                    <p class="text-xs muted mt-1"><bdi class="ltr-num">{{ \App\Support\Persian::digits($selected->mobile) }}</bdi> · {{ $selected->email ?: 'بدون ایمیل' }} · عضویت {{ jalali($selected->created_at) }}</p>
                </div>
                <div class="flex flex-wrap gap-2 items-center">
                    @if ($selected->mobile_verified_at)<span class="badge badge-success">موبایل تاییدشده</span>@else<span class="badge badge-warning">تاییدنشده</span>@endif
                    @if ($selected->is_active)<span class="badge badge-soft">فعال</span>@else<span class="badge badge-danger">غیرفعال</span>@endif
                    <button type="button" class="btn btn-sm btn-soft" wire:click="toggleActive" wire:confirm="وضعیت حساب تغییر کند؟">فعال/غیرفعال</button>
                    <button type="button" class="btn btn-sm btn-soft" wire:click="revokeSessions" wire:confirm="همه نشست‌های این مشتری بسته شود؟">ابطال نشست‌ها</button>
                    <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('selectedId', null)">بستن</button>
                </div>
            </div>

            <div class="grid gap-5 lg:grid-cols-3">
                <div class="p-4 rounded-xl text-sm" style="background: var(--surface-2)">
                    <h3 class="font-semibold mb-2">اطلاعات پروفایل</h3>
                    <p>نام: {{ trim(($selected->profile?->first_name ?? '').' '.($selected->profile?->last_name ?? '')) ?: '—' }}</p>
                    <p>کد ملی: <bdi class="ltr-num">{{ $selected->profile?->national_code ?: '—' }}</bdi></p>
                    <p>تاریخ تولد: {{ $selected->profile?->birth_date ? jalali($selected->profile->birth_date) : '—' }}</p>
                    <p>کد معرف: <bdi class="ltr-num">{{ $selected->profile?->referral_code }}</bdi></p>
                </div>
                <div class="p-4 rounded-xl text-sm" style="background: var(--surface-2)">
                    <h3 class="font-semibold mb-2">باشگاه مشتریان</h3>
                    <p>امتیاز قابل استفاده: <strong>{{ \App\Support\Persian::digits($balance) }}</strong></p>
                    <p>سطح: {{ $selected->loyaltyAccount?->tier_slug ?? 'standard' }} · مجموع: {{ \App\Support\Persian::digits($selected->loyaltyAccount?->lifetime_points ?? 0) }}</p>
                    <div class="grid grid-cols-2 gap-2 mt-3">
                        <input type="number" class="input !min-h-[40px] text-xs ltr-num" placeholder="مثلا 100 یا -50" wire:model="points" aria-label="مقدار امتیاز">
                        <input type="text" class="input !min-h-[40px] text-xs" placeholder="دلیل تغییر *" wire:model="pointsReason" aria-label="دلیل تغییر امتیاز">
                    </div>
                    @error('points') <p class="error-text">{{ $message }}</p> @enderror
                    @error('pointsReason') <p class="error-text">{{ $message }}</p> @enderror
                    <button type="button" class="btn btn-sm btn-primary mt-2" wire:click="adjustPoints">ثبت تعدیل امتیاز</button>
                </div>
                <div class="p-4 rounded-xl text-sm" style="background: var(--surface-2)">
                    <h3 class="font-semibold mb-2">نشانی‌ها ({{ $selected->addresses->count() }})</h3>
                    @forelse ($selected->addresses as $addr)
                        <p class="text-xs leading-7 pb-1">{{ $addr->title }}: {{ $addr->province }}، {{ $addr->city }}، {{ $addr->address }}</p>
                    @empty
                        <p class="text-xs muted">نشانی ثبت نشده است.</p>
                    @endforelse
                </div>
            </div>

            <div>
                <h3 class="font-semibold mb-2">آخرین سفارش‌ها</h3>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>شماره</th><th>مبلغ</th><th>وضعیت</th><th>تاریخ</th></tr></thead>
                        <tbody>
                            @forelse ($selected->orders as $order)
                                <tr><td><bdi class="ltr-num">{{ $order->order_number }}</bdi></td><td>{{ toman($order->total) }}</td><td><span class="badge badge-soft">{{ $order->statusLabel() }}</span></td><td class="text-xs muted">{{ jalali($order->created_at) }}</td></tr>
                            @empty
                                <tr><td colspan="4" class="text-center muted py-4">سفارشی ندارد.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif

    <section class="panel">
        <input type="search" class="input !min-h-[42px] max-w-xs mb-4" placeholder="جستجو نام، موبایل یا ایمیل..." wire:model.live.debounce.400ms="search" aria-label="جستجوی مشتری">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>مشتری</th><th>موبایل</th><th>سفارش‌ها</th><th>وضعیت</th><th>عضویت</th><th></th></tr></thead>
                <tbody>
                    @forelse ($customers as $customer)
                        <tr wire:key="cust-{{ $customer->id }}">
                            <td class="font-medium">{{ $customer->displayName() }}</td>
                            <td><bdi class="ltr-num">{{ \App\Support\Persian::digits($customer->mobile) }}</bdi> @if($customer->mobile_verified_at)<span class="badge badge-success">تایید</span>@endif</td>
                            <td class="ltr-num">{{ \App\Support\Persian::digits($customer->orders_count) }}</td>
                            <td>@if($customer->is_active)<span class="badge badge-soft">فعال</span>@else<span class="badge badge-danger">غیرفعال</span>@endif</td>
                            <td class="text-xs muted">{{ jalali($customer->created_at) }}</td>
                            <td><button type="button" class="btn btn-sm btn-soft" wire:click="select({{ $customer->id }})">جزئیات</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center muted py-6">مشتری یافت نشد.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $customers->onEachSide(2)->links('components.pagination') }}</div>
    </section>
</div>
