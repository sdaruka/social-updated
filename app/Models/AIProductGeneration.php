<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AIProductGeneration extends Model
{
    protected $table = 'ai_product_generations';

    protected $fillable = [
        'user_id',
        'store_id',
        'product_id',
        'status',
        'confidence',
        'source_meta',
        'ai_payload',
        'normalized_payload',
        'warnings',
    ];

    protected $casts = [
        'source_meta' => 'array',
        'ai_payload' => 'array',
        'normalized_payload' => 'array',
        'warnings' => 'array',
        'confidence' => 'float',
    ];

    protected $appends = [
        'product_url',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getProductUrlAttribute()
    {
        return $this->source_meta['product_url'] ?? null;
    }
}
