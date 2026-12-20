<?php

namespace App\Models;

use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Engagement extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'social_account_id',
        'platform',
        'type',
        'direction',
        'external_id',
        'external_post_id',
        'author_id',
        'author_name',
        'author_avatar',
        'content',
        'attachment_url',
        'attachment_type',
        'status',
        'is_read',
        'is_spam',
        'sentiment',
        'metadata',
        'published_at',
        'source_type',
        'source_id',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    protected $casts = [
        'metadata' => 'array',
        'is_read' => 'boolean',
        'is_spam' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function socialAccount()
    {
        return $this->belongsTo(SocialAccount::class);
    }
}
