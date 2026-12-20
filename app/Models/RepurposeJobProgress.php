<?php

namespace App\Models;

use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RepurposeJobProgress extends Model
{
    use HasFactory;

    protected $fillable = [
        'repurpose_job_id',
        'step_name',
        'status',
        'message',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(RepurposeJob::class, 'repurpose_job_id');
    }
}
