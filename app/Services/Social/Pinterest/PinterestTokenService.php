<?php

namespace App\Services\Social\Pinterest;

use App\Models\SocialAccount;
use App\Models\SocialApp;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PinterestTokenService
{
    public function ensureValidToken(SocialAccount $account, bool $force = false): void
    {
        $shouldRefresh = $force
            || is_null($account->token_expires_at)
            || $account->token_expires_at->isPast()
            || $account->token_expires_at->copy()->subMinutes(30)->isPast();

        if (!$shouldRefresh) {
            return;
        }

        if (!$account->refresh_token) {
            Log::warning("Pinterest: No refresh token available for account {$account->id}");
            throw new Exception("Session expired. Please Reconnect.");
        }

        try {
            $credentials = $this->resolveCredentials($account);

            $response = Http::asForm()->post('https://api.pinterest.com/v5/oauth/token', [
                'grant_type' => 'refresh_token',
                'refresh_token' => $account->refresh_token,
                'client_id' => $credentials['client_id'],
                'client_secret' => $credentials['client_secret'],
            ]);

            if (!$response->successful()) {
                Log::error("Pinterest: Token refresh failed for account {$account->id}", [
                    'error' => $response->json(),
                    'status' => $response->status(),
                ]);
                $account->update(['is_active' => false]);
                throw new Exception("Pinterest Re-authentication failed. Please Reconnect.");
            }

            $data = $response->json();

            $account->update([
                'token' => $data['access_token'],
                'token_expires_at' => now()->addSeconds($data['expires_in']),
                'refresh_token' => $data['refresh_token'] ?? $account->refresh_token,
            ]);

            // Log::info("Pinterest: Successfully refreshed token for account {$account->id}");
        } catch (Exception $e) {
            Log::error("Pinterest: Token refresh exception for account {$account->id}: " . $e->getMessage());
            $account->update(['is_active' => false]);
            throw new Exception("Pinterest Re-authentication failed. Please Reconnect.");
        }
    }

    private function resolveCredentials(SocialAccount $account): array
    {
        $socialApp = null;
        if ($account->social_app_id) {
            $socialApp = SocialApp::find($account->social_app_id);
        }

        if (!$socialApp || !$socialApp->is_active) {
            $socialApp = SocialApp::where('provider', 'pinterest')
                ->where('is_active', true)
                ->orderByDesc('id')
                ->first();
        }

        return [
            'client_id' => $socialApp->client_id ?? config('services.pinterest.client_id'),
            'client_secret' => $socialApp->client_secret ?? config('services.pinterest.client_secret'),
        ];
    }
}
