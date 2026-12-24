<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportMessage extends Model
{
    public $timestamps = false;

    protected $fillable = ['conversation_id', 'sender_type', 'sender_id', 'body', 'attachment_path', 'attachment_name', 'attachment_mime', 'is_read', 'is_internal_note', 'created_at'];

    protected function casts(): array
    {
        return ['is_read' => 'boolean', 'is_internal_note' => 'boolean', 'created_at' => 'datetime'];
    }

    public function conversation()
    {
        return $this->belongsTo(SupportConversation::class, 'conversation_id');
    }
}
