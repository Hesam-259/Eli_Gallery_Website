<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CouponUsage extends Model
{
    public $timestamps = false;

    protected $fillable = ['coupon_id', 'user_id', 'order_id', 'amount', 'used_at'];

    protected function casts(): array
    {
        return ['used_at' => 'datetime'];
    }
}
