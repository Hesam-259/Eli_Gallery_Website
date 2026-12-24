<div class="space-y-6">
    @if ($selected)
        <section class="panel space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-lg">سفارش <bdi class="ltr-num">{{ $selected->order_number }}</bdi></h2>
                    <p class="text-xs muted mt-1">{{ jalali($selected->created_at, true) }} · {{ $selected->user?->displayName() }} · <bdi class="ltr-num">{{ \App\Support\Persian::digits($selected->user?->mobile) }}</bdi></p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <span class="badge badge-accent">{{ $selected->statusLabel() }}</span>
                    @if ($selected->isTest())<span class="badge badge-warning">تراکنش آزمایشی</span>@endif
                    <a href="{{ route('admin.orders.invoice', $selected) }}" target="_blank" class="btn btn-sm btn-soft">چاپ فاکتور</a>
                    <button type="button" class="btn btn-sm btn-ghost" wire:click="closeOrder">بستن</button>
                </div>
            </div>

            <div class="grid gap-5 lg:grid-cols-3">
                <div class="lg:col-span-2 space-y-5">
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>محصول</th><th>تنوع / SKU</th><th>تعداد</th><th>قیمت واحد</th><th>جمع</th></tr></thead>
                            <tbody>
                                @foreach ($selected->items as $item)
                                    <tr>
                                        <td>{{ $item->product_name }}</td>
                                        <td class="text-xs muted">{{ trim(($item->color ?? '').' / '.($item->size ?? ''), ' /') }} <bdi class="ltr-num">{{ $item->sku }}</bdi></td>
                                        <td class="ltr-num">{{ \App\Support\Persian::digits($item->quantity) }}</td>
                                        <td>{{ toman($item->unit_price) }}</td>
                                        <td>{{ toman($item->line_total) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2 text-sm">
                        <div class="p-3 rounded-xl" style="background: var(--surface-2)">
                            <strong>جمع‌بندی مالی</strong>
                            <div class="mt-2 space-y-1">
                                <div class="flex justify-between"><span class="muted">اقلام</span><span>{{ toman($selected->subtotal) }}</span></div>
                                <div class="flex justify-between"><span class="muted">تخفیف ({{ $selected->coupon_code ?: '—' }})</span><span>{{ toman($selected->discount_total) }}</span></div>
                                <div class="flex justify-between"><span class="muted">امتیاز ({{ \App\Support\Persian::digits($selected->loyalty_points_redeemed) }})</span><span>{{ toman($selected->loyalty_discount) }}</span></div>
                                <div class="flex justify-between"><span class="muted">کارت هدیه</span><span>{{ toman($selected->gift_card_amount) }}</span></div>
                                <div class="flex justify-between"><span class="muted">ارسال</span><span>{{ toman($selected->shipping_cost) }}</span></div>
                                <div class="flex justify-between font-bold"><span>کل</span><span>{{ toman($selected->total) }}</span></div>
                            </div>
                        </div>
                        <div class="p-3 rounded-xl text-sm leading-8" style="background: var(--surface-2)">
                            <strong>نشانی ارسال</strong>
                            @php $a = $selected->address_snapshot ?? []; @endphp
                            <p>{{ $a['receiver_name'] ?? '' }} — <bdi class="ltr-num">{{ \App\Support\Persian::digits($a['receiver_mobile'] ?? '') }}</bdi></p>
                            <p class="muted">{{ $a['province'] ?? '' }}، {{ $a['city'] ?? '' }}، {{ $a['address'] ?? '' }} @if(! empty($a['plate']))پلاک {{ $a['plate'] }}@endif @if(! empty($a['unit']))واحد {{ $a['unit'] }}@endif</p>
                            @if ($selected->customer_note)<p class="muted">یادداشت مشتری: {{ $selected->customer_note }}</p>@endif
                            <p class="muted">روش ارسال: {{ $selected->shipping_method_name }} ({{ $selected->shipping_eta }})</p>
                        </div>
                    </div>

                    <div>
                        <h3 class="font-semibold mb-2">تاریخچه رویدادها</h3>
                        <ol class="space-y-2 border-s-2 ps-4 text-sm" style="border-color: var(--line)">
                            @foreach ($selected->events as $event)
                                <li class="relative">
                                    <span class="absolute -start-[21px] top-2 w-3 h-3 rounded-full" style="background: var(--accent)"></span>
                                    <strong>{{ \App\Models\Order::STATUSES[$event->to_status] ?? $event->to_status }}</strong> — <span class="text-xs muted">{{ $event->actor_type === 'admin' ? 'مدیر' : ($event->actor_type === 'customer' ? 'مشتری' : 'سیستم') }} · {{ jalali($event->created_at, true) }}</span>
                                    @if ($event->note)<div class="text-xs muted">{{ $event->note }}</div>@endif
                                </li>
                            @endforeach
                        </ol>
                    </div>

                    @if ($selected->returnRequests->isNotEmpty())
                        <div>
                            <h3 class="font-semibold mb-2">درخواست‌های مرجوعی</h3>
                            @error('return') <p class="error-text mb-2">{{ $message }}</p> @enderror
                            @foreach ($selected->returnRequests as $ret)
                                <div class="p-3 rounded-xl mb-2 text-sm" style="background: var(--surface-2)">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span>{{ $ret->reason }}</span>
                                        <span class="badge badge-soft">{{ ['pending' => 'در انتظار بررسی', 'approved' => 'تایید شده', 'rejected' => 'رد شده', 'completed' => 'تکمیل شده'][$ret->status] ?? $ret->status }}</span>
                                    </div>
                                    @if ($ret->status === 'pending')
                                        <div class="flex gap-2 mt-2">
                                            <button type="button" class="btn btn-sm btn-primary" wire:click="handleReturn({{ $ret->id }}, 'approved')">تایید</button>
                                            <button type="button" class="btn btn-sm btn-soft" wire:click="handleReturn({{ $ret->id }}, 'rejected')">رد</button>
                                        </div>
                                    @elseif ($ret->status === 'approved')
                                        <button type="button" class="btn btn-sm btn-primary mt-2" wire:click="handleReturn({{ $ret->id }}, 'completed')">کالا دریافت شد</button>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="space-y-5">
                    <div class="p-4 rounded-xl space-y-3" style="background: var(--surface-2)">
                        <h3 class="font-semibold">تغییر وضعیت</h3>
                        @if (count($allowedTransitions))
                            <select class="select !min-h-[42px]" wire:model="newStatus" aria-label="وضعیت جدید">
                                <option value="">انتخاب کنید...</option>
                                @foreach ($allowedTransitions as $to)
                                    <option value="{{ $to }}">{{ \App\Models\Order::STATUSES[$to] ?? $to }}</option>
                                @endforeach
                            </select>
                            @error('newStatus') <p class="error-text">{{ $message }}</p> @enderror
                            <input type="text" class="input !min-h-[42px]" placeholder="یادداشت (برای مشتری نمایش داده می‌شود)" wire:model="note">
                            <input type="text" class="input !min-h-[42px] ltr-num" dir="ltr" placeholder="کد رهگیری (برای وضعیت ارسال لازم است)" wire:model="trackingCode">
                            <button type="button" class="btn btn-primary btn-sm btn-block" wire:click="changeStatus">اعمال وضعیت جدید</button>
                        @else
                            <p class="text-xs muted">برای وضعیت فعلی امکان تغییر وجود ندارد.</p>
                        @endif
                    </div>

                    <div class="p-4 rounded-xl space-y-2" style="background: var(--surface-2)">
                        <h3 class="font-semibold">اطلاعات ارسال</h3>
                        <p class="text-xs muted">کد رهگیری فعلی: <bdi class="ltr-num">{{ $selected->tracking_code ?: '—' }}</bdi></p>
                        <button type="button" class="btn btn-soft btn-sm" wire:click="updateShipping({{ $selected->id }})">ذخیره کد رهگیری و یادداشت</button>
                    </div>

                    <div class="p-4 rounded-xl text-xs" style="background: var(--surface-2)">
                        <h3 class="font-semibold text-sm mb-2">تراکنش‌های پرداخت</h3>
                        @forelse ($selected->paymentAttempts as $attempt)
                            <div class="flex items-center justify-between py-1 border-b" style="border-color: var(--line)">
                                <bdi class="ltr-num">{{ $attempt->reference }}</bdi>
                                <span class="badge {{ $attempt->status === 'success' ? 'badge-success' : ($attempt->status === 'pending' ? 'badge-warning' : 'badge-danger') }}">{{ $attempt->status }}</span>
                            </div>
                        @empty
                            <p class="muted">تراکنشی نیست.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </section>
    @endif

    <section class="panel">
        <div class="flex flex-wrap gap-2 mb-4">
            <input type="search" class="input !min-h-[42px] max-w-xs" placeholder="شماره سفارش، نام یا موبایل..." wire:model.live.debounce.400ms="search" aria-label="جستجوی سفارش">
            <select class="select !min-h-[42px] !w-auto" wire:model.live="status" aria-label="فیلتر وضعیت">
                <option value="">همه وضعیت‌ها</option>
                @foreach (\App\Models\Order::STATUSES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>شماره</th><th>مشتری</th><th>اقلام</th><th>مبلغ</th><th>وضعیت</th><th>پرداخت</th><th>تاریخ</th><th></th></tr></thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr wire:key="ord-{{ $order->id }}">
                            <td><bdi class="ltr-num font-semibold">{{ $order->order_number }}</bdi></td>
                            <td>{{ $order->user?->displayName() }}<div class="text-xs muted ltr-num" dir="ltr">{{ $order->user?->mobile }}</div></td>
                            <td class="ltr-num">{{ \App\Support\Persian::digits($order->items->sum('quantity')) }}</td>
                            <td>{{ toman($order->total) }}</td>
                            <td><span class="badge badge-soft">{{ $order->statusLabel() }}</span></td>
                            <td>@if($order->isPaid())<span class="badge badge-success">پرداخت‌شده</span>@else<span class="badge">پرداخت‌نشده</span>@endif @if($order->isTest())<span class="badge badge-warning">تست</span>@endif</td>
                            <td class="text-xs muted">{{ jalali($order->created_at) }}</td>
                            <td><button type="button" class="btn btn-sm btn-soft" wire:click="viewOrder({{ $order->id }})">مدیریت</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center muted py-6">سفارشی یافت نشد.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->onEachSide(2)->links('components.pagination') }}</div>
    </section>
</div>
