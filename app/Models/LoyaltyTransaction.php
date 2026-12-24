<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltyTransaction extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'loyalty_account_id', 'points', 'type', 'reason', 'order_id', 'is_test', 'actor_id',
        'expires_at', 'created_at', 'idempotency_key', 'reversal_of_id',
    ];

    protected function casts(): array
    {
        return ['is_test' => 'boolean', 'expires_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
