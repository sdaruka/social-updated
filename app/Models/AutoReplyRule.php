<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AutoReplyRule extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'name',
        'platform',
        'match_type',
        'pattern',
        'template_id',
        'confidence_min',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'confidence_min' => 'decimal:2',
    ];

    public function template()
    {
        return $this->belongsTo(ReplyTemplate::class, 'template_id');
    }
}
