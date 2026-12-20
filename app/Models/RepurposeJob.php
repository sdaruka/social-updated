<?php

namespace App\Models;

use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RepurposeJob extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'media_id',
        'status',
        'platforms',
        'metadata',
        'progress_percentage',
        'total_cost',
        'started_at',
        'finished_at',
        'error',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    protected $casts = [
        'platforms' => 'array',
        'metadata' => 'array',
        'progress_percentage' => 'integer',
        'total_cost' => 'decimal:4',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(RepurposeAsset::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(RepurposeJobProgress::class);
    }

    public function setMeta(string $key, mixed $value): void
    {
        $meta = $this->metadata ?? [];
        $meta[$key] = $value;
        $this->metadata = $meta;
    }
}
