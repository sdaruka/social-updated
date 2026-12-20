<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'name',
        'sku',
        'status',
        'external_id',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function gstProfile()
    {
        return $this->hasOne(ProductGstProfile::class);
    }
}
