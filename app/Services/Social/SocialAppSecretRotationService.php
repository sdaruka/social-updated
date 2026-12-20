<?php

namespace App\Services\Social;

use App\Models\SocialApp;

class SocialAppSecretRotationService
{
    public function rotateIfNeeded(SocialApp $socialApp, array $attributes): SocialApp
    {
        $incomingSecret = array_key_exists('client_secret', $attributes)
            ? $this->normalizeSecret($attributes['client_secret'])
            : null;

        unset($attributes['client_secret']);

        if ($incomingSecret !== null && $incomingSecret !== $socialApp->client_secret) {
            $attributes['previous_client_secret'] = $socialApp->client_secret;
            $attributes['client_secret'] = $incomingSecret;
            $attributes['secret_rotated_at'] = now();
        }

        $socialApp->update($attributes);

        return $socialApp->fresh();
    }

    private function normalizeSecret(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        return $value === '' ? null : $value;
    }
}

