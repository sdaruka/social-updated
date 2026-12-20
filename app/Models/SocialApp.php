<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class SocialApp extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'provider',
        'client_id',
        'client_secret',
        'previous_client_secret',
        'secret_rotated_at',
        'is_active',
        'settings',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'settings' => 'array',
        'secret_rotated_at' => 'datetime',
    ];

    public function setClientSecretAttribute(?string $value): void
    {
        $this->attributes['client_secret'] = $this->encryptNullable($value);
    }

    public function getClientSecretAttribute($value): ?string
    {
        return $this->decryptNullable($value);
    }

    public function setPreviousClientSecretAttribute(?string $value): void
    {
        $this->attributes['previous_client_secret'] = $this->encryptNullable($value);
    }

    public function getPreviousClientSecretAttribute($value): ?string
    {
        return $this->decryptNullable($value);
    }

    public function socialAccounts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    private function encryptNullable(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($this->isEncrypted($value)) {
            return $value;
        }

        return Crypt::encryptString($value);
    }

    private function decryptNullable($value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return $value;
        }
    }

    private function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
