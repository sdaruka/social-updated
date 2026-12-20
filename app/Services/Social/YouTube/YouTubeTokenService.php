<?php

namespace App\Services\Social\YouTube;

use App\Models\SocialAccount;
use App\Models\SocialApp;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class YouTubeTokenService
{
    public function ensureValidToken(SocialAccount $account, bool $force = false): void
    {
        $shouldRefresh = $force
            || (
                !is_null($account->token_expires_at)
                && (
                    $account->token_expires_at->isPast()
                    || $account->token_expires_at->copy()->subMinutes(30)->isPast()
                )
            );

        if (!$shouldRefresh) {
            return;
        }

        if (!$account->refresh_token || $account->refresh_token === 'INVALID_RECONNECT_REQUIRED') {
            Log::warning("YouTube: No valid refresh token available for account {$account->id}. Reconnect required.");
            $account->update(['is_active' => false]);
            throw new Exception("YouTube account needs reconnection. Please reconnect.");
        }

        try {
            $response = null;

            foreach ($this->resolveCredentialCandidates($account) as $credentials) {
                $response = Http::timeout(15)->post('https://oauth2.googleapis.com/token', [
                    'client_id' => $credentials['client_id'],
                    'client_secret' => $credentials['client_secret'],
                    'refresh_token' => $account->refresh_token,
                    'grant_type' => 'refresh_token',
                ]);

                if ($response->successful()) {
                    break;
                }
            }

            if ($response === null) {
                throw new Exception('Google OAuth credentials are not configured.');
            }

            if (!$response->successful()) {
                Log::error("YouTube: Token refresh failed for account {$account->id}", [
                    'error' => $response->json(),
                    'status' => $response->status(),
                ]);

                $account->update(['is_active' => false]);
                throw new Exception("YouTube Token Refresh Failed. Please Reconnect.");
            }

            $data = $response->json();

            $account->update([
                'token' => $data['access_token'],
                'token_expires_at' => now()->addSeconds($data['expires_in']),
            ]);

            if (isset($data['refresh_token'])) {
                $account->update(['refresh_token' => $data['refresh_token']]);
            }

            // Log::info("YouTube: Successfully refreshed token for account {$account->id}");
        } catch (Exception $e) {
            Log::error("YouTube: Token refresh exception for account {$account->id}: " . $e->getMessage());
            $account->update(['is_active' => false]);
            throw new Exception("YouTube Token Refresh Failed. Please Reconnect.");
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
                ->whereIn('provider', ['google', 'youtube'])
                ->first();
        }

        if (!$socialApp) {
            $socialApp = SocialApp::query()
                ->where('is_active', true)
                ->whereIn('provider', ['google', 'youtube'])
                ->orderByDesc('id')
                ->first();
        }

        $clientId = (string) ($socialApp->client_id ?? config('services.google.client_id', ''));
        $clientSecret = (string) ($socialApp->client_secret ?? config('services.google.client_secret', ''));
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

