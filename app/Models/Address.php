<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Address extends Model
{
    protected $fillable = ['user_id', 'title', 'receiver_name', 'receiver_mobile', 'province', 'city', 'postal_code', 'address', 'plate', 'unit', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function toSnapshot(): array
    {
        return [
            'address_id' => $this->id,
            'receiver_name' => $this->receiver_name,
            'receiver_mobile' => $this->receiver_mobile,
            'province' => $this->province,
            'city' => $this->city,
            'postal_code' => $this->postal_code,
            'address' => $this->address,
            'plate' => $this->plate,
            'unit' => $this->unit,
        ];
    }
}
