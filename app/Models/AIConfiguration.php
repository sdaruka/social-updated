<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AIConfiguration extends Model
{
    use HasFactory;

    protected $table = 'ai_configurations';

    protected $fillable = [
        'provider',
        'display_name',
        'api_key',
        'base_url',
        'selected_model',
        'is_active',
        'is_custom',
        'settings',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'settings' => 'array',
        'api_key' => 'encrypted', // Laravel's built-in encryption casting
    ];

    protected $hidden = [
        'api_key',
    ];

    protected $appends = [
        'has_api_key',
        'masked_api_key',
    ];

    public function getHasApiKeyAttribute(): bool
    {
        return !empty($this->api_key);
    }

    public function getMaskedApiKeyAttribute(): ?string
    {
        $key = $this->api_key;
        if (!is_string($key) || $key === '') {
            return null;
        }
        $len = strlen($key);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }
        return substr($key, 0, 4) . str_repeat('*', max(4, $len - 8)) . substr($key, -4);
    }
}
