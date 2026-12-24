<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ShippingMethod;
use Illuminate\Support\Collection;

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

        return match ($method->type) {
            'quantity' => (int) ($method->base_cost + $method->per_unit_cost * $quantity),
            // Weight-based: we do not store per-item weight yet, so each unit is estimated as 500g.
            'weight' => (int) ($method->base_cost + $method->per_unit_cost * (int) ceil($quantity * 0.5)),
            default => (int) $method->base_cost,
        };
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
