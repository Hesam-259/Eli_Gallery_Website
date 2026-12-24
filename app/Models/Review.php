<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    protected $fillable = ['product_id', 'user_id', 'rating', 'title', 'body', 'status', 'is_verified_purchase', 'is_reported', 'report_reason'];

    protected function casts(): array
    {
        return ['is_verified_purchase' => 'boolean', 'is_reported' => 'boolean'];
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
