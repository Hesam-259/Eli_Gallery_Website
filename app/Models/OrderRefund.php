<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderRefund extends Model
{
    public const TYPES = ['test', 'real_payment', 'gift_card', 'store_credit', 'loyalty'];

    protected $fillable = ['order_id', 'type', 'amount', 'status', 'reason', 'actor_id'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
