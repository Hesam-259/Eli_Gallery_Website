<?php

namespace App\Livewire\Admin;

use App\Models\Coupon;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Referral;
use App\Models\ReturnRequest;
use App\Models\User;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('گزارش‌ها و تحلیل فروش')]
class Reports extends Component
{
    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function mount(): void
    {
        $this->from = $this->from ?: now()->subDays(29)->toDateString();
        $this->to = $this->to ?: now()->toDateString();
    }

    public function apply(): void
    {
        $this->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ], ['to.after_or_equal' => 'تاریخ پایان باید بعد از تاریخ شروع باشد.']);
    }

    private function range(): array
    {
        try {
            $from = Carbon::parse($this->from ?: now()->subDays(29)->toDateString())->startOfDay();
            $to = Carbon::parse($this->to ?: now()->toDateString())->endOfDay();
            if ($to->lt($from)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }
        } catch (\Throwable) {
            $from = now()->subDays(29)->startOfDay();
            $to = now()->endOfDay();
        }

        return [$from, $to];
    }

    /**
     * Single reporting definition used by both the dashboard and CSV exports.
     *
     * Real paid sales: is_test_transaction=false + payment_status=paid and not
     * refunded/cancelled. Test sales are reported in separate test fields only.
     */
    private function reportData(): array
    {
        [$from, $to] = $this->range();
        $ordersBase = Order::whereBetween('created_at', [$from, $to]);

        $realPaid = fn ($q) => $q->whereBetween('created_at', [$from, $to])
            ->where('is_test_transaction', false)
            ->where('payment_status', 'paid')
            ->whereNotIn('status', ['refunded', 'cancelled']);
        $testPaid = fn ($q) => $q->whereBetween('created_at', [$from, $to])
            ->where('is_test_transaction', true)
            ->where('payment_status', 'paid_test')
            ->whereNotIn('status', ['refunded', 'cancelled']);

        $summary = [
            'orders' => (clone $ordersBase)->count(),
            'real_orders' => (clone $ordersBase)->where('is_test_transaction', false)->count(),
            'test_orders' => (clone $ordersBase)->where('is_test_transaction', true)->count(),
            'real_paid_orders' => Order::where($realPaid)->count(),
            'test_paid_orders' => Order::where($testPaid)->count(),
            'paid_orders' => Order::where($realPaid)->count(),
            'real_revenue' => (int) Order::where($realPaid)->sum('total'),
            'test_revenue' => (int) Order::where($testPaid)->sum('total'),
            'real_discounts' => (int) Order::where($realPaid)->sum('discount_total'),
            'test_discounts' => (int) Order::where($testPaid)->sum('discount_total'),
            'real_refunds' => (int) (clone $ordersBase)->where('is_test_transaction', false)->where('payment_status', 'refunded')->sum('total'),
            'test_refunds' => (int) (clone $ordersBase)->where('is_test_transaction', true)->where('payment_status', 'refunded')->sum('total'),
            'cancelled_real' => (clone $ordersBase)->where('status', 'cancelled')->where('is_test_transaction', false)->count(),
            'cancelled_test' => (clone $ordersBase)->where('status', 'cancelled')->where('is_test_transaction', true)->count(),
            'cancelled' => (clone $ordersBase)->where('status', 'cancelled')->count(),
            'returns_real' => ReturnRequest::whereBetween('created_at', [$from, $to])->whereHas('order', fn ($q) => $q->where('is_test_transaction', false))->count(),
            'returns_test' => ReturnRequest::whereBetween('created_at', [$from, $to])->whereHas('order', fn ($q) => $q->where('is_test_transaction', true))->count(),
            'returns' => ReturnRequest::whereBetween('created_at', [$from, $to])->count(),
            'new_customers' => User::where('is_admin', false)->whereBetween('created_at', [$from, $to])->count(),
        ];

        $statusRows = (clone $ordersBase)->selectRaw('status,
                SUM(CASE WHEN is_test_transaction = 0 THEN 1 ELSE 0 END) as real_count,
                SUM(CASE WHEN is_test_transaction = 1 THEN 1 ELSE 0 END) as test_count,
                SUM(CASE WHEN is_test_transaction = 0 THEN total ELSE 0 END) as real_total,
                SUM(CASE WHEN is_test_transaction = 1 THEN total ELSE 0 END) as test_total,
                count(*) as c')->groupBy('status')->get();

        $shippingRows = (clone $ordersBase)->selectRaw('shipping_method_name,
                SUM(CASE WHEN is_test_transaction = 0 THEN 1 ELSE 0 END) as real_count,
                SUM(CASE WHEN is_test_transaction = 1 THEN 1 ELSE 0 END) as test_count,
                SUM(CASE WHEN is_test_transaction = 0 THEN shipping_cost ELSE 0 END) as real_cost,
                SUM(CASE WHEN is_test_transaction = 1 THEN shipping_cost ELSE 0 END) as test_cost,
                count(*) as c')->groupBy('shipping_method_name')->get();

        // Product quantities/revenue are split into real and test columns.
        $realItems = OrderItem::whereHas('order', $realPaid)
            ->selectRaw('product_id, product_name, SUM(quantity) as qty, SUM(line_total) as revenue')
            ->groupBy('product_id', 'product_name')->get();
        $testItems = OrderItem::whereHas('order', $testPaid)
            ->selectRaw('product_id, product_name, SUM(quantity) as qty, SUM(line_total) as revenue')
            ->groupBy('product_id', 'product_name')->get();

        $productMetrics = [];
        foreach ($realItems as $row) {
            $key = $row->product_id ?: 'n:'.$row->product_name;
            $productMetrics[$key] = [
                'product_id' => $row->product_id, 'product_name' => $row->product_name,
                'real_qty' => (int) $row->qty, 'real_revenue' => (int) $row->revenue,
                'test_qty' => 0, 'test_revenue' => 0,
            ];
        }
        foreach ($testItems as $row) {
            $key = $row->product_id ?: 'n:'.$row->product_name;
            if (! isset($productMetrics[$key])) {
                $productMetrics[$key] = [
                    'product_id' => $row->product_id, 'product_name' => $row->product_name,
                    'real_qty' => 0, 'real_revenue' => 0, 'test_qty' => 0, 'test_revenue' => 0,
                ];
            }
            $productMetrics[$key]['test_qty'] += (int) $row->qty;
            $productMetrics[$key]['test_revenue'] += (int) $row->revenue;
        }
        usort($productMetrics, fn ($a, $b) => [$b['real_qty'], $b['real_revenue'], $b['test_qty']] <=> [$a['real_qty'], $a['real_revenue'], $a['test_qty']]);
        $topProducts = collect(array_slice($productMetrics, 0, 10))->map(fn ($r) => (object) $r);

        $products = Product::with('variants')->orderBy('id')->get()->map(function ($p) use ($productMetrics) {
            $metric = collect($productMetrics)->firstWhere('product_id', $p->id);

            return [
                'name' => $p->name,
                'stock_available' => $p->variants->sum(fn ($v) => $v->availableQuantity()),
                'price' => $p->price,
                'real_sold' => (int) ($metric['real_qty'] ?? 0),
                'real_revenue' => (int) ($metric['real_revenue'] ?? 0),
                'test_sold' => (int) ($metric['test_qty'] ?? 0),
                'test_revenue' => (int) ($metric['test_revenue'] ?? 0),
                'status' => $p->is_active ? 'فعال' : 'غیرفعال',
            ];
        });

        $realUsage = fn ($q) => $q->whereBetween('used_at', [$from, $to])->where('is_test', false);
        $testUsage = fn ($q) => $q->whereBetween('used_at', [$from, $to])->where('is_test', true);
        $couponPerf = Coupon::query()
            ->withCount(['usages as real_usages_count' => $realUsage])
            ->withCount(['usages as test_usages_count' => $testUsage])
            ->withSum(['usages as real_usages_sum_amount' => $realUsage], 'amount')
            ->withSum(['usages as test_usages_sum_amount' => $testUsage], 'amount')
            ->orderByDesc('real_usages_count')->orderByDesc('test_usages_count')->limit(10)->get();

        $loyaltyBase = fn () => LoyaltyTransaction::whereBetween('created_at', [$from, $to]);
        $loyalty = [
            'earned' => (int) $loyaltyBase()->where('type', 'earn')->where('is_test', false)->sum('points'),
            'test_earned' => (int) $loyaltyBase()->where('type', 'earn')->where('is_test', true)->sum('points'),
            'redeemed' => (int) abs((float) $loyaltyBase()->where('type', 'redeem')->where('is_test', false)->sum('points')),
            'test_redeemed' => (int) abs((float) $loyaltyBase()->where('type', 'redeem')->where('is_test', true)->sum('points')),
            'expired' => (int) abs((float) $loyaltyBase()->where('type', 'expire')->where('is_test', false)->sum('points')),
            'reversed' => (int) abs((float) $loyaltyBase()->where('type', 'reversal')->where('is_test', false)->sum('points')),
            'test_reversed' => (int) abs((float) $loyaltyBase()->where('type', 'reversal')->where('is_test', true)->sum('points')),
            'referrals' => Referral::whereBetween('created_at', [$from, $to])->count(),
            'referrals_rewarded' => Referral::whereBetween('created_at', [$from, $to])->where('status', 'rewarded')->count(),
        ];

        return compact('summary', 'statusRows', 'shippingRows', 'topProducts', 'couponPerf', 'loyalty', 'products', 'from', 'to');
    }

    public function export(string $type)
    {
        $data = $this->reportData();
        $from = $data['from'];
        $to = $data['to'];
        $filename = 'eli-'.$type.'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';

        if ($type === 'orders') {
            $rows = Order::with('user')->whereBetween('created_at', [$from, $to])->latest()->get()->map(fn ($o) => [
                $o->order_number, $o->user?->mobile, $o->statusLabel(), $o->payment_status, $o->is_test_transaction ? 'آزمایشی' : 'واقعی',
                $o->subtotal, $o->discount_total, $o->shipping_cost, $o->total, $o->created_at?->toDateTimeString(),
            ]);
            $header = ['order_number', 'mobile', 'status', 'payment_status', 'transaction_type', 'subtotal', 'discount', 'shipping', 'total', 'created_at'];
        } elseif ($type === 'products') {
            $rows = $data['products']->map(fn ($p) => [
                $p['name'], $p['stock_available'], $p['price'], $p['real_sold'], $p['real_revenue'], $p['test_sold'], $p['test_revenue'], $p['status'],
            ]);
            $header = ['name', 'stock_available', 'price', 'real_sold_in_range', 'real_revenue_in_range', 'test_sold_in_range', 'test_revenue_in_range', 'status'];
        } else {
            $realPaid = fn ($q) => $q->where('is_test_transaction', false)->where('payment_status', 'paid')->whereNotIn('status', ['refunded', 'cancelled']);
            $testPaid = fn ($q) => $q->where('is_test_transaction', true)->where('payment_status', 'paid_test')->whereNotIn('status', ['refunded', 'cancelled']);
            $rows = User::where('is_admin', false)
                ->withCount(['orders as real_paid_orders' => $realPaid, 'orders as test_paid_orders' => $testPaid])
                ->with('loyaltyAccount')->latest()->get()->map(fn ($u) => [
                    $u->name, $u->mobile, $u->email, $u->is_active ? 'فعال' : 'غیرفعال',
                    $u->real_paid_orders, $u->test_paid_orders, $u->loyaltyAccount?->points_balance ?? 0, $u->created_at?->toDateTimeString(),
                ]);
            $header = ['name', 'mobile', 'email', 'status', 'real_paid_orders', 'test_paid_orders', 'real_points', 'created_at'];
        }

        $safe = function (array $row): array {
            return array_map(function ($value) {
                if (! is_string($value)) {
                    return $value;
                }
                $trimmed = ltrim($value);
                if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                    return "'".$value;
                }

                return $value;
            }, $row);
        };

        return response()->streamDownload(function () use ($rows, $header, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $safe($header));
            foreach ($rows as $row) {
                fputcsv($out, $safe((array) $row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function render()
    {
        return view('livewire.admin.reports', $this->reportData());
    }
}
