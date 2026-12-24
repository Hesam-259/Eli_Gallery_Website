<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltyLot extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'loyalty_account_id', 'source_transaction_id', 'is_test', 'points_original',
        'points_remaining', 'points_expired', 'expires_at', 'reversed_at', 'expired_at', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'is_test' => 'boolean',
            'expires_at' => 'datetime',
            'reversed_at' => 'datetime',
            'expired_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function transaction()
    {
        return $this->belongsTo(LoyaltyTransaction::class, 'source_transaction_id');
    }

    public function allocations()
    {
        return $this->hasMany(LoyaltyAllocation::class);
    }
}
