<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ModerationBlocklistItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'pattern',
        'match_type',
        'action',
        'is_active',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
