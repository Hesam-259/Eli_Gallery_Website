<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoginEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'identifier', 'ip', 'user_agent', 'success', 'event', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'success' => 'boolean'];
    }
}
