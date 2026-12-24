<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltyTier extends Model
{
    protected $fillable = ['name', 'slug', 'min_points', 'earning_multiplier', 'discount_percent', 'perks', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'earning_multiplier' => 'float'];
    }
}
