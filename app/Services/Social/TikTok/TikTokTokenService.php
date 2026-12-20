<?php

namespace App\Services\Social\TikTok;

use App\Models\SocialAccount;
use App\Models\SocialApp;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TikTokTokenService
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
            Log::warning("TikTok: No refresh token available for account {$account->id}");
            throw new Exception("Session expired. Please Reconnect.");
        }

        try {
            $response = null;

            foreach ($this->resolveCredentialCandidates($account) as $credentials) {
                $response = Http::timeout(60)->asForm()->post('https://open.tiktokapis.com/v2/oauth/token/', [
                    'client_key' => $credentials['client_id'],
                    'client_secret' => $credentials['client_secret'],
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $account->refresh_token,
                ]);

                if ($response->successful()) {
                    break;
                }
            }

            if ($response === null) {
                throw new Exception('TikTok credentials are not configured.');
            }

            if (!$response->successful()) {
                Log::error("TikTok: Token refresh failed for account {$account->id}", [
                    'error' => $response->json(),
                    'status' => $response->status(),
                ]);

                $account->update(['is_active' => false]);
                throw new Exception("TikTok Re-authentication failed. Please Reconnect.");
            }

            $data = $response->json();

            if (!isset($data['access_token'])) {
                Log::error("TikTok: Token refresh response missing access_token for account {$account->id}", [
                    'response' => $data,
                    'status' => $response->status(),
                ]);

                $account->update(['is_active' => false]);
                throw new Exception("TikTok token refresh failed: Invalid response format. Please reconnect.");
            }

            if (!isset($data['expires_in'])) {
                Log::warning("TikTok: Token refresh response missing expires_in for account {$account->id}, using default");
                $data['expires_in'] = 86400;
            }

            $account->update([
                'token' => $data['access_token'],
                'token_expires_at' => now()->addSeconds($data['expires_in']),
                'refresh_token' => $data['refresh_token'] ?? $account->refresh_token,
            ]);

            Log::info("TikTok: Successfully refreshed token for account {$account->id}");
        } catch (Exception $e) {
            Log::error("TikTok: Token refresh exception for account {$account->id}: " . $e->getMessage());
            $account->update(['is_active' => false]);
            throw new Exception("TikTok Re-authentication failed. Please Reconnect.");
        }
    }

    /**
     * @return array<int, array{client_id: string, client_secret: string}>
     */
    private function resolveCredentialCandidates(SocialAccount $account): array
    {
        $socialApp = null;

        if ($account->social_app_id) {
            $socialApp = SocialApp::query()
                ->where('id', $account->social_app_id)
                ->where('is_active', true)
                ->where('provider', 'tiktok')
                ->first();
        }

        if (!$socialApp) {
            $socialApp = SocialApp::query()
                ->where('is_active', true)
                ->where('provider', 'tiktok')
                ->orderByDesc('id')
                ->first();
        }

        $clientId = (string) ($socialApp->client_id ?? config('services.tiktok.client_id', ''));
        $clientSecret = (string) ($socialApp->client_secret ?? config('services.tiktok.client_secret', ''));
        $previousSecret = (string) ($socialApp->previous_client_secret ?? '');

        $candidates = [];

        if ($clientId !== '' && $clientSecret !== '') {
            $candidates[] = ['client_id' => $clientId, 'client_secret' => $clientSecret];
        }

        if ($clientId !== '' && $previousSecret !== '' && $previousSecret !== $clientSecret) {
            $candidates[] = ['client_id' => $clientId, 'client_secret' => $previousSecret];
        }

        return $candidates;
    }
}

