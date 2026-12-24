<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\GiftCard;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingMethod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartService
{
    public const SESSION_KEY = 'eli_cart_key';

    public function __construct(
        private DiscountService $discounts,
        private ShippingService $shipping,
        private LoyaltyService $loyalty,
    ) {
    }

    public function sessionKey(): string
    {
        if (! session()->has(self::SESSION_KEY)) {
            session([self::SESSION_KEY => bin2hex(random_bytes(20))]);
        }

        return (string) session(self::SESSION_KEY);
    }

    public function cart(bool $create = true): ?Cart
    {
        if (auth()->check()) {
            $cart = Cart::where('user_id', auth()->id())->where('status', 'active')->first();
            if (! $cart && $create) {
                $cart = Cart::create(['user_id' => auth()->id(), 'session_key' => $this->sessionKey(), 'status' => 'active']);
            }
        } else {
            $cart = Cart::whereNull('user_id')->where('session_key', $this->sessionKey())->where('status', 'active')->first();
            if (! $cart && $create) {
                $cart = Cart::create(['session_key' => $this->sessionKey(), 'status' => 'active']);
            }
        }
        if ($cart) {
            $cart->forceFill(['last_activity_at' => now()])->saveQuietly();
        }

        return $cart;
    }

    /**
     * Merge a guest cart into the customer's cart after OTP login.
     */
    public function mergeGuestCart(int $userId): void
    {
        $guest = Cart::whereNull('user_id')->where('session_key', $this->sessionKey())->where('status', 'active')->first();
        if (! $guest) {
            return;
        }
        $userCart = Cart::firstOrCreate(['user_id' => $userId, 'status' => 'active'], ['session_key' => $this->sessionKey()]);

        DB::transaction(function () use ($guest, $userCart) {
            foreach ($guest->items as $item) {
                $existing = $userCart->items()->where('product_id', $item->product_id)->where('variant_id', $item->variant_id)->first();
                if ($existing) {
                    $max = $this->maxQuantityFor($item->product, $item->variant);
                    $existing->update(['quantity' => min($max, $existing->quantity + $item->quantity)]);
                } else {
                    $userCart->items()->create($item->only(['product_id', 'variant_id', 'quantity']));
                }
            }
            $userCart->update(['coupon_code' => $userCart->coupon_code ?: $guest->coupon_code, 'gift_card_code' => $userCart->gift_card_code ?: $guest->gift_card_code]);
            $guest->items()->delete();
            $guest->update(['status' => 'converted']);
        });
    }

    private function maxQuantityFor(?Product $product, ?ProductVariant $variant): int
    {
        $limit = 10;
        if ($variant) {
            $limit = min($limit, $variant->availableQuantity());
        }

        return max(0, $limit);
    }

    /**
     * @throws ValidationException
     */
    public function add(int $productId, ?int $variantId, int $quantity = 1): CartItem
    {
        $quantity = max(1, min(10, $quantity));
        $product = Product::active()->find($productId);
        if (! $product) {
            throw ValidationException::withMessages(['cart' => 'این محصول در دسترس نیست.']);
        }

        $variants = $product->variants()->where('is_active', true)->get();
        $variant = null;
        if ($variants->isNotEmpty()) {
            $variant = $variants->firstWhere('id', $variantId);
            if (! $variant) {
                throw ValidationException::withMessages(['cart' => 'لطفا رنگ و سایز محصول را انتخاب کنید.']);
            }
        }

        $cart = $this->cart();
        $existing = $cart->items()->where('product_id', $product->id)->where('variant_id', $variant?->id)->first();
        $newQty = $quantity + ($existing->quantity ?? 0);
        if ($newQty > 10) {
            throw ValidationException::withMessages(['cart' => 'حداکثر تعداد مجاز برای هر قلم ۱۰ عدد است.']);
        }
        if ($variant && $newQty > $variant->availableQuantity()) {
            throw ValidationException::withMessages(['cart' => 'موجودی کافی نیست. در حال حاضر '.$variant->availableQuantity().' عدد موجود است.']);
        }

        if ($existing) {
            $existing->update(['quantity' => $newQty]);

            return $existing;
        }

        return $cart->items()->create(['product_id' => $product->id, 'variant_id' => $variant?->id, 'quantity' => $quantity]);
    }

    public function updateQuantity(int $itemId, int $quantity): void
    {
        $cart = $this->cart();
        $item = $cart->items()->with('product', 'variant')->findOrFail($itemId);
        if ($quantity <= 0) {
            $item->delete();

            return;
        }
        if ($quantity > 10) {
            throw ValidationException::withMessages(['cart' => 'حداکثر تعداد مجاز برای هر قلم ۱۰ عدد است.']);
        }
        if ($item->variant && $quantity > $item->variant->availableQuantity()) {
            throw ValidationException::withMessages(['cart' => 'موجودی کافی نیست. در حال حاضر '.$item->variant->availableQuantity().' عدد موجود است.']);
        }
        $item->update(['quantity' => $quantity]);
    }

    public function removeItem(int $itemId): void
    {
        $cart = $this->cart();
        $cart->items()->whereKey($itemId)->delete();
    }

    public function clear(?Cart $cart = null): void
    {
        $cart = $cart ?? $this->cart(false);
        if ($cart) {
            $cart->items()->delete();
            $cart->update(['coupon_code' => null, 'gift_card_code' => null, 'gift_card_amount' => 0]);
        }
    }

    public function count(): int
    {
        $cart = $this->cart(false);
        if (! $cart) {
            return 0;
        }

        return (int) $cart->items()->sum('quantity');
    }

    /**
     * @return array{ok:bool, message:string}
     */
    public function applyCoupon(string $code): array
    {
        $cart = $this->cart();
        $items = $cart->items()->with('product.category')->get();
        if ($items->isEmpty()) {
            return ['ok' => false, 'message' => 'سبد خرید شما خالی است.'];
        }
        $result = $this->discounts->validateCode($code, auth()->user(), $items);
        if (! $result['ok']) {
            return ['ok' => false, 'message' => $result['message']];
        }
        $cart->update(['coupon_code' => $result['coupon']->code]);

        return ['ok' => true, 'message' => 'کد تخفیف اعمال شد: '.toman($result['discount']).' تخفیف'];
    }

    public function removeCoupon(): void
    {
        $cart = $this->cart(false);
        $cart?->update(['coupon_code' => null]);
    }

    /**
     * @return array{ok:bool, message:string}
     */
    public function applyGiftCard(string $code): array
    {
        $code = trim($code);
        $gift = GiftCard::where('code', $code)->first();
        if (! $gift || ! $gift->isValid()) {
            return ['ok' => false, 'message' => 'کارت هدیه معتبر نیست یا موجودی آن تمام شده است.'];
        }
        if ($gift->issued_to_user_id && auth()->check() && $gift->issued_to_user_id !== auth()->id()) {
            return ['ok' => false, 'message' => 'این کارت هدیه به حساب شما تعلق ندارد.'];
        }
        $this->cart()->update(['gift_card_code' => $gift->code]);

        return ['ok' => true, 'message' => 'کارت هدیه اعمال شد.'];
    }

    public function removeGiftCard(): void
    {
        $this->cart(false)?->update(['gift_card_code' => null, 'gift_card_amount' => 0]);
    }

    /**
     * Recalculate the cart totals on the server. Never trust client prices.
     */
    public function totals(?ShippingMethod $method = null, int $redeemPoints = 0): array
    {
        $cart = $this->cart(false);
        if (! $cart) {
            return $this->emptyTotals();
        }
        $items = $cart->items()->with('product.category', 'variant')->get();
        if ($items->isEmpty()) {
            return $this->emptyTotals();
        }

        $subtotal = (int) $items->sum(fn (CartItem $item) => $item->unitPrice() * $item->quantity);
        $quantity = (int) $items->sum('quantity');
        $user = auth()->user();

        $coupon = null;
        $discount = 0;
        $couponError = null;
        if ($cart->coupon_code) {
            $result = $this->discounts->validateCode($cart->coupon_code, $user, $items);
            if ($result['ok']) {
                $coupon = $result['coupon'];
                $discount = $result['discount'];
            } else {
                $couponError = $result['message'];
            }
        } else {
            $auto = $this->discounts->bestAutomatic($user, $items);
            if ($auto) {
                $coupon = $auto['coupon'];
                $discount = $auto['discount'];
            }
        }

        $shipping = $method ? $this->shipping->cost($method, $subtotal, $quantity) : 0;
        $beforeLoyalty = max(0, $subtotal - $discount + $shipping);

        $loyaltyPoints = 0;
        $loyaltyDiscount = 0;
        if ($redeemPoints > 0 && $user) {
            $loyalty = $this->loyalty->maxRedeemable($user, $beforeLoyalty);
            $loyaltyPoints = min($redeemPoints, $loyalty['points']);
            $loyaltyDiscount = $loyaltyPoints * (int) setting('loyalty_point_value_toman', 500);
            $loyaltyDiscount = min($loyaltyDiscount, $beforeLoyalty);
        }

        $afterLoyalty = max(0, $beforeLoyalty - $loyaltyDiscount);

        $giftAmount = 0;
        $giftCard = null;
        $giftError = null;
        if ($cart->gift_card_code) {
            $gift = GiftCard::where('code', $cart->gift_card_code)->first();
            if ($gift && $gift->isValid() && (! $gift->issued_to_user_id || ! $user || $gift->issued_to_user_id === $user->id)) {
                $giftCard = $gift;
                $giftAmount = min($gift->balance, $afterLoyalty);
            } else {
                $giftError = 'کارت هدیه معتبر نیست.';
            }
        }

        $total = max(0, $afterLoyalty - $giftAmount);

        return [
            'has_items' => true,
            'cart' => $cart,
            'items' => $items,
            'quantity' => $quantity,
            'subtotal' => $subtotal,
            'coupon' => $coupon,
            'coupon_code' => $cart->coupon_code,
            'coupon_error' => $couponError,
            'discount' => $discount,
            'shipping' => $shipping,
            'loyalty_points' => $loyaltyPoints,
            'loyalty_discount' => $loyaltyDiscount,
            'gift_card' => $giftCard,
            'gift_card_amount' => $giftAmount,
            'gift_card_error' => $giftError,
            'before_loyalty' => $beforeLoyalty,
            'after_loyalty' => $afterLoyalty,
            'total' => $total,
        ];
    }

    private function emptyTotals(): array
    {
        return [
            'has_items' => false, 'cart' => null, 'items' => collect(), 'quantity' => 0, 'subtotal' => 0,
            'coupon' => null, 'coupon_code' => null, 'coupon_error' => null, 'discount' => 0, 'shipping' => 0,
            'loyalty_points' => 0, 'loyalty_discount' => 0, 'gift_card' => null, 'gift_card_amount' => 0,
            'gift_card_error' => null, 'before_loyalty' => 0, 'after_loyalty' => 0, 'total' => 0,
        ];
    }
}
