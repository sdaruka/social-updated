<?php

namespace App\Services\Social\X;

use App\Models\SocialAccount;
use App\Models\SocialApp;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class XTokenService
{
    public function ensureValidToken(SocialAccount $account, bool $force = false): void
    {
        $shouldRefresh = $force
            || is_null($account->token_expires_at)
            || $account->token_expires_at->isPast()
            || $account->token_expires_at->copy()->subMinutes(10)->isPast();

        if (!$shouldRefresh) {
            return;
        }

        if (!$account->refresh_token) {
            if ($account->token_expires_at && $account->token_expires_at->isPast()) {
                $account->update(['is_active' => false]);
                throw new Exception("X (Twitter) session expired. Please Reconnect.");
            }
            return;
        }

        try {
            $credentials = $this->resolveCredentials($account);

            // X uses Basic Auth for token refresh (v2 OAuth)
            $response = Http::asForm()
                ->withBasicAuth($credentials['client_id'], $credentials['client_secret'])
                ->post('https://api.twitter.com/2/oauth2/token', [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $account->refresh_token,
                ]);

            if (!$response->successful()) {
                Log::error("X: Token refresh failed for account {$account->id}", [
                    'error' => $response->json(),
                    'status' => $response->status(),
                ]);
                $account->update(['is_active' => false]);
                throw new Exception("X Re-authentication failed. Please Reconnect.");
            }

            $data = $response->json();

            $account->update([
                'token' => $data['access_token'],
                'token_expires_at' => now()->addSeconds($data['expires_in']),
                'refresh_token' => $data['refresh_token'] ?? $account->refresh_token,
            ]);

            // Log::info("X: Successfully refreshed token for account {$account->id}");
        } catch (Exception $e) {
            Log::error("X: Token refresh exception for account {$account->id}: " . $e->getMessage());
            $account->update(['is_active' => false]);
            throw new Exception("X Re-authentication failed. Please Reconnect.");
        }
    }

    private function resolveCredentials(SocialAccount $account): array
    {
        $socialApp = null;
        if ($account->social_app_id) {
            $socialApp = SocialApp::find($account->social_app_id);
        }

        if (!$socialApp || !$socialApp->is_active) {
            $socialApp = SocialApp::where('provider', 'twitter')
                ->where('is_active', true)
                ->orderByDesc('id')
                ->first();
        }

        return [
            'client_id' => $socialApp->client_id ?? config('services.twitter.client_id'),
            'client_secret' => $socialApp->client_secret ?? config('services.twitter.client_secret'),
        ];
    }
}
