<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoginEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'identifier', 'ip', 'user_agent', 'success', 'event', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'success' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
