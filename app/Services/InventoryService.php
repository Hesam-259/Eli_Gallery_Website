<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\StockReservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    /**
     * Manual stock adjustment with an immutable movement record.
     */
    public function adjust(int $variantId, int $newQuantity, string $reason, ?int $actorId = null, ?int $orderId = null, ?string $note = null): InventoryMovement
    {
        if ($newQuantity < 0) {
            throw ValidationException::withMessages(['quantity' => 'موجودی نمی‌تواند منفی باشد.']);
        }

        return DB::transaction(function () use ($variantId, $newQuantity, $reason, $actorId, $orderId, $note) {
            $variant = ProductVariant::whereKey($variantId)->lockForUpdate()->firstOrFail();
            $before = $variant->stock_quantity;
            if ($newQuantity < $variant->reserved_quantity) {
                throw ValidationException::withMessages(['quantity' => 'موجودی جدید کمتر از تعداد رزرو شده است.']);
            }
            $variant->stock_quantity = $newQuantity;
            $variant->save();

            return InventoryMovement::create([
                'product_id' => $variant->product_id,
                'variant_id' => $variant->id,
                'quantity_before' => $before,
                'quantity_after' => $newQuantity,
                'delta' => $newQuantity - $before,
                'reason' => $reason,
                'order_id' => $orderId,
                'actor_id' => $actorId,
                'note' => $note,
                'created_at' => now(),
            ]);
        });
    }

    public function adjustDelta(int $variantId, int $delta, string $reason, ?int $actorId = null, ?string $note = null): InventoryMovement
    {
        $current = (int) ProductVariant::whereKey($variantId)->value('stock_quantity');

        return $this->adjust($variantId, $current + $delta, $reason, $actorId, null, $note);
    }

    /**
     * Reserve stock for an order. Must be called inside a DB transaction.
     *
     * @param  array<int, array{variant_id:int, quantity:int}>  $lines
     */
    public function reserve(Order $order, array $lines, int $ttlMinutes = 30): void
    {
        foreach ($lines as $line) {
            $variant = ProductVariant::whereKey($line['variant_id'])->lockForUpdate()->first();
            if (! $variant || ! $variant->is_active) {
                throw ValidationException::withMessages(['cart' => 'یکی از اقلام سبد خرید دیگر موجود نیست.']);
            }
            if ($variant->availableQuantity() < $line['quantity']) {
                throw ValidationException::withMessages(['cart' => 'موجودی «'.$variant->label().'» کافی نیست. لطفا تعداد را کم کنید.']);
            }
            $variant->reserved_quantity += $line['quantity'];
            $variant->save();

            StockReservation::create([
                'order_id' => $order->id,
                'variant_id' => $variant->id,
                'quantity' => $line['quantity'],
                'expires_at' => now()->addMinutes($ttlMinutes),
            ]);
        }
    }

    /**
     * Commit reservations after successful payment: stock leaves the warehouse.
     */
    public function commitOrder(Order $order): void
    {
        $reservations = StockReservation::where('order_id', $order->id)
            ->whereNull('released_at')->whereNull('committed_at')->get();

        foreach ($reservations as $reservation) {
            $variant = ProductVariant::whereKey($reservation->variant_id)->lockForUpdate()->first();
            if (! $variant) {
                $reservation->update(['committed_at' => now()]);
                continue;
            }
            $before = $variant->stock_quantity;
            $qty = min($reservation->quantity, $variant->stock_quantity);
            $variant->stock_quantity = $variant->stock_quantity - $qty;
            $variant->reserved_quantity = max(0, $variant->reserved_quantity - $reservation->quantity);
            $variant->save();
            $reservation->update(['committed_at' => now()]);

            InventoryMovement::create([
                'product_id' => $variant->product_id,
                'variant_id' => $variant->id,
                'quantity_before' => $before,
                'quantity_after' => $variant->stock_quantity,
                'delta' => -$qty,
                'reason' => 'order_paid',
                'order_id' => $order->id,
                'created_at' => now(),
            ]);
        }
    }

    /**
     * Release reservations for a cancelled or expired order. If the order was already paid
     * (stock committed), the stock is returned to the shelf.
     */
    public function releaseOrder(Order $order, bool $restock = false): void
    {
        $reservations = StockReservation::where('order_id', $order->id)->whereNull('released_at')->get();
        foreach ($reservations as $reservation) {
            $variant = ProductVariant::whereKey($reservation->variant_id)->lockForUpdate()->first();
            if ($variant) {
                if ($reservation->committed_at) {
                    if ($restock) {
                        $before = $variant->stock_quantity;
                        $variant->stock_quantity += $reservation->quantity;
                        $variant->save();
                        InventoryMovement::create([
                            'product_id' => $variant->product_id,
                            'variant_id' => $variant->id,
                            'quantity_before' => $before,
                            'quantity_after' => $variant->stock_quantity,
                            'delta' => $reservation->quantity,
                            'reason' => 'order_restock',
                            'order_id' => $order->id,
                            'created_at' => now(),
                        ]);
                    }
                    $reservation->update(['released_at' => now()]);
                } else {
                    $variant->reserved_quantity = max(0, $variant->reserved_quantity - $reservation->quantity);
                    $variant->save();
                    $reservation->update(['released_at' => now()]);
                }
            } else {
                $reservation->update(['released_at' => now()]);
            }
        }
    }

    /**
     * Release expired reservations and cancel their unpaid orders.
     */
    public function expireReservations(): int
    {
        $reservations = StockReservation::whereNull('released_at')->whereNull('committed_at')
            ->where('expires_at', '<', now())->get();

        $orderIds = $reservations->pluck('order_id')->unique();
        $count = 0;
        foreach ($orderIds as $orderId) {
            $order = Order::find($orderId);
            if (! $order || $order->status !== 'awaiting_payment') {
                continue;
            }
            DB::transaction(function () use ($order, $reservations) {
                app(OrderService::class)->cancelUnpaidOrder($order, 'انقضای مهلت پرداخت');
                $count = 1;
            });
            $count++;
        }

        return $count;
    }
}
