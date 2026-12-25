<?php

namespace App\Services;

use App\Models\Address;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderRefund;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use App\Models\ShippingMethod;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(
        private CartService $carts,
        private DiscountService $discounts,
        private ShippingService $shipping,
        private InventoryService $inventory,
    ) {}

    /**
     * Place an order from the current cart. All values are recalculated server-side.
     *
     * @throws ValidationException
     */
    public function placeOrder(Cart $cart, array $addressSnapshot, ShippingMethod $method, User $user, ?string $customerNote = null): Order
    {
        return DB::transaction(function () use ($cart, $addressSnapshot, $method, $user, $customerNote) {
            $cart = Cart::whereKey($cart->id)->lockForUpdate()->first();
            if (! $cart || $cart->status !== 'active' || (int) $cart->user_id !== (int) $user->id) {
                throw ValidationException::withMessages(['cart' => 'سبد خرید شما معتبر نیست. لطفا صفحه را تازه کنید.']);
            }
            $items = $cart->items()->with('product.category', 'product.images', 'variant')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => 'سبد خرید شما خالی است.']);
            }

            // The address must belong to the authenticated customer. Never trust a client snapshot.
            if (! empty($addressSnapshot['address_id'])) {
                $address = Address::where('user_id', $user->id)->find($addressSnapshot['address_id']);
                if (! $address) {
                    throw ValidationException::withMessages(['address' => 'نشانی انتخاب‌شده متعلق به حساب شما نیست.']);
                }
                $addressSnapshot = $address->toSnapshot();
            }

            // Defensive duplicate-line guard: cart rows are unique by (cart, product, variant_key),
            // but a legacy/imported row must never be silently double-counted.
            $seenLines = [];
            foreach ($items as $item) {
                $lineKey = $item->product_id.':'.($item->variant_id ?? '0');
                if (isset($seenLines[$lineKey])) {
                    throw ValidationException::withMessages(['cart' => 'اقلام تکراری در سبد خرید یافت شد. لطفا صفحه سبد خرید را تازه کنید.']);
                }
                $seenLines[$lineKey] = true;
            }

            // Lock product and variant rows in a fixed order (by id) before
            // validating prices and stock, so a concurrent admin price/stock change
            // cannot interleave with this checkout.
            $lockedProducts = Product::whereIn('id', $items->pluck('product_id')->unique()->sort()->values()->all())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $variantIds = $items->pluck('variant_id')->filter()->unique()->sort()->values()->all();
            $lockedVariants = $variantIds === []
                ? collect()
                : ProductVariant::whereIn('id', $variantIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            // Re-validate every line: active product, valid active variant, stock and unit price.
            $isTest = true; // Only the simulated test gateway exists in this release.
            $subtotal = 0;
            $quantity = 0;
            $lines = [];
            foreach ($items as $item) {
                $product = $lockedProducts->get($item->product_id);
                if (! $product || ! $product->is_active) {
                    throw ValidationException::withMessages(['cart' => 'یکی از محصولات سبد خرید دیگر در دسترس نیست.']);
                }
                $hasVariants = $product->variants()->exists();
                if (! $hasVariants) {
                    // No variant means no controllable stock: never sell it.
                    throw ValidationException::withMessages(['cart' => 'یکی از محصولات سبد خرید تنوع فعال ندارد و قابل خرید نیست.']);
                }
                $variant = $item->variant_id ? $lockedVariants->get($item->variant_id) : null;
                if (! $variant || (int) $variant->product_id !== (int) $product->id) {
                    throw ValidationException::withMessages(['cart' => 'یکی از اقلام سبد خرید نیاز به انتخاب مجدد دارد.']);
                }
                if (! $variant->is_active) {
                    throw ValidationException::withMessages(['cart' => 'یکی از تنوع‌های انتخاب‌شده دیگر فعال نیست.']);
                }
                if ((int) $item->quantity < 1 || (int) $item->quantity > 10) {
                    throw ValidationException::withMessages(['cart' => 'تعداد یکی از اقلام سبد خرید نامعتبر است.']);
                }
                $unitPrice = (int) $product->price + (int) $variant->price_adjustment;
                if ($unitPrice <= 0) {
                    throw ValidationException::withMessages(['cart' => 'قیمت یکی از اقلام سبد خرید نامعتبر است.']);
                }
                if (! $isTest && $variant->availableQuantity() < (int) $item->quantity) {
                    throw ValidationException::withMessages(['cart' => 'موجودی یکی از اقلام سبد خرید کافی نیست.']);
                }
                $subtotal += $unitPrice * (int) $item->quantity;
                $quantity += (int) $item->quantity;
                $lines[] = ['product' => $product, 'variant' => $variant, 'quantity' => (int) $item->quantity, 'unit_price' => $unitPrice];
            }

            // Revalidate shipping eligibility from locked server-side rows.
            $lockedMethod = ShippingMethod::whereKey($method->id)->lockForUpdate()->first();
            if (! $lockedMethod) {
                throw ValidationException::withMessages(['shipping' => 'روش ارسال انتخاب‌شده در دسترس نیست.']);
            }
            $this->shipping->assertEligible($lockedMethod, $addressSnapshot['province'] ?? null, $subtotal, $quantity);
            $shippingCost = $this->shipping->cost($lockedMethod, $subtotal, $quantity);

            // Coupon validation under a row lock so concurrent checkouts cannot exceed quotas.
            $coupon = null;
            $discount = 0;
            if ($cart->coupon_code) {
                $res = $this->discounts->validateCode($cart->coupon_code, $user, $items);
                if (! $res['ok']) {
                    throw ValidationException::withMessages(['coupon' => $res['message']]);
                }
                $lockedCoupon = Coupon::whereKey($res['coupon']->id)->lockForUpdate()->first();
                if (! $lockedCoupon) {
                    throw ValidationException::withMessages(['coupon' => 'کد تخفیف معتبر نیست.']);
                }
                $rechecked = $this->discounts->validateCoupon($lockedCoupon, $user, $items);
                if (! $rechecked['ok']) {
                    throw ValidationException::withMessages(['coupon' => $rechecked['message']]);
                }
                $coupon = $lockedCoupon;
                $discount = $rechecked['discount'];
            } else {
                $auto = $this->discounts->bestAutomatic($user, $items);
                if ($auto) {
                    $lockedCoupon = Coupon::whereKey($auto['coupon']->id)->lockForUpdate()->first();
                    if ($lockedCoupon) {
                        $rechecked = $this->discounts->validateCoupon($lockedCoupon, $user, $items);
                        if ($rechecked['ok']) {
                            $coupon = $lockedCoupon;
                            $discount = $rechecked['discount'];
                        }
                    }
                }
            }

            $beforeGift = max(0, $subtotal - $discount + $shippingCost);

            $giftAmount = 0;
            $giftCard = null;
            if ($cart->gift_card_code) {
                $giftCard = GiftCard::where('code', $cart->gift_card_code)->lockForUpdate()->first();
                if ($giftCard && $giftCard->isValid() && (! $giftCard->issued_to_user_id || (int) $giftCard->issued_to_user_id === (int) $user->id)) {
                    $giftAmount = min((int) $giftCard->balance, $beforeGift);
                } else {
                    throw ValidationException::withMessages(['gift_card' => 'کارت هدیه معتبر نیست.']);
                }
            }

            $total = max(0, $beforeGift - $giftAmount);

            $order = Order::create([
                'order_number' => Order::generateNumber(),
                'user_id' => $user->id,
                'status' => 'awaiting_payment',
                'payment_status' => 'unpaid',
                'subtotal' => $subtotal,
                'discount_total' => $discount,
                'shipping_cost' => $shippingCost,
                'gift_card_amount' => $giftAmount,
                'total' => $total,
                'coupon_code' => $coupon?->code,
                'shipping_method_id' => $lockedMethod->id,
                'shipping_method_name' => $lockedMethod->name,
                'shipping_eta' => 'بین '.$lockedMethod->eta_min_days.' تا '.$lockedMethod->eta_max_days.' روز کاری',
                'address_snapshot' => $addressSnapshot,
                'customer_note' => $customerNote ? mb_substr($customerNote, 0, 500) : null,
                'is_test_transaction' => $isTest,
            ]);

            foreach ($lines as $line) {
                $product = $line['product'];
                $variant = $line['variant'];
                $image = $product->primaryImage();
                $unitPrice = $line['unit_price'];
                $order->items()->create([
                    'product_id' => $product->id,
                    'variant_id' => $variant->id,
                    'product_name' => $product->name,
                    'slug' => $product->slug,
                    'image' => $image?->path,
                    'sku' => $variant->sku,
                    'color' => $variant->color,
                    'size' => $variant->size,
                    'unit_price' => $unitPrice,
                    'quantity' => $line['quantity'],
                    'line_total' => $unitPrice * $line['quantity'],
                ]);
            }

            // Sandbox policy: test orders never reserve or consume real stock, so
            // repeated test checkouts cannot lock real inventory.
            if (! $isTest) {
                $this->inventory->reserve($order, collect($lines)->map(fn ($l) => [
                    'variant_id' => $l['variant']->id, 'quantity' => $l['quantity'],
                ])->values()->all(), 30);
            }

            if ($coupon) {
                // Record usage now to block coupon overuse. Test usages are flagged and
                // never increment the real used_count; cancelled unpaid orders release it.
                CouponUsage::create([
                    'coupon_id' => $coupon->id, 'user_id' => $user->id, 'order_id' => $order->id,
                    'amount' => $discount, 'used_at' => now(), 'is_test' => $isTest,
                ]);
                if (! $isTest) {
                    $coupon->used_count = (int) $coupon->used_count + 1;
                    $coupon->save();
                }
            }

            if ($giftCard && $giftAmount > 0) {
                if (! $isTest) {
                    $giftCard->balance = max(0, (int) $giftCard->balance - $giftAmount);
                    $giftCard->save();
                }
                GiftCardTransaction::create([
                    'gift_card_id' => $giftCard->id, 'order_id' => $order->id, 'user_id' => $user->id,
                    'amount' => -$giftAmount, 'type' => 'redeem', 'is_test' => $isTest,
                    'reason' => 'پرداخت سفارش '.$order->order_number.($isTest ? ' (آزمایشی)' : ''), 'created_at' => now(),
                ]);
            }

            OrderEvent::create([
                'order_id' => $order->id, 'from_status' => null, 'to_status' => 'awaiting_payment',
                'note' => 'سفارش ثبت شد و در انتظار پرداخت آزمایشی است.', 'actor_type' => 'customer', 'actor_id' => $user->id,
                'is_customer_visible' => true, 'created_at' => now(),
            ]);

            PaymentAttempt::create([
                'order_id' => $order->id, 'gateway' => 'fake', 'amount' => $total,
                'status' => 'pending', 'reference' => 'TEST-'.strtoupper(bin2hex(random_bytes(8))),
                'idempotency_key' => $order->order_number.'-1', 'is_test' => true,
            ]);

            // Convert the cart: keep a record and start a fresh active cart.
            $cart->items()->delete();
            $hasActiveKey = Schema::hasColumn('carts', 'active_key');
            $cart->update(['status' => 'converted', 'coupon_code' => null, 'gift_card_code' => null, 'gift_card_amount' => 0] + ($hasActiveKey ? ['active_key' => null] : []));
            $activeKey = 'user:'.$user->id;
            $alreadyActive = $hasActiveKey && Cart::where('active_key', $activeKey)->where('status', 'active')->exists();
            if (! $alreadyActive) {
                try {
                    Cart::create(['user_id' => $user->id, 'session_key' => $this->carts->sessionKey(), 'status' => 'active'] + ($hasActiveKey ? ['active_key' => $activeKey] : []));
                } catch (QueryException) {
                    // A concurrent request already created the new active cart.
                }
            }

            return $order->load('items', 'paymentAttempts');
        });
    }

    /**
     * Cancel an unpaid (or not yet fulfilled) order. All side effects are reverted.
     * Idempotent: repeated cancellation requests never apply side effects twice.
     */
    public function cancelUnpaidOrder(Order $order, string $reason, string $actorType = 'system', ?int $actorId = null): void
    {
        DB::transaction(function () use ($order, $reason, $actorType, $actorId) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, ['awaiting_payment', 'payment_confirmed', 'processing', 'preparing', 'ready_for_shipment'], true)) {
                return;
            }
            $wasPaid = $order->isPaid();
            $isTest = (bool) $order->is_test_transaction;

            // Release or restock inventory. Test orders never consumed real stock.
            $this->inventory->releaseOrder($order, restock: $wasPaid && ! $isTest);

            // Refund gift card only for real transactions and only once.
            if (! $isTest && $order->gift_card_amount > 0) {
                $txn = GiftCardTransaction::where('order_id', $order->id)
                    ->where('type', 'redeem')->where('is_test', false)->first();
                if ($txn) {
                    $alreadyRefunded = GiftCardTransaction::where('order_id', $order->id)
                        ->where('type', 'refund')->where('is_test', false)->exists();
                    if (! $alreadyRefunded) {
                        $card = GiftCard::whereKey($txn->gift_card_id)->lockForUpdate()->first();
                        if ($card) {
                            $card->balance = (int) $card->balance + (int) $order->gift_card_amount;
                            $card->save();
                            GiftCardTransaction::create([
                                'gift_card_id' => $card->id, 'order_id' => $order->id, 'user_id' => $order->user_id,
                                'amount' => $order->gift_card_amount, 'type' => 'refund', 'is_test' => false,
                                'reason' => 'بازگشت به کارت هدیه - لغو سفارش', 'created_at' => now(),
                            ]);
                        }
                    }
                }
            }

            // Release coupon usage (real usage count decremented, test usage never counted).
            if ($order->coupon_code) {
                $usage = CouponUsage::where('order_id', $order->id)->first();
                if ($usage) {
                    if (! $usage->is_test) {
                        $coupon = Coupon::whereKey($usage->coupon_id)->lockForUpdate()->first();
                        if ($coupon) {
                            $coupon->used_count = max(0, (int) $coupon->used_count - 1);
                            $coupon->save();
                        }
                    }
                    $usage->delete();
                }
            }

            // Cancel any pending payment attempts.
            PaymentAttempt::where('order_id', $order->id)->where('status', 'pending')
                ->update(['status' => 'expired', 'failure_reason' => $reason]);

            $previous = $order->status;
            $order->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'payment_status' => $wasPaid ? 'refunded' : 'unpaid',
            ]);
            if ($wasPaid) {
                OrderRefund::firstOrCreate(
                    ['order_id' => $order->id, 'type' => $isTest ? 'test' : 'real_payment'],
                    ['amount' => (int) $order->total, 'status' => 'completed', 'reason' => $reason, 'actor_id' => $actorId]
                );
            }
            OrderEvent::create([
                'order_id' => $order->id, 'from_status' => $previous, 'to_status' => 'cancelled',
                'note' => $reason, 'actor_type' => $actorType, 'actor_id' => $actorId,
                'is_customer_visible' => true, 'created_at' => now(),
            ]);
        });
    }

    /**
     * Complete an order refund exactly once. Restores eligible inventory,
     * gift-card value. Coupon usage history is preserved by
     * business rule (coupons are not re-credited after a completed purchase).
     */
    public function processRefund(Order $order, string $actorType = 'admin', ?int $actorId = null, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $actorType, $actorId, $note) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $isTest = (bool) $order->is_test_transaction;
            $type = $isTest ? 'test' : 'real_payment';

            $existing = OrderRefund::where('order_id', $order->id)->where('type', $type)->first();
            if ($existing) {
                if ($order->status !== 'refunded' || $order->payment_status !== 'refunded') {
                    $previous = $order->status;
                    $order->update(['status' => 'refunded', 'payment_status' => 'refunded']);
                    OrderEvent::create([
                        'order_id' => $order->id, 'from_status' => $previous, 'to_status' => 'refunded',
                        'note' => 'بازگشت وجه سفارش نهایی شد.', 'actor_type' => $actorType, 'actor_id' => $actorId,
                        'is_customer_visible' => true, 'created_at' => now(),
                    ]);
                }

                return $order->fresh();
            }

            $wasPaid = $order->isPaid();

            // Restore inventory only for real paid orders whose stock was committed.
            if (! $isTest && $wasPaid) {
                $this->inventory->releaseOrder($order, restock: true);
            }

            // Restore gift-card balance only for real transactions and only once.
            if (! $isTest && $order->gift_card_amount > 0) {
                $txn = GiftCardTransaction::where('order_id', $order->id)
                    ->where('type', 'redeem')->where('is_test', false)->first();
                if ($txn) {
                    $already = GiftCardTransaction::where('order_id', $order->id)
                        ->where('type', 'refund')->where('is_test', false)->exists();
                    if (! $already) {
                        $card = GiftCard::whereKey($txn->gift_card_id)->lockForUpdate()->first();
                        if ($card) {
                            $card->balance = (int) $card->balance + (int) $order->gift_card_amount;
                            $card->save();
                            GiftCardTransaction::create([
                                'gift_card_id' => $card->id, 'order_id' => $order->id, 'user_id' => $order->user_id,
                                'amount' => $order->gift_card_amount, 'type' => 'refund', 'is_test' => false,
                                'reason' => 'بازگشت به کارت هدیه - مرجوعی سفارش', 'created_at' => now(),
                            ]);
                            OrderRefund::firstOrCreate(
                                ['order_id' => $order->id, 'type' => 'gift_card'],
                                ['amount' => (int) $order->gift_card_amount, 'status' => 'completed', 'reason' => $note, 'actor_id' => $actorId]
                            );
                        }
                    }
                }
            }

            OrderRefund::firstOrCreate(
                ['order_id' => $order->id, 'type' => $type],
                ['amount' => (int) $order->total, 'status' => 'completed', 'reason' => $note, 'actor_id' => $actorId]
            );

            $previous = $order->status;
            $order->update(['status' => 'refunded', 'payment_status' => 'refunded']);
            OrderEvent::create([
                'order_id' => $order->id, 'from_status' => $previous, 'to_status' => 'refunded',
                'note' => $note ?: ($isTest
                    ? 'بازگشت وجه آزمایشی ثبت شد (بدون جابه‌جایی پول واقعی).'
                    : 'بازگشت وجه سفارش ثبت شد.'),
                'actor_type' => $actorType, 'actor_id' => $actorId, 'is_customer_visible' => true, 'created_at' => now(),
            ]);

            return $order->fresh();
        });
    }

    /**
     * Append a private administrative order event (never visible to customers).
     */
    public function addInternalEvent(Order $order, string $note, ?int $actorId = null): OrderEvent
    {
        return OrderEvent::create([
            'order_id' => $order->id,
            'from_status' => $order->status,
            'to_status' => $order->status,
            'note' => mb_substr($note, 0, 500),
            'actor_type' => 'admin',
            'actor_id' => $actorId,
            'is_customer_visible' => false,
            'created_at' => now(),
        ]);
    }

    /**
     * Approve a customer return request and move the order into return_requested.
     */
    public function approveReturn(ReturnRequest $return, ?int $actorId = null): ReturnRequest
    {
        return DB::transaction(function () use ($return, $actorId) {
            $return = ReturnRequest::whereKey($return->id)->lockForUpdate()->firstOrFail();
            if (in_array($return->status, ['approved', 'completed'], true)) {
                return $return;
            }
            if ($return->status !== 'pending') {
                throw ValidationException::withMessages(['return' => 'این درخواست مرجوعی قابل تایید نیست.']);
            }
            $order = Order::whereKey($return->order_id)->lockForUpdate()->first();
            if (! $order) {
                throw ValidationException::withMessages(['return' => 'سفارش مربوط به این درخواست یافت نشد.']);
            }
            // Validate the order before approving: only a paid, non-cancelled
            // order in a return-compatible state may enter the return workflow.
            if (! $order->isPaid() || ! in_array($order->payment_status, ['paid', 'paid_test'], true)) {
                throw ValidationException::withMessages(['return' => 'وضعیت پرداخت سفارش برای مرجوعی مناسب نیست.']);
            }
            if (! in_array($order->status, ['shipped', 'delivered'], true)) {
                throw ValidationException::withMessages(['return' => 'وضعیت سفارش برای تایید مرجوعی مناسب نیست.']);
            }
            if (! $order->canTransitionTo('return_requested')) {
                throw ValidationException::withMessages(['return' => 'وضعیت سفارش برای تایید مرجوعی مناسب نیست.']);
            }
            $previous = $order->status;
            $updated = ['status' => 'approved', 'order_status_before' => $previous];
            $return->update($updated);
            $this->transition($order, 'return_requested', 'admin', $actorId, 'درخواست مرجوعی تایید شد.');

            return $return->fresh();
        });
    }

    /**
     * Reject a pending/approved return and restore the exact previous order
     * status (for example shipped stays shipped instead of becoming delivered).
     */
    public function rejectReturn(ReturnRequest $return, ?int $actorId = null): ReturnRequest
    {
        return DB::transaction(function () use ($return, $actorId) {
            $return = ReturnRequest::whereKey($return->id)->lockForUpdate()->firstOrFail();
            if ($return->status === 'rejected') {
                return $return;
            }
            if ($return->status === 'completed') {
                throw ValidationException::withMessages(['return' => 'درخواست مرجوعی تکمیل شده و قابل رد نیست.']);
            }
            $order = Order::whereKey($return->order_id)->lockForUpdate()->first();
            $return->update(['status' => 'rejected', 'admin_note' => 'درخواست مرجوعی رد شد.', 'active_lock' => null]);
            if ($order && $order->status === 'return_requested') {
                $restore = $return->order_status_before ?: 'delivered';
                if (in_array($restore, ['delivered', 'shipped'], true) && $order->canTransitionTo($restore)) {
                    $this->transition($order, $restore, 'admin', $actorId, 'درخواست مرجوعی رد شد.');
                }
            }

            return $return->fresh();
        });
    }

    /**
     * Complete a return after the item was physically received and inspected.
     * Requires an approved request; stock and gift-card value are only
     * restored here, once, through the idempotent refund workflow.
     */
    public function completeReturn(ReturnRequest $return, ?int $actorId = null): ReturnRequest
    {
        return DB::transaction(function () use ($return, $actorId) {
            $return = ReturnRequest::whereKey($return->id)->lockForUpdate()->firstOrFail();
            if ($return->status === 'completed') {
                return $return;
            }
            if ($return->status === 'rejected') {
                throw ValidationException::withMessages(['return' => 'درخواست مرجوعی رد شده است.']);
            }
            if ($return->status !== 'approved') {
                throw ValidationException::withMessages(['return' => 'ابتدا باید درخواست مرجوعی تایید شود.']);
            }
            $order = Order::whereKey($return->order_id)->lockForUpdate()->first();
            if (! $order) {
                throw ValidationException::withMessages(['return' => 'سفارش مربوط به این درخواست یافت نشد.']);
            }
            if (! $order->isPaid() || ! in_array($order->payment_status, ['paid', 'paid_test'], true)) {
                throw ValidationException::withMessages(['return' => 'وضعیت پرداخت سفارش برای تکمیل مرجوعی مناسب نیست.']);
            }
            // Approval must have moved the order into return_requested; never
            // mark completed against an incompatible order state.
            if ($order->status !== 'return_requested') {
                throw ValidationException::withMessages(['return' => 'وضعیت سفارش برای تکمیل مرجوعی مناسب نیست.']);
            }
            if (! $order->canTransitionTo('returned')) {
                throw ValidationException::withMessages(['return' => 'وضعیت سفارش برای تکمیل مرجوعی مناسب نیست.']);
            }
            $return->update(['status' => 'completed', 'active_lock' => null]);

            $this->transition($order, 'returned', 'admin', $actorId, 'کالای مرجوعی دریافت و بررسی شد.');
            $order->refresh();
            if (in_array($order->status, ['returned', 'refund_pending', 'cancelled'], true)) {
                $this->processRefund($order, 'admin', $actorId, 'بازگشت وجه مرجوعی');
            } else {
                throw ValidationException::withMessages(['return' => 'وضعیت سفارش برای تکمیل مرجوعی مناسب نیست.']);
            }

            return $return->fresh();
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
            if ($toStatus === 'refunded') {
                return $this->processRefund($order, $actorType, $actorId, $note);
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
            $order->update($updates);

            OrderEvent::create([
                'order_id' => $order->id, 'from_status' => $previous, 'to_status' => $toStatus,
                'note' => $note, 'actor_type' => $actorType, 'actor_id' => $actorId,
                'is_customer_visible' => true, 'created_at' => now(),
            ]);

            return $order->fresh();
        });
    }
}
