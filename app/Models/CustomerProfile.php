<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerProfile extends Model
{
    protected $fillable = ['user_id', 'first_name', 'last_name', 'national_code', 'birth_date', 'gender', 'referral_code', 'referred_by', 'preferences', 'marketing_opt_in'];

    protected function casts(): array
    {
        return ['birth_date' => 'date', 'preferences' => 'array', 'marketing_opt_in' => 'boolean'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
