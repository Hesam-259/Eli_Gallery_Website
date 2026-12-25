<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NewsletterSubscriber extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_UNSUBSCRIBED = 'unsubscribed';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'email', 'is_active', 'token', 'token_hash', 'subscribed_at',
        'status', 'confirmation_token_hash', 'confirmation_expires_at',
        'confirmed_at', 'unsubscribed_at',
    ];

    protected $hidden = ['token', 'token_hash', 'confirmation_token_hash'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'subscribed_at' => 'datetime',
            'confirmation_expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    public function isConfirmed(): bool
    {
        return $this->is_active && ($this->status === null || $this->status === self::STATUS_ACTIVE);
    }
}
