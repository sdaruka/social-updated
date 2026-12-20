<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    use HasFactory;

    protected $fillable = [
        'social_account_id',
        'external_id',
        'participant_id',
        'participant_name',
        'participant_avatar',
        'platform',
        'last_message_at',
        'participant_email',
        'participant_phone',
        'participant_location',
        'notes',
        'tags',
        'is_archived',
        'unread_count'
    ];

    protected $casts = [
        'last_message_at' => 'datetime',
        'tags' => 'array',
        'is_archived' => 'boolean',
        'unread_count' => 'integer'
    ];

    protected $appends = ['profile_url'];

    public function getProfileUrlAttribute()
    {
        if (!$this->participant_id) return '#';
        
        switch ($this->platform) {
            case 'facebook':
                // Facebook PSIDs cannot be linked directly. Search is the best fallback.
                return "https://www.facebook.com/search/people/?q=" . urlencode($this->participant_name);
            case 'instagram':
                // Instagram PSIDs are also private. Search or handle if authentic username is known.
                 return "https://www.instagram.com/web/search/topsearch/?context=blended&query=" . urlencode($this->participant_name);
            case 'tiktok':
                 return "https://tiktok.com/@{$this->participant_name}"; // TikTok uses username
            case 'youtube':
                 return "https://youtube.com/channel/{$this->participant_id}";
            default:
                return '#';
        }
    }

    public function socialAccount()
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    public function lastMessage()
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }
}
