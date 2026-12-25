<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NewsletterSubscriber extends Model
{
    protected $fillable = ['email', 'is_active', 'token', 'token_hash', 'subscribed_at'];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'subscribed_at' => 'datetime'];
    }
}
