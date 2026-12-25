<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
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
    use AuthorizesAdmin;

    public const EXPORT_TYPES = ['orders', 'products', 'customers'];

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
        $this->authorizeAdmin('reports.view');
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

    private function realPaid(Carbon $from, Carbon $to): \Closure
    {
        return fn ($q) => $q->whereBetween('created_at', [$from, $to])
            ->where('is_test_transaction', false)
            ->where('payment_status', 'paid')
            ->whereNotIn('status', ['refunded', 'cancelled']);
    }

    private function testPaid(Carbon $from, Carbon $to): \Closure
    {
        return fn ($q) => $q->whereBetween('created_at', [$from, $to])
            ->where('is_test_transaction', true)
            ->where('payment_status', 'paid_test')
            ->whereNotIn('status', ['refunded', 'cancelled']);
    }

    /**
     * Aggregated product quantities/revenue split into real and test columns.
     *
     * @return array<int, array<string, mixed>>
     */
    private function productMetrics(Carbon $from, Carbon $to): array
    {
        $realItems = OrderItem::whereHas('order', $this->realPaid($from, $to))
            ->selectRaw('product_id, product_name, SUM(quantity) as qty, SUM(line_total) as revenue')
            ->groupBy('product_id', 'product_name')->get();
        $testItems = OrderItem::whereHas('order', $this->testPaid($from, $to))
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

        return $productMetrics;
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
        $realPaid = $this->realPaid($from, $to);
        $testPaid = $this->testPaid($from, $to);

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

        $productMetrics = $this->productMetrics($from, $to);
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

        return compact('summary', 'statusRows', 'shippingRows', 'topProducts', 'couponPerf', 'products', 'from', 'to');
    }

    private function csvSafe(array $row): array
    {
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
    }

    public function export(string $type)
    {
        // Dedicated permission for bulk PII export.
        $this->authorizeAdmin('reports.export');
        // Strict allowlist: an unknown value must never fall through to a customer export.
        abort_unless(in_array($type, self::EXPORT_TYPES, true), 404);

        [$from, $to] = $this->range();
        $filename = 'eli-'.$type.'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';
        $safe = fn (array $row): array => $this->csvSafe($row);

        return response()->streamDownload(function () use ($type, $from, $to, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            if ($type === 'orders') {
                fputcsv($out, $safe(['order_number', 'mobile', 'status', 'payment_status', 'transaction_type', 'subtotal', 'discount', 'shipping', 'total', 'created_at']));
                Order::with('user')->whereBetween('created_at', [$from, $to])->orderBy('id')->chunkById(500, function ($orders) use ($out, $safe) {
                    foreach ($orders as $o) {
                        fputcsv($out, $safe([
                            $o->order_number, $o->user?->mobile, $o->statusLabel(), $o->payment_status,
                            $o->is_test_transaction ? 'آزمایشی' : 'واقعی',
                            $o->subtotal, $o->discount_total, $o->shipping_cost, $o->total, $o->created_at?->toDateTimeString(),
                        ]));
                    }
                });
            } elseif ($type === 'customers') {
                $realPaid = fn ($q) => $q->where('is_test_transaction', false)->where('payment_status', 'paid')->whereNotIn('status', ['refunded', 'cancelled']);
                $testPaid = fn ($q) => $q->where('is_test_transaction', true)->where('payment_status', 'paid_test')->whereNotIn('status', ['refunded', 'cancelled']);
                fputcsv($out, $safe(['name', 'mobile', 'email', 'status', 'real_paid_orders', 'test_paid_orders', 'created_at']));
                User::where('is_admin', false)
                    ->withCount(['orders as real_paid_orders' => $realPaid, 'orders as test_paid_orders' => $testPaid])
                    ->orderBy('id')
                    ->chunkById(500, function ($users) use ($out, $safe) {
                        foreach ($users as $u) {
                            fputcsv($out, $safe([
                                $u->name, $u->mobile, $u->email, $u->is_active ? 'فعال' : 'غیرفعال',
                                $u->real_paid_orders, $u->test_paid_orders, $u->created_at?->toDateTimeString(),
                            ]));
                        }
                    });
            } else {
                $metrics = $this->productMetrics($from, $to);
                $byId = [];
                foreach ($metrics as $row) {
                    if ($row['product_id']) {
                        $byId[$row['product_id']] = $row;
                    }
                }
                fputcsv($out, $safe(['name', 'stock_available', 'price', 'real_sold_in_range', 'real_revenue_in_range', 'test_sold_in_range', 'test_revenue_in_range', 'status']));
                Product::with('variants')->orderBy('id')->chunkById(500, function ($products) use ($out, $safe, $byId) {
                    foreach ($products as $p) {
                        $metric = $byId[$p->id] ?? null;
                        fputcsv($out, $safe([
                            $p->name,
                            $p->variants->sum(fn ($v) => $v->availableQuantity()),
                            $p->price,
                            (int) ($metric['real_qty'] ?? 0),
                            (int) ($metric['real_revenue'] ?? 0),
                            (int) ($metric['test_qty'] ?? 0),
                            (int) ($metric['test_revenue'] ?? 0),
                            $p->is_active ? 'فعال' : 'غیرفعال',
                        ]));
                    }
                });
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function render()
    {
        $this->authorizeAdmin('reports.view');

        return view('livewire.admin.reports', $this->reportData());
    }
}
