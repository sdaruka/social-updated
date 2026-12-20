<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantFeatureFlag extends Model
{
    protected $fillable = [
        'tenant_id',
        'feature_key',
        'is_enabled',
        'rollout_percentage',
        'config',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'rollout_percentage' => 'integer',
            'config' => 'array',
        ];
    }
}
