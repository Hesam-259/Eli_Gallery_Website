<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltyAllocation extends Model
{
    public $timestamps = false;

    protected $fillable = ['loyalty_transaction_id', 'loyalty_lot_id', 'points', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function transaction()
    {
        return $this->belongsTo(LoyaltyTransaction::class, 'loyalty_transaction_id');
    }

    public function lot()
    {
        return $this->belongsTo(LoyaltyLot::class, 'loyalty_lot_id');
    }
}
