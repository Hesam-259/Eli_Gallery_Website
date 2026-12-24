<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['order_id', 'from_status', 'to_status', 'note', 'actor_type', 'actor_id', 'is_customer_visible', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'is_customer_visible' => 'boolean'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
