<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GstSlabDefinition extends Model
{
    protected $fillable = [
        'name',
        'rate',
        'description',
    ];

    protected $casts = [
        'rate' => 'float',
    ];

    public function profiles()
    {
        return $this->hasMany(ProductGstProfile::class);
    }
}
