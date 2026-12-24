<?php

namespace App\Services;

use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\User;
use Illuminate\Support\Collection;

class DiscountService
{
    /**
     * Validate a coupon code against the current cart.
     *
     * @param  Collection<int, CartItem>  $items
     * @return array{ok:bool, message:string, discount:int, coupon:?Coupon}
     */
    public function validateCode(?string $code, ?User $user, Collection $items): array
    {
        $code = trim((string) $code);
        if ($code === '') {
            return ['ok' => false, 'message' => 'کد تخفیف را وارد کنید.', 'discount' => 0, 'coupon' => null];
        }
        $coupon = Coupon::whereRaw('UPPER(code) = ?', [mb_strtoupper($code)])->first();
        if (! $coupon) {
            return ['ok' => false, 'message' => 'کد تخفیف یافت نشد.', 'discount' => 0, 'coupon' => null];
        }

        return $this->validateCoupon($coupon, $user, $items);
    }

    /**
     * @param  Collection<int, CartItem>  $items
     * @return array{ok:bool, message:string, discount:int, coupon:?Coupon}
     */
    public function validateCoupon(Coupon $coupon, ?User $user, Collection $items): array
    {
        $subtotal = $this->subtotal($items);

        if (! $coupon->is_active) {
            return $this->fail('این کد تخفیف فعال نیست.');
        }
        if ($coupon->starts_at && $coupon->starts_at->isFuture()) {
            return $this->fail('این کد تخفیف هنوز فعال نشده است.');
        }
        if ($coupon->ends_at && $coupon->ends_at->isPast()) {
            return $this->fail('این کد تخفیف منقضی شده است.');
        }
        // used_count only tracks real (non-test) completed/active usages.
        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            return $this->fail('ظرفیت استفاده از این کد تخفیف پر شده است.');
        }
        if ($coupon->min_order_total > 0 && $subtotal < $coupon->min_order_total) {
            return $this->fail('حداقل مبلغ سفارش برای این کد '.toman($coupon->min_order_total).' است.');
        }
        if ($user) {
            // Sandbox (test) usages never exhaust the real per-customer quota.
            $used = $coupon->usages()->where('user_id', $user->id)->where('is_test', false)->count();
            if ($used >= $coupon->per_user_limit) {
                return $this->fail('شما قبلا از این کد تخفیف استفاده کرده‌اید.');
            }
        }

        $discount = $this->computeDiscount($coupon, $items);
        if ($discount <= 0) {
            return $this->fail('این کد برای اقلام سبد خرید شما قابل استفاده نیست.');
        }

        return ['ok' => true, 'message' => 'کد تخفیف اعمال شد.', 'discount' => $discount, 'coupon' => $coupon];
    }

    /**
     * Find the best valid automatic promotion for the cart.
     *
     * @param  Collection<int, CartItem>  $items
     */
    public function bestAutomatic(?User $user, Collection $items): ?array
    {
        $coupons = Coupon::where('is_automatic', true)->where('is_active', true)->orderBy('id')->get();
        $best = null;
        foreach ($coupons as $coupon) {
            $res = $this->validateCoupon($coupon, $user, $items);
            if ($res['ok'] && (! $best || $res['discount'] > $best['discount'])) {
                $best = $res;
            }
        }

        return $best;
    }

    /**
     * @param  Collection<int, CartItem>  $items
     */
    public function computeDiscount(Coupon $coupon, Collection $items): int
    {
        $eligible = 0;
        foreach ($items as $item) {
            $product = $item->product;
            if (! $product) {
                continue;
            }
            if ($coupon->product_id && $product->id !== $coupon->product_id) {
                continue;
            }
            if ($coupon->category_id) {
                $categoryIds = $product->category ? $product->category->descendantIds() : [];
                if (! in_array($coupon->category_id, $categoryIds, true)) {
                    continue;
                }
            }
            $eligible += $item->unitPrice() * $item->quantity;
        }
        if ($eligible <= 0) {
            return 0;
        }
        $discount = $coupon->type === 'percent'
            ? (int) floor($eligible * min(100, max(0, (int) $coupon->value)) / 100)
            : (int) max(0, (int) $coupon->value);
        if ($coupon->max_discount) {
            $discount = min($discount, (int) $coupon->max_discount);
        }

        return max(0, min($discount, $eligible));
    }

    /**
     * @param  Collection<int, CartItem>  $items
     */
    public function subtotal(Collection $items): int
    {
        return (int) $items->sum(fn (CartItem $item) => $item->unitPrice() * $item->quantity);
    }

    private function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message, 'discount' => 0, 'coupon' => null];
    }
}
