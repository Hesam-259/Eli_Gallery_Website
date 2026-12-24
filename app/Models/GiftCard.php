<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GiftCard extends Model
{
    protected $fillable = ['code', 'initial_balance', 'balance', 'issued_to_user_id', 'recipient_note', 'is_active', 'is_test', 'expires_at'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_test' => 'boolean', 'expires_at' => 'datetime', 'initial_balance' => 'integer', 'balance' => 'integer'];
    }

    public function transactions()
    {
        return $this->hasMany(GiftCardTransaction::class);
    }

    public function isValid(): bool
    {
        return $this->is_active && $this->balance > 0 && (! $this->expires_at || $this->expires_at->isFuture());
    }
}
