<div class="container-eli py-10">
    <div class="max-w-xl mx-auto panel text-center">
        @if ($order->isPaid())
            <span class="w-16 h-16 rounded-full grid place-items-center mx-auto mb-4" style="background: color-mix(in srgb, var(--success) 16%, transparent)"><x-icon name="check" class="w-8 h-8 text-success" /></span>
            <h1 class="text-xl font-bold">سفارش شما ثبت شد</h1>
            <p class="muted text-sm mt-2 leading-8">پرداخت آزمایشی سفارش <bdi class="ltr-num">{{ $order->order_number }}</bdi> با موفقیت ثبت شد. این تراکنش آزمایشی است و هیچ پول واقعی جابه‌جا نشده است.</p>
        @else
            <span class="w-16 h-16 rounded-full grid place-items-center mx-auto mb-4" style="background: color-mix(in srgb, var(--warning) 16%, transparent)"><x-icon name="clock" class="w-8 h-8 text-warning" /></span>
            <h1 class="text-xl font-bold">در انتظار پرداخت</h1>
            <p class="muted text-sm mt-2 leading-8">سفارش <bdi class="ltr-num">{{ $order->order_number }}</bdi> ثبت شده اما پرداخت آن هنوز کامل نشده است.</p>
        @endif

        <div class="mt-6 text-sm text-start space-y-2 p-4 rounded-2xl" style="background: var(--surface-2)">
            <div class="flex justify-between"><span class="muted">مبلغ سفارش</span><span class="font-semibold">{{ toman($order->total) }}</span></div>
            <div class="flex justify-between"><span class="muted">وضعیت</span><span>{{ $order->statusLabel() }}</span></div>
            <div class="flex justify-between"><span class="muted">روش ارسال</span><span>{{ $order->shipping_method_name }}</span></div>
        </div>

        <div class="flex flex-wrap gap-3 justify-center mt-6">
            <a href="{{ route('account.orders.show', $order) }}" class="btn btn-primary">پیگیری سفارش</a>
            <a href="{{ route('products.index') }}" class="btn btn-ghost">ادامه خرید</a>
        </div>
    </div>
</div>
