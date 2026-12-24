<div class="container-eli py-10">
    <div class="max-w-xl mx-auto">
        <h1 class="section-title mb-2">پیگیری سفارش</h1>
        <p class="muted text-sm mb-6">شماره سفارش و شماره موبایل ثبت‌شده را وارد کنید.</p>

        <form method="POST" action="{{ route('track.lookup') }}" class="panel space-y-4">
            @csrf
            <div>
                <label for="track-number" class="label">شماره سفارش</label>
                <input id="track-number" type="text" name="order_number" value="{{ old('order_number', $order?->order_number) }}" class="input ltr-num" dir="ltr" placeholder="EG241201123456" required>
                @error('order_number') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="track-mobile" class="label">شماره موبایل</label>
                <input id="track-mobile" type="tel" name="mobile" value="{{ old('mobile') }}" class="input ltr-num" dir="ltr" placeholder="09123456789" required>
                @error('mobile') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="btn btn-primary btn-block">مشاهده وضعیت سفارش</button>
        </form>

        @if ($order)
            <div class="panel mt-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-semibold">سفارش <bdi class="ltr-num">{{ $order->order_number }}</bdi></h2>
                    <span class="badge badge-soft">{{ $order->statusLabel() }}</span>
                </div>
                @if ($order->tracking_code)
                    <p class="text-sm mb-3">کد رهگیری مرسوله: <bdi class="ltr-num font-semibold">{{ $order->tracking_code }}</bdi></p>
                @endif
                <ol class="space-y-3 border-s-2 ps-4" style="border-color: var(--line)">
                    @foreach ($order->events as $event)
                        <li class="relative">
                            <span class="absolute -start-[21px] top-1.5 w-3 h-3 rounded-full" style="background: var(--accent)"></span>
                            <div class="text-sm font-medium">{{ \App\Models\Order::STATUSES[$event->to_status] ?? $event->to_status }}</div>
                            @if ($event->note)<div class="text-xs muted">{{ $event->note }}</div>@endif
                            <div class="text-[11px] muted">{{ jalali($event->created_at, true) }}</div>
                        </li>
                    @endforeach
                </ol>
            </div>
        @endif
    </div>
</div>
