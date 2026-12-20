<?php

namespace App\Models;

use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RepurposeAsset extends Model
{
    use HasFactory;

    protected $fillable = [
        'repurpose_job_id',
        'platform',
        'type',
        'path',
        'mime_type',
        'size_bytes',
        'metadata',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    protected $casts = [
        'metadata' => 'array',
        'size_bytes' => 'integer',
    ];

    public function job(): BelongsTo
    {
        return $this->belongsTo(RepurposeJob::class, 'repurpose_job_id');
    }
}
