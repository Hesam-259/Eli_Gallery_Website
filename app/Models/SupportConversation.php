<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportConversation extends Model
{
    protected $fillable = ['user_id', 'subject', 'status', 'assigned_to', 'last_message_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function messages()
    {
        return $this->hasMany(SupportMessage::class, 'conversation_id')->orderBy('created_at')->orderBy('id');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function unreadForCustomer(): int
    {
        return $this->messages()->where('sender_type', 'admin')->where('is_read', false)->count();
    }

    public function unreadForAdmin(): int
    {
        return $this->messages()->where('sender_type', 'customer')->where('is_read', false)->count();
    }
}
