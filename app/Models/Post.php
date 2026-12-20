<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    use HasFactory;
    protected $fillable = [
        'user_id',
        'status',
        'scheduled_at',
        'platforms',
        'platform_accounts',
        'content',
        'versions',
        'title',
        'hashtags',
        'results',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'platforms' => 'array',
        'platform_accounts' => 'array',
        'versions' => 'array',
        'results' => 'array',
        'content' => 'array',
    ];

    protected $appends = [
        'thumbnail_url',
        'computed_title'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function media()
    {
        return $this->belongsToMany(Media::class, 'post_media')->withPivot('order')->orderBy('post_media.order');
    }

    /**
     * Get a thumbnail URL for the post from its media.
     */
    public function getThumbnailUrlAttribute(): ?string
    {
        $firstMedia = $this->media->first();
        if (!$firstMedia) {
            return null;
        }

        // Use thumbnail_path if available (for images), else path/url
        return $firstMedia->url ?: $firstMedia->path;
    }

    /**
     * Get a fallback title if one is missing.
     */
    public function getComputedTitleAttribute(): string
    {
        if ($this->title) {
            return $this->title;
        }

        // Fallback to truncated content if title is missing
        $content = $this->content[0]['text'] ?? $this->content ?? '';
        if (is_array($content)) {
            $content = json_encode($content);
        }

        return \Illuminate\Support\Str::limit(strip_tags((string) $content), 50) ?: 'Untitled Post';
    }
}
