<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltyAccount extends Model
{
    protected $fillable = ['user_id', 'points_balance', 'lifetime_points', 'tier_slug'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function transactions()
    {
        return $this->hasMany(LoyaltyTransaction::class)->latest('id');
    }

    public function tier()
    {
        return LoyaltyTier::where('slug', $this->tier_slug)->first();
    }
}
