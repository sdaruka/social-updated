<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentGateway extends Model
{
    use HasFactory;

    protected $fillable = [
        'provider',
        'key',
        'secret',
        'mode',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'metadata' => 'array',
    ];

    // Helper to mask secret for UI
    public function getMaskedSecretAttribute()
    {
        if (!$this->secret) return null;
        return '********';
    }
}
