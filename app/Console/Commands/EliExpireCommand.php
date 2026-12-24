<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\InventoryService;
use App\Services\LoyaltyService;
use App\Services\OrderService;
use Illuminate\Console\Command;

class EliExpireCommand extends Command
{
    protected $signature = 'eli:expire';

    protected $description = 'Cancel unpaid orders whose stock reservation expired and expire old loyalty points';

    public function handle(InventoryService $inventory, OrderService $orders, LoyaltyService $loyalty): int
    {
        $expiredOrders = 0;
        $stale = Order::where('status', 'awaiting_payment')->where('created_at', '<', now()->subMinutes(31))->get();
        foreach ($stale as $order) {
            try {
                $orders->cancelUnpaidOrder($order, 'انقضای مهلت پرداخت (۳۰ دقیقه)');
                $expiredOrders++;
            } catch (\Throwable $e) {
                $this->error('Order '.$order->order_number.': '.$e->getMessage());
            }
        }
        $released = $inventory->expireReservations();
        $expiredPoints = $loyalty->expirePoints();

        $this->info("Cancelled unpaid orders: {$expiredOrders}; expired reservations: {$released}; points expired: {$expiredPoints}");

        return self::SUCCESS;
    }
}
