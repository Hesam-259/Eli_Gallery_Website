@component('layouts.store', ['title' => 'سفارش '.$order->order_number.' | '.setting('store_name', 'الی گالری')])
    <div class="container-eli py-10">
        <nav class="text-xs muted flex items-center gap-2 mb-4" aria-label="مسیر صفحه">
            <a href="{{ route('account.dashboard') }}" class="hover:text-accent">حساب کاربری</a><span>/</span>
            <a href="{{ route('account.orders.index') }}" class="hover:text-accent">سفارش‌ها</a><span>/</span>
            <span style="color: var(--ink)">{{ $order->order_number }}</span>
        </nav>
        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <div>
                <h1 class="section-title">سفارش <bdi class="ltr-num">{{ $order->order_number }}</bdi></h1>
                <p class="muted text-sm mt-1">ثبت شده در {{ jalali($order->created_at, true) }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <span class="badge badge-soft">{{ $order->statusLabel() }}</span>
                @if ($order->isTest())<span class="badge badge-warning">تراکنش آزمایشی</span>@endif
            </div>
        </div>

        @if (session('status'))<div class="p-3 rounded-xl mb-4 text-sm" style="background: color-mix(in srgb, var(--success) 12%, transparent); color: var(--success)">{{ session('status') }}</div>@endif
        @if (session('error'))<div class="p-3 rounded-xl mb-4 text-sm" style="background: color-mix(in srgb, var(--danger) 12%, transparent); color: var(--danger)">{{ session('error') }}</div>@endif

        @if ($order->status === 'awaiting_payment')
            @php $pending = $order->paymentAttempts->firstWhere('status', 'pending'); @endphp
            @if ($pending)
                <div class="panel mb-6 flex flex-wrap items-center justify-between gap-4" style="background: var(--surface-2)">
                    <p class="text-sm">این سفارش در انتظار پرداخت آزمایشی است. مهلت رزرو موجودی ۳۰ دقیقه است.</p>
                    <a href="{{ route('payment.test', $pending->reference) }}" class="btn btn-primary btn-sm">ادامه پرداخت آزمایشی</a>
                </div>
            @endif
        @endif

        <div class="grid gap-6 lg:grid-cols-[1fr_340px]">
            <div class="space-y-6">
                <section class="panel">
                    <h2 class="font-semibold mb-4">اقلام سفارش</h2>
                    <div class="space-y-4">
                        @foreach ($order->items as $item)
                            <div class="flex items-center gap-3">
                                <span class="w-16 h-20 rounded-xl overflow-hidden shrink-0" style="background: var(--surface-2)">
                                    @if ($item->product)<img src="{{ media_url($item->image) }}" alt="{{ $item->product_name }}" class="w-full h-full object-cover" loading="lazy">@endif
                                </span>
                                <span class="flex-1 min-w-0">
                                    @if ($item->slug)<a href="{{ route('product.show', $item->slug) }}" class="font-medium text-sm hover:text-accent">{{ $item->product_name }}</a>@else<span class="font-medium text-sm">{{ $item->product_name }}</span>@endif
                                    <span class="block text-xs muted mt-0.5">{{ trim(($item->color ?? '').' / '.($item->size ?? ''), ' /') }} @if ($item->sku)· <bdi class="ltr-num">{{ $item->sku }}</bdi>@endif</span>
                                    <span class="block text-xs muted">{{ \App\Support\Persian::digits($item->quantity) }} × {{ toman($item->unit_price) }}</span>
                                </span>
                                <span class="font-semibold text-sm">{{ toman($item->line_total) }}</span>
                            </div>
                        @endforeach
                    </div>
                    <hr class="divider my-5">
                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between"><span class="muted">جمع اقلام</span><span>{{ toman($order->subtotal) }}</span></div>
                        @if ($order->discount_total > 0)<div class="flex justify-between"><span class="muted">تخفیف</span><span class="text-success">− {{ toman($order->discount_total) }}</span></div>@endif
                        @if ($order->loyalty_discount > 0)<div class="flex justify-between"><span class="muted">امتیاز استفاده‌شده ({{ \App\Support\Persian::digits($order->loyalty_points_redeemed) }} امتیاز)</span><span class="text-success">− {{ toman($order->loyalty_discount) }}</span></div>@endif
                        @if ($order->gift_card_amount > 0)<div class="flex justify-between"><span class="muted">کارت هدیه</span><span class="text-success">− {{ toman($order->gift_card_amount) }}</span></div>@endif
                        <div class="flex justify-between"><span class="muted">ارسال ({{ $order->shipping_method_name }})</span><span>{{ $order->shipping_cost == 0 ? 'رایگان' : toman($order->shipping_cost) }}</span></div>
                        <div class="flex justify-between font-bold text-base pt-2 border-t" style="border-color: var(--line)"><span>مبلغ کل</span><span>{{ toman($order->total) }}</span></div>
                    </div>
                </section>

                <section class="panel">
                    <h2 class="font-semibold mb-4">پیگیری سفارش</h2>
                    @if ($order->tracking_code)
                        <p class="text-sm mb-3">کد رهگیری مرسوله: <bdi class="ltr-num font-semibold">{{ $order->tracking_code }}</bdi></p>
                    @endif
                    @if ($order->shipping_note)<p class="text-sm muted mb-3">یادداشت ارسال: {{ $order->shipping_note }}</p>@endif
                    <ol class="space-y-4 border-s-2 ps-4" style="border-color: var(--line)">
                        @foreach ($order->events as $event)
                            <li class="relative">
                                <span class="absolute -start-[21px] top-2 w-3 h-3 rounded-full" style="background: var(--accent)"></span>
                                <div class="text-sm font-medium">{{ \App\Models\Order::STATUSES[$event->to_status] ?? $event->to_status }}</div>
                                @if ($event->note)<div class="text-xs muted mt-0.5">{{ $event->note }}</div>@endif
                                <div class="text-[11px] muted mt-0.5">{{ jalali($event->created_at, true) }}</div>
                            </li>
                        @endforeach
                    </ol>
                </section>

                @php
                    $returnWindow = (int) setting('return_window_days', 7);
                    $latestReturn = $order->returnRequests->sortByDesc('id')->first();
                    $activeReturn = $order->returnRequests->whereIn('status', ['pending', 'approved', 'completed'])->first();
                    $returnDeadline = $order->delivered_at ? $order->delivered_at->copy()->addDays($returnWindow)->endOfDay() : null;
                    $canRequestReturn = $order->status === 'delivered' && $returnDeadline && $returnWindow > 0 && now()->lte($returnDeadline) && ! $activeReturn;
                @endphp
                @if (in_array($order->status, ['delivered', 'shipped', 'return_requested', 'returned', 'refunded'], true))
                    <section class="panel">
                        <h2 class="font-semibold mb-3">درخواست مرجوعی</h2>
                        @if ($latestReturn)
                            <p class="text-sm">وضعیت آخرین درخواست مرجوعی: <span class="badge badge-soft">{{ \App\Models\ReturnRequest::STATUSES[$latestReturn->status] ?? $latestReturn->status }}</span></p>
                            @if ($latestReturn->admin_note)<p class="text-xs muted mt-2">{{ $latestReturn->admin_note }}</p>@endif
                        @endif
                        @if ($canRequestReturn)
                            <p class="text-xs muted my-3">مهلت ثبت مرجوعی تا {{ jalali($returnDeadline, true) }} است (تا {{ \App\Support\Persian::digits($returnWindow) }} روز پس از تحویل).</p>
                            <form method="POST" action="{{ route('account.orders.return', $order) }}" class="space-y-3">
                                @csrf
                                <label for="return-reason" class="label">دلیل مرجوعی</label>
                                <textarea id="return-reason" name="reason" class="textarea" required minlength="10" maxlength="1000" placeholder="دلیل خود را بنویسید...">{{ old('reason') }}</textarea>
                                @error('reason') <p class="error-text">{{ $message }}</p> @enderror
                                <button type="submit" class="btn btn-outline btn-sm">ثبت درخواست مرجوعی</button>
                            </form>
                        @elseif ($order->status === 'shipped')
                            <p class="text-xs muted mt-2">ثبت درخواست مرجوعی فقط پس از تحویل سفارش ممکن است.</p>
                        @elseif (! $activeReturn && $order->status === 'delivered' && $returnWindow > 0 && $returnDeadline && now()->gt($returnDeadline))
                            <p class="text-xs muted mt-2">مهلت مرجوعی پس از تحویل به پایان رسیده است.</p>
                        @endif
                    </section>
                @endif
            </div>

            <aside class="space-y-4">
                <div class="panel">
                    <h2 class="font-semibold mb-3">نشانی ارسال</h2>
                    @php $a = $order->address_snapshot ?? []; @endphp
                    <div class="text-sm leading-8 muted">
                        <p class="font-medium" style="color: var(--ink)">{{ $a['receiver_name'] ?? '' }} — <bdi class="ltr-num">{{ \App\Support\Persian::digits($a['receiver_mobile'] ?? '') }}</bdi></p>
                        <p>{{ $a['province'] ?? '' }}، {{ $a['city'] ?? '' }}، {{ $a['address'] ?? '' }}</p>
                        @if (! empty($a['plate']))<p>پلاک {{ $a['plate'] }} @if(! empty($a['unit']))واحد {{ $a['unit'] }}@endif</p>@endif
                        @if (! empty($a['postal_code']))<p>کد پستی: <bdi class="ltr-num">{{ $a['postal_code'] }}</bdi></p>@endif
                    </div>
                </div>
                <div class="panel">
                    <h2 class="font-semibold mb-3">اطلاعات پرداخت</h2>
                    @forelse ($order->paymentAttempts as $attempt)
                        <div class="flex items-center justify-between text-xs py-1.5 border-b" style="border-color: var(--line)">
                            <bdi class="ltr-num">{{ $attempt->reference }}</bdi>
                            <span class="badge {{ $attempt->status === 'success' ? 'badge-success' : ($attempt->status === 'pending' ? 'badge-warning' : 'badge-danger') }}">{{ ['pending' => 'در انتظار', 'success' => 'موفق', 'failed' => 'ناموفق', 'cancelled' => 'لغو', 'expired' => 'منقضی'][$attempt->status] ?? $attempt->status }}</span>
                        </div>
                    @empty
                        <p class="text-sm muted">تراکنشی ثبت نشده است.</p>
                    @endforelse
                    @if ($order->isTest())<p class="text-[11px] muted mt-3">همه تراکنش‌های این سفارش آزمایشی هستند و در درآمد واقعی محاسبه نمی‌شوند.</p>@endif
                </div>
            </aside>
        </div>
    </div>
@endcomponent
