<?php

namespace App\Livewire\Admin;

use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Referral;
use App\Models\ReturnRequest;
use App\Models\User;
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
            $from = \Carbon\Carbon::parse($this->from ?: now()->subDays(29)->toDateString())->startOfDay();
            $to = \Carbon\Carbon::parse($this->to ?: now()->toDateString())->endOfDay();
            if ($to->lt($from)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }
        } catch (\Throwable) {
            $from = now()->subDays(29)->startOfDay();
            $to = now()->endOfDay();
        }

        return [$from, $to];
    }

    public function export(string $type)
    {
        [$from, $to] = $this->range();
        $filename = 'eli-'.$type.'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';

        if ($type === 'orders') {
            $rows = Order::with('user')->whereBetween('created_at', [$from, $to])->latest()->get()->map(fn ($o) => [
                $o->order_number, $o->user?->mobile, $o->statusLabel(), $o->payment_status, $o->is_test_transaction ? 'آزمایشی' : 'واقعی',
                $o->subtotal, $o->discount_total, $o->shipping_cost, $o->total, $o->created_at?->toDateTimeString(),
            ]);
            $header = ['order_number', 'mobile', 'status', 'payment_status', 'transaction_type', 'subtotal', 'discount', 'shipping', 'total', 'created_at'];
        } elseif ($type === 'products') {
            $sold = OrderItem::whereHas('order', fn ($q) => $q->whereBetween('created_at', [$from, $to])->where('payment_status', 'paid_test'))
                ->selectRaw('product_id, SUM(quantity) as qty, SUM(line_total) as revenue')->groupBy('product_id')->pluck('qty', 'product_id');
            $rev = OrderItem::whereHas('order', fn ($q) => $q->whereBetween('created_at', [$from, $to])->where('payment_status', 'paid_test'))
                ->selectRaw('product_id, SUM(line_total) as revenue')->groupBy('product_id')->pluck('revenue', 'product_id');
            $rows = Product::with('variants')->orderBy('id')->get()->map(fn ($p) => [
                $p->name, $p->variants->sum(fn ($v) => $v->availableQuantity()), $p->price, (int) ($sold[$p->id] ?? 0), (int) ($rev[$p->id] ?? 0), $p->is_active ? 'فعال' : 'غیرفعال',
            ]);
            $header = ['name', 'stock_available', 'price', 'sold_in_range', 'revenue_in_range', 'status'];
        } else {
            $rows = User::where('is_admin', false)->withCount('orders')->with('loyaltyAccount')->latest()->get()->map(fn ($u) => [
                $u->name, $u->mobile, $u->email, $u->is_active ? 'فعال' : 'غیرفعال', $u->orders_count, $u->loyaltyAccount?->points_balance ?? 0, $u->created_at?->toDateTimeString(),
            ]);
            $header = ['name', 'mobile', 'email', 'status', 'orders', 'real_points', 'created_at'];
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
        [$from, $to] = $this->range();
        $orders = Order::whereBetween('created_at', [$from, $to]);

        $summary = [
            'orders' => (clone $orders)->count(),
            'paid_orders' => (clone $orders)->whereIn('payment_status', ['paid', 'paid_test'])->count(),
            'real_revenue' => (int) (clone $orders)->where('payment_status', 'paid')->where('is_test_transaction', false)->sum('total'),
            'test_revenue' => (int) (clone $orders)->where('payment_status', 'paid_test')->sum('total'),
            'discounts' => (int) (clone $orders)->sum('discount_total'),
            'refunds' => (int) (clone $orders)->whereIn('payment_status', ['refunded'])->sum('total'),
            'cancelled' => (clone $orders)->where('status', 'cancelled')->count(),
            'returns' => ReturnRequest::whereBetween('created_at', [$from, $to])->count(),
            'new_customers' => User::where('is_admin', false)->whereBetween('created_at', [$from, $to])->count(),
        ];

        $statusRows = (clone $orders)->selectRaw('status, count(*) as c, sum(total) as total')->groupBy('status')->get();
        $shippingRows = (clone $orders)->selectRaw('shipping_method_name, count(*) as c, sum(shipping_cost) as cost')->groupBy('shipping_method_name')->get();
        $topProducts = OrderItem::whereHas('order', fn ($q) => $q->whereBetween('created_at', [$from, $to])->whereIn('payment_status', ['paid', 'paid_test']))
            ->selectRaw('product_name, SUM(quantity) as qty, SUM(line_total) as revenue')->groupBy('product_name')->orderByDesc('qty')->limit(10)->get();
        $couponPerf = Coupon::withCount(['usages' => fn ($q) => $q->whereBetween('used_at', [$from, $to])])->withSum(['usages' => fn ($q) => $q->whereBetween('used_at', [$from, $to])], 'amount')->orderByDesc('usages_count')->limit(10)->get();
        $loyalty = [
            'earned' => (int) LoyaltyTransaction::whereBetween('created_at', [$from, $to])->where('type', 'earn')->where('is_test', false)->sum('points'),
            'test_earned' => (int) LoyaltyTransaction::whereBetween('created_at', [$from, $to])->where('type', 'earn')->where('is_test', true)->sum('points'),
            'redeemed' => (int) abs(LoyaltyTransaction::whereBetween('created_at', [$from, $to])->whereIn('type', ['redeem', 'expire'])->sum('points')),
            'referrals' => Referral::whereBetween('created_at', [$from, $to])->count(),
            'referrals_rewarded' => Referral::whereBetween('created_at', [$from, $to])->where('status', 'rewarded')->count(),
        ];

        return view('livewire.admin.reports', compact('summary', 'statusRows', 'shippingRows', 'topProducts', 'couponPerf', 'loyalty', 'from', 'to'));
    }
}
