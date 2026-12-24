<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\LoyaltyAccount;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\PaymentAttempt;
use App\Models\ShippingMethod;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(
        private CartService $carts,
        private DiscountService $discounts,
        private ShippingService $shipping,
        private InventoryService $inventory,
        private LoyaltyService $loyalty,
    ) {
    }

    /**
     * Place an order from the current cart. All values are recalculated server-side.
     *
     * @throws ValidationException
     */
    public function placeOrder(Cart $cart, array $addressSnapshot, ShippingMethod $method, User $user, int $redeemPoints = 0, ?string $customerNote = null): Order
    {
        return DB::transaction(function () use ($cart, $addressSnapshot, $method, $user, $redeemPoints, $customerNote) {
            $cart = Cart::whereKey($cart->id)->lockForUpdate()->first();
            $items = $cart->items()->with('product.category', 'product.images', 'variant')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => 'سبد خرید شما خالی است.']);
            }

            // Re-validate stock and active status for each line.
            foreach ($items as $item) {
                if (! $item->product || ! $item->product->is_active) {
                    throw ValidationException::withMessages(['cart' => 'یکی از محصولات سبد خرید دیگر در دسترس نیست.']);
                }
                if ($item->product->variants()->exists() && ! $item->variant) {
                    throw ValidationException::withMessages(['cart' => 'یکی از اقلام سبد خرید نیاز به انتخاب مجدد دارد.']);
                }
            }

            $subtotal = (int) $items->sum(fn ($i) => $i->unitPrice() * $i->quantity);
            $quantity = (int) $items->sum('quantity');

            $coupon = null;
            $discount = 0;
            if ($cart->coupon_code) {
                $res = $this->discounts->validateCode($cart->coupon_code, $user, $items);
                if (! $res['ok']) {
                    throw ValidationException::withMessages(['coupon' => $res['message']]);
                }
                $coupon = $res['coupon'];
                $discount = $res['discount'];
            } else {
                $auto = $this->discounts->bestAutomatic($user, $items);
                if ($auto) {
                    $coupon = $auto['coupon'];
                    $discount = $auto['discount'];
                }
            }

            if (! $method->is_active) {
                throw ValidationException::withMessages(['shipping' => 'روش ارسال انتخاب شده در دسترس نیست.']);
            }
            $shippingCost = $this->shipping->cost($method, $subtotal, $quantity);
            $beforeLoyalty = max(0, $subtotal - $discount + $shippingCost);

            $loyaltyDiscount = 0;
            $loyaltyPoints = 0;
            if ($redeemPoints > 0) {
                $max = $this->loyalty->maxRedeemable($user, $beforeLoyalty);
                $loyaltyPoints = min($redeemPoints, $max['points']);
                if ($loyaltyPoints > 0) {
                    $loyaltyDiscount = $loyaltyPoints * (int) setting('loyalty_point_value_toman', 500);
                }
            }
            $afterLoyalty = max(0, $beforeLoyalty - $loyaltyDiscount);

            $giftAmount = 0;
            $giftCard = null;
            if ($cart->gift_card_code) {
                $giftCard = GiftCard::where('code', $cart->gift_card_code)->lockForUpdate()->first();
                if ($giftCard && $giftCard->isValid() && (! $giftCard->issued_to_user_id || $giftCard->issued_to_user_id === $user->id)) {
                    $giftAmount = min($giftCard->balance, $afterLoyalty);
                } else {
                    throw ValidationException::withMessages(['gift_card' => 'کارت هدیه معتبر نیست.']);
                }
            }

            $total = max(0, $afterLoyalty - $giftAmount);

            $order = Order::create([
                'order_number' => Order::generateNumber(),
                'user_id' => $user->id,
                'status' => 'awaiting_payment',
                'payment_status' => 'unpaid',
                'subtotal' => $subtotal,
                'discount_total' => $discount,
                'shipping_cost' => $shippingCost,
                'loyalty_discount' => $loyaltyDiscount,
                'gift_card_amount' => $giftAmount,
                'total' => $total,
                'coupon_code' => $coupon?->code,
                'loyalty_points_redeemed' => $loyaltyPoints,
                'shipping_method_id' => $method->id,
                'shipping_method_name' => $method->name,
                'shipping_eta' => 'بین '.$method->eta_min_days.' تا '.$method->eta_max_days.' روز کاری',
                'address_snapshot' => $addressSnapshot,
                'customer_note' => $customerNote ? mb_substr($customerNote, 0, 500) : null,
                'is_test_transaction' => true, // test-only gateway in this release
            ]);

            foreach ($items as $item) {
                $product = $item->product;
                $variant = $item->variant;
                $image = $product->primaryImage();
                $order->items()->create([
                    'product_id' => $product->id,
                    'variant_id' => $variant?->id,
                    'product_name' => $product->name,
                    'slug' => $product->slug,
                    'image' => $image?->path,
                    'sku' => $variant?->sku,
                    'color' => $variant?->color,
                    'size' => $variant?->size,
                    'unit_price' => $item->unitPrice(),
                    'quantity' => $item->quantity,
                    'line_total' => $item->unitPrice() * $item->quantity,
                ]);
            }

            $this->inventory->reserve($order, $items->filter(fn ($i) => $i->variant_id)->map(fn ($i) => [
                'variant_id' => $i->variant_id, 'quantity' => $i->quantity,
            ])->values()->all(), 30);

            if ($coupon) {
                // Record usage now to block coupon overuse; cancelled unpaid orders release it.
                CouponUsage::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'order_id' => $order->id, 'amount' => $discount, 'used_at' => now()]);
                Coupon::whereKey($coupon->id)->increment('used_count');
            }

            if ($loyaltyPoints > 0) {
                $this->loyalty->redeem($user, $loyaltyPoints, $beforeLoyalty, $order->id);
            }

            if ($giftCard && $giftAmount > 0) {
                $giftCard->decrement('balance', $giftAmount);
                GiftCardTransaction::create([
                    'gift_card_id' => $giftCard->id, 'order_id' => $order->id, 'user_id' => $user->id,
                    'amount' => -$giftAmount, 'type' => 'redeem', 'reason' => 'پرداخت سفارش '.$order->order_number, 'created_at' => now(),
                ]);
            }

            OrderEvent::create([
                'order_id' => $order->id, 'from_status' => null, 'to_status' => 'awaiting_payment',
                'note' => 'سفارش ثبت شد و در انتظار پرداخت آزمایشی است.', 'actor_type' => 'customer', 'actor_id' => $user->id, 'created_at' => now(),
            ]);

            PaymentAttempt::create([
                'order_id' => $order->id, 'gateway' => 'fake', 'amount' => $total,
                'status' => 'pending', 'reference' => 'TEST-'.strtoupper(bin2hex(random_bytes(8))),
                'idempotency_key' => $order->order_number.'-1', 'is_test' => true,
            ]);

            // Convert the cart: keep a record and start a fresh active cart.
            $cart->items()->delete();
            $cart->update(['status' => 'converted', 'coupon_code' => null, 'gift_card_code' => null, 'gift_card_amount' => 0]);
            Cart::create(['user_id' => $user->id, 'session_key' => $this->carts->sessionKey(), 'status' => 'active']);

            return $order->load('items', 'paymentAttempts');
        });
    }

    /**
     * Cancel an unpaid order (manual cancel or reservation expiry). All side effects are reverted.
     */
    public function cancelUnpaidOrder(Order $order, string $reason, string $actorType = 'system', ?int $actorId = null): void
    {
        DB::transaction(function () use ($order, $reason, $actorType, $actorId) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, ['awaiting_payment', 'payment_confirmed', 'processing', 'preparing', 'ready_for_shipment'], true)) {
                return;
            }
            $wasPaid = $order->isPaid();
            $this->inventory->releaseOrder($order, restock: $wasPaid);

            // Refund gift card
            if ($order->gift_card_amount > 0) {
                $txn = GiftCardTransaction::where('order_id', $order->id)->where('type', 'redeem')->first();
                if ($txn) {
                    $card = GiftCard::find($txn->gift_card_id);
                    if ($card) {
                        $card->increment('balance', $order->gift_card_amount);
                        GiftCardTransaction::create([
                            'gift_card_id' => $card->id, 'order_id' => $order->id, 'user_id' => $order->user_id,
                            'amount' => $order->gift_card_amount, 'type' => 'refund', 'reason' => 'بازگشت به کارت هدیه - لغو سفارش', 'created_at' => now(),
                        ]);
                    }
                }
            }

            // Refund loyalty points
            $this->loyalty->refundRedemption($order);

            // Release coupon usage
            if ($order->coupon_code) {
                $usage = CouponUsage::where('order_id', $order->id)->first();
                if ($usage) {
                    $coupon = Coupon::find($usage->coupon_id);
                    if ($coupon) {
                        $coupon->decrement('used_count', min($coupon->used_count, 1));
                    }
                    $usage->delete();
                }
            }

            // Cancel any pending payment attempts
            PaymentAttempt::where('order_id', $order->id)->where('status', 'pending')->update(['status' => 'expired', 'failure_reason' => $reason]);

            $previous = $order->status;
            $order->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'payment_status' => $wasPaid ? 'refunded' : 'unpaid',
            ]);
            OrderEvent::create([
                'order_id' => $order->id, 'from_status' => $previous, 'to_status' => 'cancelled',
                'note' => $reason, 'actor_type' => $actorType, 'actor_id' => $actorId, 'created_at' => now(),
            ]);
        });
    }

    /**
     * Move an order to a new status with side effects and an immutable event row.
     */
    public function transition(Order $order, string $toStatus, string $actorType = 'admin', ?int $actorId = null, ?string $note = null, ?string $trackingCode = null): Order
    {
        return DB::transaction(function () use ($order, $toStatus, $actorType, $actorId, $note, $trackingCode) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $order->canTransitionTo($toStatus)) {
                throw ValidationException::withMessages(['status' => 'تغییر وضعیت از «'.$order->statusLabel().'» به وضعیت انتخاب‌شده مجاز نیست.']);
            }
            if ($toStatus === 'cancelled') {
                $this->cancelUnpaidOrder($order, $note ?: 'لغو سفارش توسط مدیریت', $actorType, $actorId);

                return $order->fresh();
            }

            $previous = $order->status;
            $updates = ['status' => $toStatus];
            if ($toStatus === 'shipped') {
                $updates['shipped_at'] = now();
                $updates['tracking_code'] = $trackingCode ?: $order->tracking_code;
                if (! ($trackingCode ?: $order->tracking_code)) {
                    throw ValidationException::withMessages(['tracking_code' => 'برای ارسال سفارش، کد رهگیری لازم است.']);
                }
                if ($note) {
                    $updates['shipping_note'] = mb_substr($note, 0, 500);
                }
            }
            if ($toStatus === 'delivered') {
                $updates['delivered_at'] = now();
            }
            if ($toStatus === 'refunded') {
                $updates['payment_status'] = 'refunded';
            }
            $order->update($updates);

            OrderEvent::create([
                'order_id' => $order->id, 'from_status' => $previous, 'to_status' => $toStatus,
                'note' => $note, 'actor_type' => $actorType, 'actor_id' => $actorId, 'created_at' => now(),
            ]);

            return $order->fresh();
        });
    }
}
