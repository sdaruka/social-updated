<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiveBroadcast extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'social_account_id',
        'provider',
        'mode',
        'title',
        'description',
        'broadcast_id',
        'live_chat_id',
        'server_url',
        'stream_key',
        'share_url',
        'status',
        'started_at',
        'ended_at',
        'duration_seconds',
        'should_loop',
        'media_ids',
        'meta',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'should_loop' => 'boolean',
        'media_ids' => 'array',
        'meta' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }
}
