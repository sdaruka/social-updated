<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialAccount extends Model
{
    use HasFactory, SoftDeletes;

    protected static function booted()
    {
        static::saved(function ($socialAccount) {
            \Illuminate\Support\Facades\Cache::tags(["user_{$socialAccount->user_id}_accounts"])->flush();
        });

        static::deleted(function ($socialAccount) {
            \Illuminate\Support\Facades\Cache::tags(["user_{$socialAccount->user_id}_accounts"])->flush();
        });
    }

    protected $fillable = [
        'user_id',
        'social_app_id',
        'provider',
        'provider_account_id',
        'name',
        'avatar',
        'token',
        'refresh_token',
        'token_expires_at',
        'metadata',
        'is_active',
    ];

    protected $casts = [
        'token_expires_at' => 'datetime',
        'metadata' => 'array',
        'is_active' => 'boolean',
        'token' => 'encrypted',
        'refresh_token' => 'encrypted',
    ];

    protected $hidden = [
        'token',
        'refresh_token',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function socialApp(): BelongsTo
    {
        return $this->belongsTo(SocialApp::class);
    }

    public function comments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function conversations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function engagements(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Engagement::class);
    }

    public function sharedWithUsers(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'shared_assets', 'social_account_id', 'user_id');
    }
}
