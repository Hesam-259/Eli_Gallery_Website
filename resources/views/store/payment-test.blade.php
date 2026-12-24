<div class="container-eli py-10">
    <div class="max-w-xl mx-auto">
        <div class="p-4 rounded-2xl text-sm leading-8 mb-6" style="background: color-mix(in srgb, var(--warning) 14%, transparent); border: 1px dashed var(--warning)">
            <strong>درگاه آزمایشی الی گالری:</strong> این صفحه شبیه‌سازی پرداخت است. هیچ اتصالی به درگاه بانکی واقعی وجود ندارد و هیچ مبلغی از حساب شما برداشت نمی‌شود. تراکنش با برچسب «آزمایشی» ثبت می‌شود.
        </div>

        <div class="panel">
            <div class="flex items-center justify-between gap-3 mb-6">
                <div>
                    <span class="eyebrow">پرداخت آزمایشی</span>
                    <h1 class="text-xl font-bold mt-2">سفارش <bdi class="ltr-num">{{ $order->order_number }}</bdi></h1>
                </div>
                <span class="badge badge-warning">محیط تست</span>
            </div>

            <div class="space-y-3 text-sm leading-8 mb-6">
                <div class="flex justify-between"><span class="muted">مبلغ قابل پرداخت</span><span class="font-bold text-lg">{{ toman($attempt->amount) }}</span></div>
                <div class="flex justify-between"><span class="muted">کد مرجع آزمایشی</span><bdi class="ltr-num">{{ $attempt->reference }}</bdi></div>
                <div class="flex justify-between"><span class="muted">وضعیت فعلی</span><span>{{ ['pending' => 'در انتظار تصمیم شما', 'success' => 'موفق', 'failed' => 'ناموفق', 'cancelled' => 'لغو شده', 'expired' => 'منقضی شده'][$attempt->status] ?? $attempt->status }}</span></div>
            </div>

            @if (session('error'))
                <div class="p-3 rounded-xl mb-4 text-sm" style="background: color-mix(in srgb, var(--danger) 12%, transparent); color: var(--danger)">{{ session('error') }}</div>
            @endif

            @if ($attempt->status === 'pending')
                <p class="text-sm muted mb-4">برای شبیه‌سازی، یکی از نتیجه‌های زیر را انتخاب کنید:</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <form method="POST" action="{{ route('payment.callback', $attempt->reference) }}">
                        @csrf
                        <input type="hidden" name="outcome" value="success">
                        <button type="submit" class="btn btn-primary btn-block">پرداخت موفق (آزمایشی)</button>
                    </form>
                    <form method="POST" action="{{ route('payment.callback', $attempt->reference) }}">
                        @csrf
                        <input type="hidden" name="outcome" value="failed">
                        <button type="submit" class="btn btn-outline btn-block">پرداخت ناموفق</button>
                    </form>
                    <form method="POST" action="{{ route('payment.callback', $attempt->reference) }}">
                        @csrf
                        <input type="hidden" name="outcome" value="cancelled">
                        <button type="submit" class="btn btn-soft btn-block">انصراف از پرداخت</button>
                    </form>
                    <form method="POST" action="{{ route('payment.callback', $attempt->reference) }}">
                        @csrf
                        <input type="hidden" name="outcome" value="expired">
                        <button type="submit" class="btn btn-soft btn-block">شبیه‌سازی انقضای مهلت</button>
                    </form>
                </div>
            @else
                <a href="{{ route('payment.result', $order) }}" class="btn btn-primary btn-block">مشاهده نتیجه سفارش</a>
            @endif

            <div class="mt-5 text-center">
                <a href="{{ route('account.orders.show', $order) }}" class="text-sm text-accent">بازگشت به جزئیات سفارش</a>
            </div>
        </div>
    </div>
</div>
