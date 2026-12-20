<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    use HasFactory;

    protected $casts = [
        'user_id' => 'integer',
        'processed_at' => 'datetime',
        'size' => 'integer',
        'metadata' => 'array',
    ];

    protected $fillable = [
        'user_id',
        'filename',
        'path',
        'url',
        'mime_type',
        'type',
        'status',
        'size',
        'thumbnail_path',
        'optimized_path',
        'metadata',
        'error_message',
        'duration',
        'watermark_text',
        'processed_at',
    ];

    protected $visible = [
        'id',
        'filename',
        'path',
        'url',
        'type',
        'status',
        'size',
        'duration', // Make sure duration is visible in JSON responses
        'thumbnail_path',
        'optimized_path',
        'metadata',
        'thumbnail_url',
        'is_processed',
        'error_message',
        'processed_at',
        'created_at',
        'updated_at',
    ];

    protected $appends = [
        'thumbnail_url',
        'is_processed',
    ];

    public function getUrlAttribute($value)
    {
        if ($value)
            return $value;
        return $this->path ? Storage::url($this->path) : null;
    }

    public function getThumbnailUrlAttribute()
    {
        if ($this->thumbnail_path) {
            return Storage::url($this->thumbnail_path);
        }
        return null;
    }

    public function getIsProcessedAttribute()
    {
        return !is_null($this->processed_at);
    }

    /**
     * Relationship: belongs to user
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function posts()
    {
        return $this->belongsToMany(Post::class, 'post_media');
    }
}
