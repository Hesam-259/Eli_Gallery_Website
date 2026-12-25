<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\AdminAuditLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\SupportConversation;
use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('داشبورد')]
class Dashboard extends Component
{
    use AuthorizesAdmin;

    public function render()
    {
        $this->authorizeAdmin('dashboard.view');
        $now = now();
        $monthStart = $now->copy()->startOfMonth();
        $orders = Order::query();

        $stats = [
            'orders_today' => Order::whereDate('created_at', $now->toDateString())->count(),
            'orders_month' => Order::where('created_at', '>=', $monthStart)->count(),
            'orders_total' => Order::count(),
            'paid_real_revenue' => (int) Order::where('is_test_transaction', false)->whereIn('payment_status', ['paid'])->where('created_at', '>=', $monthStart)->sum('total'),
            'test_revenue' => (int) Order::where('is_test_transaction', true)->whereIn('payment_status', ['paid_test'])->where('created_at', '>=', $monthStart)->sum('total'),
            'customers' => User::where('is_admin', false)->count(),
            'products' => Product::count(),
            'low_stock' => ProductVariant::where('is_active', true)->whereColumn('stock_quantity', '<=', 'reserved_quantity')->orWhere(fn ($q) => $q->where('is_active', true)->where('stock_quantity', '<=', (int) setting('low_stock_threshold', 3)))->count(),
            'pending_orders' => Order::whereIn('status', ['awaiting_payment', 'payment_confirmed', 'processing', 'preparing', 'ready_for_shipment'])->count(),
            'open_support' => SupportConversation::whereIn('status', ['open', 'pending'])->count(),
            'return_requests' => ReturnRequest::where('status', 'pending')->count(),
            'pending_reviews' => Review::where('status', 'pending')->count(),
        ];

        $statusCounts = Order::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        $recentOrders = Order::with('user')->latest()->limit(8)->get();
        $topProducts = Product::with(['images'])->orderByDesc('sold_count')->limit(5)->get();
        $lowStock = ProductVariant::with('product')->where('is_active', true)
            ->where(fn ($q) => $q->whereColumn('stock_quantity', '<=', 'reserved_quantity')->orWhere('stock_quantity', '<=', (int) setting('low_stock_threshold', 3)))
            ->orderBy('stock_quantity')->limit(8)->get();
        $recentLogs = AdminAuditLog::with('user')->latest('id')->limit(6)->get();

        // 14-day order chart
        $days = [];
        $maxCount = 1;
        for ($i = 13; $i >= 0; $i--) {
            $date = $now->copy()->subDays($i);
            $count = Order::whereDate('created_at', $date->toDateString())->count();
            $maxCount = max($maxCount, $count);
            $days[] = ['label' => jalali($date), 'count' => $count];
        }

        return view('livewire.admin.dashboard', compact('stats', 'statusCounts', 'recentOrders', 'topProducts', 'lowStock', 'recentLogs', 'days', 'maxCount'));
    }
}
