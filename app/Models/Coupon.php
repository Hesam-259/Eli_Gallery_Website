<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = ['code', 'description', 'type', 'value', 'min_order_total', 'max_discount', 'usage_limit', 'per_user_limit', 'used_count', 'category_id', 'product_id', 'is_automatic', 'is_active', 'is_test', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_automatic' => 'boolean', 'is_test' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'value' => 'integer', 'min_order_total' => 'integer', 'max_discount' => 'integer', 'usage_limit' => 'integer', 'per_user_limit' => 'integer', 'used_count' => 'integer'];
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function usages()
    {
        return $this->hasMany(CouponUsage::class);
    }
}
