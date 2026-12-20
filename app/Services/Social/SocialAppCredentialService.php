<?php

namespace App\Services\Social;

use App\Models\SocialApp;
use Illuminate\Support\Facades\Config;

class SocialAppCredentialService
{
    public function resolve(string $provider, ?int $preferredId = null): ?SocialApp
    {
        $candidates = $this->candidateProviders($provider);

        if ($preferredId !== null) {
            return SocialApp::query()
                ->where('id', $preferredId)
                ->where('is_active', true)
                ->whereIn('provider', $candidates)
                ->first();
        }

        return SocialApp::query()
            ->where('is_active', true)
            ->whereIn('provider', $candidates)
            ->orderByDesc('id')
            ->first();
    }

    public function applyToConfig(string $provider, SocialApp $socialApp): void
    {
        $serviceKey = $this->serviceConfigKey($provider);
        $existing = (array) config("services.{$serviceKey}", []);

        Config::set("services.{$serviceKey}", array_merge($existing, [
            'client_id' => $socialApp->client_id,
            'client_secret' => $socialApp->client_secret,
        ]));
    }

    /**
     * @return array<int, string>
     */
    private function candidateProviders(string $provider): array
    {
        return match ($provider) {
            'youtube' => ['google', 'youtube'],
            'instagram' => ['instagram', 'facebook'],
            default => [$provider],
        };
    }

    private function serviceConfigKey(string $provider): string
    {
        return $provider === 'youtube' ? 'google' : $provider;
    }
}

