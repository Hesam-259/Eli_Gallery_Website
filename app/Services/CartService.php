<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\GiftCard;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingMethod;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CartService
{
    public const SESSION_KEY = 'eli_cart_key';

    public function __construct(
        private DiscountService $discounts,
        private ShippingService $shipping,
    ) {}

    public function sessionKey(): string
    {
        if (! session()->has(self::SESSION_KEY)) {
            session([self::SESSION_KEY => bin2hex(random_bytes(20))]);
        }

        return (string) session(self::SESSION_KEY);
    }

    public function cart(bool $create = true): ?Cart
    {
        $key = auth()->check() ? 'user:'.auth()->id() : 'guest:'.$this->sessionKey();
        $find = function (): ?Cart {
            if (auth()->check()) {
                return Cart::where('user_id', auth()->id())->where('status', 'active')->orderBy('id')->first();
            }

            return Cart::whereNull('user_id')->where('session_key', $this->sessionKey())->where('status', 'active')->orderBy('id')->first();
        };

        if (! $create) {
            $cart = $find();
        } else {
            $cart = $find();
            if (! $cart) {
                try {
                    // Serialise creation, then rely on the unique carts.active_key
                    // constraint as the final DB-level guarantee. On lock timeout we
                    // never fall back to an unlocked create path (fail closed).
                    $cart = Cache::lock('eli:cart-resolve:'.sha1($key), 5)->block(5, function () use ($find, $key): Cart {
                        $existing = $find();
                        if ($existing) {
                            return $existing;
                        }
                        $attributes = auth()->check()
                            ? ['user_id' => auth()->id(), 'session_key' => $this->sessionKey()]
                            : ['session_key' => $this->sessionKey()];
                        $hasActiveKey = Schema::hasColumn('carts', 'active_key');
                        try {
                            return Cart::create($attributes + ['status' => 'active'] + ($hasActiveKey ? ['active_key' => $key] : []));
                        } catch (QueryException $e) {
                            $raced = $hasActiveKey ? Cart::where('active_key', $key)->where('status', 'active')->first() : null;
                            if ($raced) {
                                return $raced;
                            }
                            throw $e;
                        }
                    });
                } catch (LockTimeoutException) {
                    throw ValidationException::withMessages(['cart' => 'سیستم در حال پردازش درخواست‌های زیاد است. لطفا چند لحظه بعد دوباره تلاش کنید.']);
                }
            }
        }
        if ($cart) {
            $cart->forceFill(['last_activity_at' => now()])->saveQuietly();
        }

        return $cart;
    }

    /**
     * Merge a guest cart into the customer's cart after OTP login.
     * Unavailable or invalid lines are skipped and reported back to the caller.
     *
     * @return array<int, string> human readable warnings
     */
    public function mergeGuestCart(int $userId): array
    {
        $guest = Cart::whereNull('user_id')->where('session_key', $this->sessionKey())->where('status', 'active')->first();
        if (! $guest) {
            return [];
        }
        $warnings = [];

        DB::transaction(function () use ($guest, $userId, &$warnings) {
            $guest = Cart::whereKey($guest->id)->lockForUpdate()->first();
            if (! $guest) {
                return;
            }
            $hasActiveKey = Schema::hasColumn('carts', 'active_key');
            $userCart = Cart::where('user_id', $userId)->where('status', 'active')->lockForUpdate()->first();
            if (! $userCart) {
                $userKey = 'user:'.$userId;
                try {
                    $userCart = Cart::create(['user_id' => $userId, 'status' => 'active', 'session_key' => $this->sessionKey()] + ($hasActiveKey ? ['active_key' => $userKey] : []));
                } catch (QueryException $e) {
                    $userCart = $hasActiveKey ? Cart::where('active_key', $userKey)->where('status', 'active')->lockForUpdate()->first() : null;
                    if (! $userCart) {
                        throw $e;
                    }
                }
            }
            foreach ($guest->items()->with('product', 'variant')->get() as $item) {
                $product = $item->product;
                $variant = $item->variant;
                $quantity = max(1, min(10, (int) $item->quantity));
                try {
                    $this->assertLinePurchasable($product, $variant, $quantity);
                } catch (ValidationException $e) {
                    $warnings[] = ($product?->name ? '«'.$product->name.'»: ' : '').collect($e->errors())->flatten()->first();

                    continue;
                }

                $variantKey = $variant?->id ? (string) $variant->id : '0';
                $hasVariantKey = Schema::hasColumn('cart_items', 'variant_key');
                $existing = $userCart->items()->where('product_id', $product->id)
                    ->when($hasVariantKey, fn ($q) => $q->where('variant_key', $variantKey), fn ($q) => $q->where('variant_id', $variant?->id))
                    ->first();
                if ($existing) {
                    $max = $this->maxQuantityFor($product, $variant);
                    if ($max <= 0) {
                        $warnings[] = '«'.$product->name.'» موجود نیست و از سبد خرید حذف شد.';

                        continue;
                    }
                    $existing->update(['quantity' => min($max, (int) $existing->quantity + $quantity)]);
                } else {
                    $userCart->items()->create(array_merge([
                        'product_id' => $product->id,
                        'variant_id' => $variant?->id,
                        'quantity' => $quantity,
                    ], $hasVariantKey ? ['variant_key' => $variantKey] : []));
                }
            }

            // Transfer coupon and gift card only when they are still valid for this customer.
            if (! $userCart->coupon_code && $guest->coupon_code) {
                $items = $userCart->items()->with('product.category', 'variant')->get();
                $user = $userCart->user;
                if ($items->isNotEmpty() && $user) {
                    $res = $this->discounts->validateCode($guest->coupon_code, $user, $items);
                    if ($res['ok']) {
                        $userCart->coupon_code = $guest->coupon_code;
                    } else {
                        $warnings[] = 'کد تخفیف سبد مهمان اعمال نشد: '.$res['message'];
                    }
                }
                $userCart->save();
            }
            if (! $userCart->gift_card_code && $guest->gift_card_code) {
                $gift = GiftCard::where('code', $guest->gift_card_code)->first();
                if ($gift && $gift->isValid() && (! $gift->issued_to_user_id || (int) $gift->issued_to_user_id === (int) $userId)) {
                    $userCart->gift_card_code = $guest->gift_card_code;
                    $userCart->save();
                } else {
                    $warnings[] = 'کارت هدیه سبد مهمان معتبر نبود و اعمال نشد.';
                }
            }

            $guest->items()->delete();
            $guest->update(['status' => 'converted'] + (Schema::hasColumn('carts', 'active_key') ? ['active_key' => null] : []));
        });

        return $warnings;
    }

    /**
     * Validate that a product/variant pair is purchasable at the requested quantity.
     * Products that have variants are never silently treated as variant-less when no
     * active variant exists.
     */
    private function assertLinePurchasable(?Product $product, ?ProductVariant $variant, int $quantity): void
    {
        if (! $product || ! $product->is_active) {
            throw ValidationException::withMessages(['cart' => 'این محصول در دسترس نیست.']);
        }
        $hasAnyVariant = $product->variants()->exists();
        if (! $hasAnyVariant) {
            // Inventory is tracked per variant. A product without any variant has no
            // controllable stock, so it must never be purchasable (fail closed).
            throw ValidationException::withMessages(['cart' => 'این محصول تنوع فعال ندارد و موجودی قابل کنترلی برای فروش ندارد.']);
        }
        if (! $variant || (int) $variant->product_id !== (int) $product->id) {
            $hasActive = $product->variants()->where('is_active', true)->exists();
            throw ValidationException::withMessages(['cart' => $hasActive
                ? 'لطفا رنگ و سایز محصول را انتخاب کنید.'
                : 'این محصول در حال حاضر تنوع فعال ندارد و قابل خرید نیست.']);
        }
        if (! $variant->is_active) {
            throw ValidationException::withMessages(['cart' => 'این تنوع محصول دیگر فعال نیست. لطفا گزینه دیگری انتخاب کنید.']);
        }
        if ($quantity < 1) {
            throw ValidationException::withMessages(['cart' => 'تعداد انتخاب‌شده نامعتبر است.']);
        }
        $unitPrice = (int) $product->price + (int) ($variant?->price_adjustment ?? 0);
        if ($unitPrice <= 0) {
            throw ValidationException::withMessages(['cart' => 'قیمت این محصول نامعتبر است و قابل خرید نیست.']);
        }
        if ($variant && $quantity > $variant->availableQuantity()) {
            throw ValidationException::withMessages(['cart' => 'موجودی کافی نیست. در حال حاضر '.$variant->availableQuantity().' عدد موجود است.']);
        }
        if (! $variant && $quantity > 10) {
            throw ValidationException::withMessages(['cart' => 'حداکثر تعداد مجاز برای هر قلم ۱۰ عدد است.']);
        }
    }

    private function maxQuantityFor(?Product $product, ?ProductVariant $variant): int
    {
        if (! $product || ! $product->is_active) {
            return 0;
        }
        $hasAnyVariant = $product->variants()->exists();
        if (! $hasAnyVariant || ! $variant || ! $variant->is_active || (int) $variant->product_id !== (int) $product->id) {
            return 0;
        }
        $unitPrice = (int) $product->price + (int) $variant->price_adjustment;
        if ($unitPrice <= 0) {
            return 0;
        }

        return max(0, min(10, $variant->availableQuantity()));
    }

    /**
     * @throws ValidationException
     */
    public function add(int $productId, ?int $variantId, int $quantity = 1): CartItem
    {
        $quantity = max(1, min(10, $quantity));

        return DB::transaction(function () use ($productId, $variantId, $quantity) {
            // Lock the cart row first, then mutate its items. All add/update/remove
            // operations on one cart are serialised by this row lock.
            $cart = $this->cart();
            $cart = Cart::whereKey($cart->id)->lockForUpdate()->firstOrFail();

            $product = Product::active()->lockForUpdate()->find($productId);
            if (! $product) {
                throw ValidationException::withMessages(['cart' => 'این محصول در دسترس نیست.']);
            }

            $hasAnyVariant = $product->variants()->exists();
            $variant = null;
            if (! $hasAnyVariant) {
                throw ValidationException::withMessages(['cart' => 'این محصول تنوع فعال ندارد و موجودی قابل کنترلی برای فروش ندارد.']);
            }
            if ($variantId) {
                $variant = $product->variants()->where('is_active', true)->find($variantId);
            }
            if (! $variant) {
                $hasActive = $product->variants()->where('is_active', true)->exists();
                throw ValidationException::withMessages(['cart' => $hasActive
                    ? 'لطفا رنگ و سایز محصول را انتخاب کنید.'
                    : 'این محصول در حال حاضر تنوع فعال ندارد و قابل خرید نیست.']);
            }

            $variantKey = $variant?->id ? (string) $variant->id : '0';
            $hasVariantKey = Schema::hasColumn('cart_items', 'variant_key');
            $existing = $cart->items()
                ->where('product_id', $product->id)
                ->when($hasVariantKey, fn ($q) => $q->where('variant_key', $variantKey), fn ($q) => $q->where('variant_id', $variant?->id))
                ->lockForUpdate()
                ->first();
            $newQty = $quantity + ($existing->quantity ?? 0);
            if ($newQty > 10) {
                throw ValidationException::withMessages(['cart' => 'حداکثر تعداد مجاز برای هر قلم ۱۰ عدد است.']);
            }
            $this->assertLinePurchasable($product, $variant, $newQty);

            if ($existing) {
                $existing->update(['quantity' => $newQty]);

                return $existing;
            }

            return $cart->items()->create(array_merge([
                'product_id' => $product->id, 'variant_id' => $variant?->id,
                'quantity' => $quantity,
            ], $hasVariantKey ? ['variant_key' => $variantKey] : []));
        });
    }

    public function updateQuantity(int $itemId, int $quantity): void
    {
        DB::transaction(function () use ($itemId, $quantity) {
            $cart = $this->cart();
            if (! $cart) {
                throw ValidationException::withMessages(['cart' => 'سبد خرید یافت نشد.']);
            }
            $cart = Cart::whereKey($cart->id)->lockForUpdate()->firstOrFail();
            $item = $cart->items()->with('product', 'variant')->lockForUpdate()->findOrFail($itemId);
            if ($quantity <= 0) {
                $item->delete();

                return;
            }
            if ($quantity > 10) {
                throw ValidationException::withMessages(['cart' => 'حداکثر تعداد مجاز برای هر قلم ۱۰ عدد است.']);
            }
            $this->assertLinePurchasable($item->product, $item->variant, (int) $quantity);
            $item->update(['quantity' => (int) $quantity]);
        });
    }

    public function removeItem(int $itemId): void
    {
        DB::transaction(function () use ($itemId) {
            $cart = $this->cart();
            if (! $cart) {
                return;
            }
            Cart::whereKey($cart->id)->lockForUpdate()->first();
            $cart->items()->whereKey($itemId)->delete();
        });
    }

    public function clear(?Cart $cart = null): void
    {
        DB::transaction(function () use ($cart) {
            $cart = $cart ?? $this->cart(false);
            if (! $cart) {
                return;
            }
            $locked = Cart::whereKey($cart->id)->lockForUpdate()->first();
            if (! $locked) {
                return;
            }
            $locked->items()->delete();
            $locked->update(['coupon_code' => null, 'gift_card_code' => null, 'gift_card_amount' => 0]);
        });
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
        if (! $cart) {
            return ['ok' => false, 'message' => 'سبد خرید شما خالی است.'];
        }

        return DB::transaction(function () use ($cart, $code) {
            // Mutation happens under transaction + cart row lock, never before it.
            $cart = Cart::whereKey($cart->id)->lockForUpdate()->first();
            if (! $cart || $cart->status !== 'active') {
                return ['ok' => false, 'message' => 'سبد خرید شما معتبر نیست.'];
            }
            $items = $cart->items()->with('product.category', 'product.variants', 'variant')->get();
            if ($items->isEmpty()) {
                return ['ok' => false, 'message' => 'سبد خرید شما خالی است.'];
            }
            $result = $this->discounts->validateCode($code, auth()->user(), $items);
            if (! $result['ok']) {
                return ['ok' => false, 'message' => $result['message']];
            }
            $cart->update(['coupon_code' => $result['coupon']->code]);

            return ['ok' => true, 'message' => 'کد تخفیف اعمال شد: '.toman($result['discount']).' تخفیف'];
        });
    }

    public function removeCoupon(): void
    {
        $cart = $this->cart(false);
        if (! $cart) {
            return;
        }
        DB::transaction(function () use ($cart) {
            $locked = Cart::whereKey($cart->id)->lockForUpdate()->first();
            if ($locked && $locked->status === 'active') {
                $locked->update(['coupon_code' => null]);
            }
        });
    }

    /**
     * @return array{ok:bool, message:string}
     */
    public function applyGiftCard(string $code): array
    {
        $code = trim($code);
        if ($code === '') {
            return ['ok' => false, 'message' => 'کارت هدیه معتبر نیست یا موجودی آن تمام شده است.'];
        }
        $cart = $this->cart();
        if (! $cart) {
            return ['ok' => false, 'message' => 'سبد خرید شما خالی است.'];
        }

        return DB::transaction(function () use ($cart, $code) {
            $lockedCart = Cart::whereKey($cart->id)->lockForUpdate()->first();
            if (! $lockedCart || $lockedCart->status !== 'active') {
                return ['ok' => false, 'message' => 'سبد خرید شما معتبر نیست.'];
            }
            $gift = GiftCard::where('code', $code)->lockForUpdate()->first();
            if (! $gift || ! $gift->isValid()) {
                return ['ok' => false, 'message' => 'کارت هدیه معتبر نیست یا موجودی آن تمام شده است.'];
            }
            if ($gift->issued_to_user_id && auth()->check() && (int) $gift->issued_to_user_id !== (int) auth()->id()) {
                return ['ok' => false, 'message' => 'این کارت هدیه به حساب شما تعلق ندارد.'];
            }
            if ($gift->issued_to_user_id && ! auth()->check()) {
                return ['ok' => false, 'message' => 'برای استفاده از این کارت هدیه وارد حساب کاربری شوید.'];
            }
            $lockedCart->update(['gift_card_code' => $gift->code]);

            return ['ok' => true, 'message' => 'کارت هدیه اعمال شد.'];
        });
    }

    public function removeGiftCard(): void
    {
        $cart = $this->cart(false);
        if (! $cart) {
            return;
        }
        DB::transaction(function () use ($cart) {
            $locked = Cart::whereKey($cart->id)->lockForUpdate()->first();
            if ($locked && $locked->status === 'active') {
                $locked->update(['gift_card_code' => null, 'gift_card_amount' => 0]);
            }
        });
    }

    /**
     * Human readable issues for cart lines that became unavailable after being added.
     *
     * @param  Collection<int, CartItem>  $items
     * @return array<int, string>
     */
    public function issues($items): array
    {
        $issues = [];
        foreach ($items as $item) {
            $product = $item->product;
            $variant = $item->variant;
            try {
                $this->assertLinePurchasable($product, $variant, (int) $item->quantity);
            } catch (ValidationException $e) {
                $issues[] = ($product?->name ? '«'.$product->name.'»: ' : '').collect($e->errors())->flatten()->first();
            }
        }

        return $issues;
    }

    /**
     * Recalculate the cart totals on the server. Never trust client prices.
     * Formula: total = subtotal - coupon/automatic discount + shipping - gift card.
     */
    public function totals(?ShippingMethod $method = null): array
    {
        $cart = $this->cart(false);
        if (! $cart) {
            return $this->emptyTotals();
        }
        $items = $cart->items()->with('product.category', 'product.variants', 'variant')->get();
        if ($items->isEmpty()) {
            return $this->emptyTotals();
        }

        $issues = $this->issues($items);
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

        $shipping = 0;
        if ($method) {
            $shipping = $this->shipping->cost($method, $subtotal, $quantity);
        }
        $beforeGift = max(0, $subtotal - $discount + $shipping);

        $giftAmount = 0;
        $giftCard = null;
        $giftError = null;
        if ($cart->gift_card_code) {
            $gift = GiftCard::where('code', $cart->gift_card_code)->first();
            if ($gift && $gift->isValid() && (! $gift->issued_to_user_id || ! $user || (int) $gift->issued_to_user_id === (int) $user->id)) {
                $giftCard = $gift;
                $giftAmount = min($gift->balance, $beforeGift);
            } else {
                $giftError = 'کارت هدیه معتبر نیست.';
            }
        }

        $total = max(0, $beforeGift - $giftAmount);

        return [
            'has_items' => true,
            'cart' => $cart,
            'items' => $items,
            'issues' => $issues,
            'quantity' => $quantity,
            'subtotal' => $subtotal,
            'coupon' => $coupon,
            'coupon_code' => $cart->coupon_code,
            'coupon_error' => $couponError,
            'discount' => $discount,
            'shipping' => $shipping,
            'gift_card' => $giftCard,
            'gift_card_amount' => $giftAmount,
            'gift_card_error' => $giftError,
            'total' => $total,
        ];
    }

    private function emptyTotals(): array
    {
        return [
            'has_items' => false, 'cart' => null, 'items' => collect(), 'issues' => [], 'quantity' => 0, 'subtotal' => 0,
            'coupon' => null, 'coupon_code' => null, 'coupon_error' => null, 'discount' => 0, 'shipping' => 0,
            'gift_card' => null, 'gift_card_amount' => 0, 'gift_card_error' => null, 'total' => 0,
        ];
    }
}
