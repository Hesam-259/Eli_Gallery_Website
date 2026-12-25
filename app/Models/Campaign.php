<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    protected $fillable = ['name', 'channel', 'segment', 'subject', 'body', 'status', 'recipients_count', 'sent_count', 'failed_count', 'logged_count', 'uncertain_count', 'suppressed_count', 'scheduled_at', 'sent_at'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'sent_at' => 'datetime'];
    }
}
