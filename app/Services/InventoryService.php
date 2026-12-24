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
     * The read and write happen under one transaction and row lock.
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

    /**
     * Adjust stock by a delta under a single lock. Never read the stock outside
     * the lock, otherwise concurrent adjustments can overwrite each other.
     */
    public function adjustDelta(int $variantId, int $delta, string $reason, ?int $actorId = null, ?string $note = null): InventoryMovement
    {
        return DB::transaction(function () use ($variantId, $delta, $reason, $actorId, $note) {
            $variant = ProductVariant::whereKey($variantId)->lockForUpdate()->firstOrFail();
            $before = $variant->stock_quantity;
            $newQuantity = $before + $delta;
            if ($newQuantity < 0) {
                throw ValidationException::withMessages(['quantity' => 'موجودی نمی‌تواند منفی باشد.']);
            }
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
                'delta' => $delta,
                'reason' => $reason,
                'order_id' => null,
                'actor_id' => $actorId,
                'note' => $note,
                'created_at' => now(),
            ]);
        });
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
            $qty = (int) $line['quantity'];
            if ($qty <= 0) {
                throw ValidationException::withMessages(['cart' => 'تعداد یکی از اقلام سبد خرید نامعتبر است.']);
            }
            if ($variant->availableQuantity() < $qty) {
                throw ValidationException::withMessages(['cart' => 'موجودی «'.$variant->label().'» کافی نیست. لطفا تعداد را کم کنید.']);
            }
            $variant->reserved_quantity += $qty;
            $variant->save();

            StockReservation::create([
                'order_id' => $order->id,
                'variant_id' => $variant->id,
                'quantity' => $qty,
                'expires_at' => now()->addMinutes($ttlMinutes),
            ]);
        }
    }

    /**
     * Settle reservations after successful payment.
     *
     * Sandbox policy: test transactions never permanently consume real stock.
     * Their reservations are released without decrementing stock.
     * Real paid orders move stock out of the warehouse.
     */
    public function commitOrder(Order $order): void
    {
        $reservations = StockReservation::where('order_id', $order->id)
            ->whereNull('released_at')->whereNull('committed_at')->get();

        foreach ($reservations as $reservation) {
            $variant = ProductVariant::whereKey($reservation->variant_id)->lockForUpdate()->first();
            if (! $variant) {
                $reservation->update(['committed_at' => now(), 'released_at' => now()]);

                continue;
            }
            $before = $variant->stock_quantity;
            $reservationQty = (int) $reservation->quantity;

            if ($order->is_test_transaction) {
                $variant->reserved_quantity = max(0, $variant->reserved_quantity - $reservationQty);
                $variant->save();
                $reservation->update(['committed_at' => now(), 'released_at' => now()]);

                continue;
            }

            $qty = min($reservationQty, $variant->stock_quantity);
            $variant->stock_quantity = $variant->stock_quantity - $qty;
            $variant->reserved_quantity = max(0, $variant->reserved_quantity - $reservationQty);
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
     * Release reservations for a cancelled, expired or returned order.
     * For real paid orders (committed stock) the stock is returned to the shelf.
     * Idempotent: already released reservations are skipped.
     */
    public function releaseOrder(Order $order, bool $restock = false): void
    {
        $reservations = StockReservation::where('order_id', $order->id)->whereNull('released_at')->get();
        foreach ($reservations as $reservation) {
            $variant = ProductVariant::whereKey($reservation->variant_id)->lockForUpdate()->first();
            if (! $variant) {
                $reservation->update(['released_at' => now()]);

                continue;
            }
            if ($reservation->committed_at) {
                if ($restock) {
                    $before = $variant->stock_quantity;
                    $variant->stock_quantity += (int) $reservation->quantity;
                    $variant->save();
                    InventoryMovement::create([
                        'product_id' => $variant->product_id,
                        'variant_id' => $variant->id,
                        'quantity_before' => $before,
                        'quantity_after' => $variant->stock_quantity,
                        'delta' => (int) $reservation->quantity,
                        'reason' => 'order_restock',
                        'order_id' => $order->id,
                        'created_at' => now(),
                    ]);
                }
                $reservation->update(['released_at' => now()]);
            } else {
                $variant->reserved_quantity = max(0, $variant->reserved_quantity - (int) $reservation->quantity);
                $variant->save();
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
            DB::transaction(function () use ($order) {
                app(OrderService::class)->cancelUnpaidOrder($order, 'انقضای مهلت پرداخت');
            });
            $count++;
        }

        return $count;
    }
}
