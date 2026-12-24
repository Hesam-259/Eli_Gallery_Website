<?php

namespace App\Services;

use App\Models\ShippingMethod;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ShippingService
{
    /**
     * Active shipping methods with calculated cost for a province and cart totals.
     *
     * @return Collection<int, ShippingMethod>
     */
    public function options(?string $province, int $subtotal, int $quantity): Collection
    {
        return ShippingMethod::active()->get()
            ->filter(fn (ShippingMethod $m) => $m->availableForProvince($province))
            ->filter(fn (ShippingMethod $m) => ! $m->min_order_total || $subtotal >= $m->min_order_total)
            ->map(function (ShippingMethod $m) use ($subtotal, $quantity) {
                $m->computed_cost = $this->cost($m, $subtotal, $quantity);
                $m->eta_label = 'بین '.$m->eta_min_days.' تا '.$m->eta_max_days.' روز کاری';

                return $m;
            })
            ->values();
    }

    public function cost(ShippingMethod $method, int $subtotal, int $quantity): int
    {
        if ($method->free_shipping_threshold && $subtotal >= $method->free_shipping_threshold) {
            return 0;
        }

        $cost = match ($method->type) {
            'quantity' => (int) $method->base_cost + (int) $method->per_unit_cost * max(0, $quantity),
            // Weight-based: per-item weight is not stored yet, so each unit is estimated as 500g.
            'weight' => (int) $method->base_cost + (int) $method->per_unit_cost * (int) ceil(max(0, $quantity) * 0.5),
            default => (int) $method->base_cost,
        };

        return max(0, $cost);
    }

    /**
     * Validate that a shipping method can be used for this order inside the
     * order creation transaction. Never trust the browser supplied method id.
     */
    public function assertEligible(ShippingMethod $method, ?string $province, int $subtotal, int $quantity): void
    {
        if (! $method->exists || ! $method->is_active) {
            throw ValidationException::withMessages(['shipping' => 'روش ارسال انتخاب‌شده در دسترس نیست.']);
        }
        if (! $method->availableForProvince($province)) {
            throw ValidationException::withMessages(['shipping' => 'روش ارسال انتخاب‌شده برای استان مقصد در دسترس نیست.']);
        }
        if ($method->min_order_total && $subtotal < $method->min_order_total) {
            throw ValidationException::withMessages(['shipping' => 'حداقل مبلغ سفارش برای این روش ارسال '.toman($method->min_order_total).' است.']);
        }
        if ($this->cost($method, $subtotal, $quantity) < 0) {
            throw ValidationException::withMessages(['shipping' => 'هزینه روش ارسال نامعتبر است.']);
        }
    }

    public function cheapestEstimate(int $subtotal, int $quantity): int
    {
        $options = $this->options(null, $subtotal, $quantity);
        if ($options->isEmpty()) {
            return 0;
        }

        return (int) $options->min('computed_cost');
    }
}
