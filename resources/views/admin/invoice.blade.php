<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>فاکتور سفارش {{ $order->order_number }} | {{ setting('store_name', 'الی گالری') }}</title>
    <link rel="stylesheet" href="{{ asset('install.css') }}">
    <style>
        body { background: #fff; }
        .inv { max-width: 820px; margin: 2rem auto; padding: 0 1rem; }
        .inv h1 { font-size: 1.3rem; margin: 0; }
        .inv-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; border-bottom: 2px solid #2B161B; padding-bottom: 1rem; margin-bottom: 1.5rem; }
        .inv table { width: 100%; border-collapse: collapse; font-size: .85rem; margin-top: 1rem; }
        .inv th, .inv td { border: 1px solid #E6DACB; padding: .5rem .7rem; text-align: right; }
        .inv th { background: #FAF6F0; }
        .inv .totals { margin-top: 1rem; width: 100%; max-width: 320px; margin-inline-start: auto; font-size: .88rem; }
        .inv .totals div { display: flex; justify-content: space-between; padding: .3rem 0; }
        .inv .totals .grand { font-weight: 700; border-top: 2px solid #2B161B; margin-top: .3rem; padding-top: .5rem; }
        .ltr { direction: ltr; unicode-bidi: isolate; }
        @media print { .no-print { display: none; } body { background: #fff; } }
    </style>
</head>
<body>
<div class="inv">
    <div class="inv-head">
        <div>
            <h1>{{ setting('store_name', 'الی گالری') }}</h1>
            <div style="font-size:.8rem;color:#7c6e63">{{ setting('support_phone') }} · {{ setting('support_email') }}</div>
        </div>
        <div style="text-align:left;font-size:.85rem">
            <div>فاکتور سفارش</div>
            <div class="ltr"><strong>{{ $order->order_number }}</strong></div>
            <div>{{ jalali($order->created_at, true) }}</div>
            @if ($order->is_test_transaction)<div style="color:#A56A1B">تراکنش آزمایشی — بدون پرداخت واقعی</div>@endif
        </div>
    </div>

    <div style="display:flex;justify-content:space-between;gap:1rem;font-size:.85rem;flex-wrap:wrap">
        <div>
            <strong>مشتری</strong><br>
            {{ $order->user?->displayName() }}<br>
            <span class="ltr">{{ \App\Support\Persian::digits($order->user?->mobile) }}</span>
        </div>
        <div>
            <strong>نشانی ارسال</strong><br>
            @php $a = $order->address_snapshot ?? []; @endphp
            {{ $a['receiver_name'] ?? '' }} — <span class="ltr">{{ \App\Support\Persian::digits($a['receiver_mobile'] ?? '') }}</span><br>
            {{ $a['province'] ?? '' }}، {{ $a['city'] ?? '' }}، {{ $a['address'] ?? '' }}
        </div>
        <div>
            <strong>وضعیت</strong><br>{{ $order->statusLabel() }}<br>
            <strong>ارسال:</strong> {{ $order->shipping_method_name }}
        </div>
    </div>

    <table>
        <thead><tr><th>#</th><th>محصول</th><th>تنوع</th><th>SKU</th><th>تعداد</th><th>قیمت واحد</th><th>جمع</th></tr></thead>
        <tbody>
            @foreach ($order->items as $i => $item)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $item->product_name }}</td>
                    <td>{{ trim(($item->color ?? '').' / '.($item->size ?? ''), ' /') }}</td>
                    <td class="ltr">{{ $item->sku }}</td>
                    <td>{{ $item->quantity }}</td>
                    <td>{{ number_format($item->unit_price) }}</td>
                    <td>{{ number_format($item->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="totals">
        <div><span>جمع اقلام</span><span>{{ number_format($order->subtotal) }} تومان</span></div>
        @if ($order->discount_total > 0)<div><span>تخفیف</span><span>− {{ number_format($order->discount_total) }}</span></div>@endif
        @if ($order->loyalty_discount > 0)<div><span>امتیاز استفاده‌شده</span><span>− {{ number_format($order->loyalty_discount) }}</span></div>@endif
        @if ($order->gift_card_amount > 0)<div><span>کارت هدیه</span><span>− {{ number_format($order->gift_card_amount) }}</span></div>@endif
        <div><span>هزینه ارسال</span><span>{{ number_format($order->shipping_cost) }}</span></div>
        <div class="grand"><span>مبلغ کل</span><span>{{ number_format($order->total) }} تومان</span></div>
    </div>

    <p style="margin-top:2rem;font-size:.75rem;color:#7c6e63">این فاکتور توسط سامانه الی گالری صادر شده است. برای استعلام وضعیت از کد سفارش استفاده کنید.</p>
    <button type="button" class="btn no-print" onclick="window.print()">چاپ فاکتور</button>
</div>
</body>
</html>
