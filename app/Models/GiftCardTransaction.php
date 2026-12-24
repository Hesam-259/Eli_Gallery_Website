<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GiftCardTransaction extends Model
{
    public $timestamps = false;

    protected $fillable = ['gift_card_id', 'order_id', 'user_id', 'amount', 'type', 'reason', 'created_at', 'is_test'];

    protected function casts(): array
    {
        return ['is_test' => 'boolean'];
    }
}
