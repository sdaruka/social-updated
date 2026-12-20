<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Engagement;

class Comment extends Model
{
    use HasFactory;

    protected $fillable = [
        'social_account_id',
        'external_id',
        'external_post_id',
        'post_id',
        'parent_id',
        'author_name',
        'author_avatar',
        'content',
        'platform',
        'is_reply_by_me',
        'is_spam',
        'is_read',
        'external_url',
        'published_at',
        'external_post_title',
        'external_post_content',
        'external_post_thumbnail',
        'external_post_url',
        'attachment_url',
        'attachment_type',
        'is_auto_response',
        'ai_confidence',
        'ai_model',
    ];

    protected $casts = [
        'is_reply_by_me' => 'boolean',
        'is_spam' => 'boolean',
        'published_at' => 'datetime',
        'is_auto_response' => 'boolean',
    ];

    protected $appends = [
        'computed_external_post_url',
        'computed_thumbnail_url',
        'proxied_author_avatar',
        'computed_external_post_title',
    ];

    /**
     * Set the published_at attribute, ensuring it's always stored in UTC.
     */
    public function setPublishedAtAttribute($value)
    {
        if ($value instanceof \Carbon\Carbon) {
            // Convert to UTC and format as datetime string for database
            $this->attributes['published_at'] = $value->setTimezone('UTC')->format('Y-m-d H:i:s');
        } elseif (is_string($value)) {
            // Parse string and convert to UTC
            $this->attributes['published_at'] = \Carbon\Carbon::parse($value)->setTimezone('UTC')->format('Y-m-d H:i:s');
        } else {
            $this->attributes['published_at'] = $value;
        }
    }

    /**
     * Get the social account that owns the comment.
     */
    public function socialAccount()
    {
        return $this->belongsTo(SocialAccount::class);
    }

    /**
     * Get the parent comment (if this is a reply).
     */
    public function parent()
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    /**
     * Get the replies to this comment.
     */
    public function replies()
    {
        return $this->hasMany(Comment::class, 'parent_id');
    }

    /**
     * Get the recursive replies to this comment.
     */
    public function allReplies()
    {
        return $this->replies()->with('allReplies');
    }

    /**
     * Get the post that this comment belongs to (if matched).
     */
    public function post()
    {
        return $this->belongsTo(Post::class);
    }

    public function engagement()
    {
        return $this->morphOne(Engagement::class, 'source');
    }

    /**
     * Recursive accessor to find the top-level parent comment.
     */
    public function getRootParentAttribute()
    {
        $parent = $this->parent;

        if (!$parent) {
            return $this;
        }

        return $parent->root_parent;
    }

    /**
     * Get a robust fallback title for the post this comment belongs to.
     */
    public function getComputedExternalPostTitleAttribute()
    {
        // 1. Try matched post's computed title
        if ($this->post) {
            return $this->post->computed_title;
        }

        // 2. Try synced external title
        if ($this->external_post_title) {
            return $this->external_post_title;
        }

        // 3. Last resort fallbacks based on platform/ID
        if ($this->platform === 'youtube' && $this->external_post_id) {
            return "YouTube Video (" . $this->external_post_id . ")";
        }

        if ($this->platform === 'instagram') {
            return "Instagram Post";
        }

        return 'Source Post';
    }

    /**
     * Get the external post URL, applying legacy construction logic if missing.
     */
    public function getComputedExternalPostUrlAttribute()
    {
        if ($this->external_post_url) {
            return $this->external_post_url;
        }

        if ($this->platform === 'facebook' && $this->external_post_id) {
            if (str_contains($this->external_post_id, '_')) {
                [$pid, $fbid] = explode('_', $this->external_post_id);
                return "https://www.facebook.com/{$pid}/posts/{$fbid}";
            }
            return "https://www.facebook.com/{$this->external_post_id}";
        }

        if ($this->platform === 'youtube' && $this->external_post_id) {
            return "https://www.youtube.com/watch?v={$this->external_post_id}";
        }

        if ($this->platform === 'tiktok' && $this->external_post_id) {
            return "https://www.tiktok.com/video/{$this->external_post_id}";
        }

        return $this->external_url;
    }

    /**
     * Get the external post thumbnail, applying proxying if needed.
     */
    public function getComputedThumbnailUrlAttribute()
    {
        // 1. Try post's dynamic thumbnail (from media)
        $url = $this->post ? $this->post->thumbnail_url : null;

        // 2. Fallback to synced external thumbnail
        if (!$url) {
            $url = $this->external_post_thumbnail;
        }

        if (!$url) {
            return null;
        }

        return \App\Http\Controllers\Api\AttachmentProxyController::proxify($url);
    }

    /**
     * Get the author avatar, proxied.
     */
    public function getProxiedAuthorAvatarAttribute()
    {
        $avatar = $this->author_avatar;
        if (!$avatar && $this->platform === 'facebook' && $this->socialAccount) {
            // Fallback for missing avatar if we have ID but no URL saved yet
            // Though we now save it in the webhook
        }

        if (!$avatar)
            return null;

        return \App\Http\Controllers\Api\AttachmentProxyController::proxify($avatar);
    }

    /**
     * Synchronize this comment to the Engagements table for the unified Inbox.
     */
    public function syncEngagement(): void
    {
        app(\App\Services\Engagements\EngagementSyncService::class)->syncFromComment($this);
    }
}
