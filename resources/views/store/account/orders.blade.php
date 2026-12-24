@component('layouts.store', ['title' => 'سفارش‌های من | '.setting('store_name', 'الی گالری')])
    <div class="container-eli py-10">
        <h1 class="section-title mb-6">سفارش‌های من</h1>
        @include('store.account._nav')

        @if ($orders->isEmpty())
            <div class="panel text-center py-14">
                <p class="muted">هنوز سفارشی ثبت نکرده‌اید.</p>
                <a href="{{ route('products.index') }}" class="btn btn-primary mt-4">مشاهده محصولات</a>
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>شماره سفارش</th><th>تاریخ</th><th>مبلغ</th><th>وضعیت</th><th>پرداخت</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td><bdi class="ltr-num font-semibold">{{ $order->order_number }}</bdi></td>
                                <td>{{ jalali($order->created_at) }}</td>
                                <td>{{ toman($order->total) }}</td>
                                <td><span class="badge badge-soft">{{ $order->statusLabel() }}</span></td>
                                <td>@if($order->isPaid())<span class="badge badge-success">پرداخت‌شده (آزمایشی)</span>@else<span class="badge">پرداخت نشده</span>@endif</td>
                                <td><a href="{{ route('account.orders.show', $order) }}" class="btn btn-sm btn-soft">جزئیات</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-6">{{ $orders->onEachSide(2)->links('components.pagination-links') }}</div>
        @endif
    </div>
@endcomponent
