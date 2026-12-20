<?php

namespace App\Services\Social\LinkedIn;

use App\Models\SocialAccount;
use App\Models\SocialApp;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LinkedInTokenService
{
    public function ensureValidToken(SocialAccount $account, bool $force = false): void
    {
        // LinkedIn tokens usually last 60 days. 
        // Note: Standard 3-legged tokens might not be refreshable via refresh_token unless specifically requested.
        // However, we implement it for consistency if a refresh_token exists.

        $shouldRefresh = $force
            || is_null($account->token_expires_at)
            || $account->token_expires_at->isPast();

        if (!$shouldRefresh) {
            return;
        }

        if (!$account->refresh_token) {
            // LinkedIn often doesn't give refresh tokens for standard OAuth.
            // If expired and no refresh token, we must reconnect.
            if ($account->token_expires_at && $account->token_expires_at->isPast()) {
                $account->update(['is_active' => false]);
                throw new Exception("LinkedIn session expired. Please Reconnect.");
            }
            return;
        }

        try {
            $credentials = $this->resolveCredentials($account);

            $response = Http::asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', [
                'grant_type' => 'refresh_token',
                'refresh_token' => $account->refresh_token,
                'client_id' => $credentials['client_id'],
                'client_secret' => $credentials['client_secret'],
            ]);

            if (!$response->successful()) {
                Log::error("LinkedIn: Token refresh failed for account {$account->id}", [
                    'error' => $response->json(),
                    'status' => $response->status(),
                ]);
                $account->update(['is_active' => false]);
                throw new Exception("LinkedIn Re-authentication failed. Please Reconnect.");
            }

            $data = $response->json();

            $account->update([
                'token' => $data['access_token'],
                'token_expires_at' => isset($data['expires_in']) ? now()->addSeconds($data['expires_in']) : null,
                'refresh_token' => $data['refresh_token'] ?? $account->refresh_token,
            ]);

            // Log::info("LinkedIn: Successfully refreshed token for account {$account->id}");
        } catch (Exception $e) {
            Log::error("LinkedIn: Token refresh exception for account {$account->id}: " . $e->getMessage());
            $account->update(['is_active' => false]);
            throw new Exception("LinkedIn Re-authentication failed. Please Reconnect.");
        }
    }

    private function resolveCredentials(SocialAccount $account): array
    {
        $socialApp = null;
        if ($account->social_app_id) {
            $socialApp = SocialApp::find($account->social_app_id);
        }

        if (!$socialApp || !$socialApp->is_active) {
            $socialApp = SocialApp::whereIn('provider', ['linkedin', 'linkedin-openid'])
                ->where('is_active', true)
                ->orderByDesc('id')
                ->first();
        }

        return [
            'client_id' => $socialApp->client_id ?? config('services.linkedin.client_id'),
            'client_secret' => $socialApp->client_secret ?? config('services.linkedin.client_secret'),
        ];
    }
}
