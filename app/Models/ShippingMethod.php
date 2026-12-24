<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShippingMethod extends Model
{
    protected $fillable = ['name', 'description', 'type', 'base_cost', 'per_unit_cost', 'free_shipping_threshold', 'min_order_total', 'regions', 'eta_min_days', 'eta_max_days', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['base_cost' => 'integer', 'per_unit_cost' => 'integer', 'free_shipping_threshold' => 'integer', 'min_order_total' => 'integer', 'is_active' => 'boolean'];
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true)->orderBy('sort_order');
    }

    public function availableForProvince(?string $province): bool
    {
        if (! $this->regions) {
            return true;
        }
        $regions = array_filter(array_map('trim', explode(',', $this->regions)));

        return $province !== null && trim($province) !== '' && in_array(trim($province), $regions, true);
    }
}
