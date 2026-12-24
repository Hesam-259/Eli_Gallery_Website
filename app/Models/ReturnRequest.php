<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReturnRequest extends Model
{
    public const STATUSES = [
        'pending' => 'در انتظار بررسی',
        'approved' => 'تایید شده',
        'rejected' => 'رد شده',
        'completed' => 'تکمیل شده',
    ];

    protected $fillable = ['order_id', 'user_id', 'reason', 'status', 'admin_note', 'order_status_before', 'active_lock'];

    protected function casts(): array
    {
        return ['active_lock' => 'boolean'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
