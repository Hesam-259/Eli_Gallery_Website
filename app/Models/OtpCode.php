<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OtpCode extends Model
{
    public $timestamps = false;

    protected $fillable = ['mobile', 'purpose', 'code_hash', 'attempts', 'ip', 'expires_at', 'used_at', 'created_at', 'send_status', 'dispatched_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'created_at' => 'datetime', 'dispatched_at' => 'datetime'];
    }
}
