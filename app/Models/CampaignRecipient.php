<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CampaignRecipient extends Model
{
    protected $fillable = [
        'campaign_id', 'user_id', 'recipient_key', 'name', 'mobile', 'email',
        'unsubscribe_token', 'channel', 'status', 'error', 'sent_at',
        'attempts', 'claimed_at', 'claimed_by',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'claimed_at' => 'datetime'];
    }

    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }
}
