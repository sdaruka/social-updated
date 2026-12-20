<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    use HasFactory;

    protected $fillable = [
        'conversation_id',
        'external_id',
        'content',
        'attachment_url',
        'attachment_type',
        'type',
        'is_from_me',
        'sent_at',
        'read_at',
        'delivered_at',
        'is_deleted',
        'reply_to_id',
        'is_auto_response',
        'ai_confidence',
        'ai_model',
    ];

    protected $casts = [
        'is_from_me' => 'boolean',
        'sent_at' => 'datetime',
        'read_at' => 'datetime',
        'delivered_at' => 'datetime',
        'is_deleted' => 'boolean',
        'is_auto_response' => 'boolean',
    ];

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function parentMessage()
    {
        return $this->belongsTo(Message::class, 'reply_to_id');
    }

    public function replies()
    {
        return $this->hasMany(Message::class, 'reply_to_id');
    }

    public function reactions()
    {
        return $this->hasMany(MessageReaction::class);
    }

    public function engagement()
    {
        return $this->morphOne(Engagement::class, 'source');
    }
}
