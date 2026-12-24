<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentAttempt extends Model
{
    protected $fillable = ['order_id', 'gateway', 'amount', 'status', 'reference', 'idempotency_key', 'is_test', 'failure_reason', 'payload', 'paid_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'is_test' => 'boolean', 'paid_at' => 'datetime', 'amount' => 'integer'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
