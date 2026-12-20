<?php

namespace App\Services\Facebook;

use App\Models\SocialApp;
use App\Models\SocialAccount;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AccountClient extends BaseFacebookClient
{
    public function exchangeForLongLivedToken($shortLivedToken): array
    {
        $candidates = $this->resolveCredentialCandidates(null);
        $lastError = null;

        foreach ($candidates as $candidate) {
            try {
                $response = Http::get("{$this->baseUrl}/{$this->apiVersion}/oauth/access_token", [
                    'grant_type' => 'fb_exchange_token',
                    'client_id' => $candidate['client_id'],
                    'client_secret' => $candidate['client_secret'],
                    'fb_exchange_token' => $shortLivedToken,
                ]);

                if ($response->successful()) {
                    return ['success' => true, 'access_token' => $response->json('access_token')];
                }

                $lastError = $response->body();
            } catch (Exception $e) {
                $lastError = $e->getMessage();
            }
        }

        return ['success' => false, 'error' => $lastError ?? 'Unable to exchange long-lived token'];
    }

    public function ensureValidToken(SocialAccount $account, bool $force = false): void
    {
        if (is_null($account->token_expires_at)) {
            return;
        }

        if ($account->token_expires_at->isPast() || $account->token_expires_at->copy()->subHour()->isPast()) {
            Log::warning("Facebook: Token for account {$account->id} has expired or is about to expire.");
            $account->update(['is_active' => false]);
            throw new Exception('Facebook session expired. Please Reconnect.');
        }
    }

    /**
     * Resolve granted scopes for a Meta token using Graph debug_token.
     *
     * @return array<int, string>
     */
    public function getGrantedScopes(SocialAccount $account): array
    {
        if ($account->token === null || $account->token === '') {
            return [];
        }

        $credentials = $this->resolveCredentialCandidates($account);
        foreach ($credentials as $cred) {
            $appAccessToken = $cred['client_id'] . '|' . $cred['client_secret'];
            $response = Http::timeout(30)->get("{$this->baseUrl}/{$this->apiVersion}/debug_token", [
                'input_token' => $account->token,
                'access_token' => $appAccessToken,
            ]);

            if (!$response->successful()) {
                Log::warning('Facebook: debug_token request failed', [
                    'account_id' => $account->id,
                    'provider' => $account->provider,
                    'status' => $response->status(),
                ]);
                continue;
            }

            $data = $response->json('data', []);
            $scopes = array_values(array_filter((array) ($data['scopes'] ?? []), fn ($v) => is_string($v) && $v !== ''));
            $granular = (array) ($data['granular_scopes'] ?? []);
            foreach ($granular as $entry) {
                if (is_array($entry) && isset($entry['scope']) && is_string($entry['scope']) && $entry['scope'] !== '') {
                    $scopes[] = $entry['scope'];
                }
            }

            $scopes = array_values(array_unique($scopes));
            sort($scopes);

            return $scopes;
        }

        return [];
    }

    /**
     * @return array<int, array{client_id: string, client_secret: string}>
     */
    private function resolveCredentialCandidates(?SocialAccount $account): array
    {
        $socialApp = null;

        if ($account?->social_app_id) {
            $socialApp = SocialApp::query()
                ->where('id', $account->social_app_id)
                ->where('is_active', true)
                ->whereIn('provider', ['facebook', 'instagram'])
                ->first();
        }

        if (!$socialApp) {
            $socialApp = SocialApp::query()
                ->where('is_active', true)
                ->whereIn('provider', ['facebook', 'instagram'])
                ->orderByDesc('id')
                ->first();
        }

        $candidates = [];
        $currentId = (string) ($socialApp->client_id ?? config('services.facebook.client_id', ''));
        $currentSecret = (string) ($socialApp->client_secret ?? config('services.facebook.client_secret', ''));
        if ($currentId !== '' && $currentSecret !== '') {
            $candidates[] = ['client_id' => $currentId, 'client_secret' => $currentSecret];
        }

        $previousSecret = (string) ($socialApp->previous_client_secret ?? '');
        if ($currentId !== '' && $previousSecret !== '' && $previousSecret !== $currentSecret) {
            $candidates[] = ['client_id' => $currentId, 'client_secret' => $previousSecret];
        }

        return $candidates;
    }

    /**
     * Ensure token contains required scopes for a specific operation.
     *
     * @param array<int, string> $requiredScopes
     */
    public function ensureScopes(SocialAccount $account, array $requiredScopes, string $context = 'operation'): void
    {
        if ($requiredScopes === []) {
            return;
        }

        $grantedScopes = $this->getGrantedScopes($account);
        if ($grantedScopes === []) {
            throw new \RuntimeException(
                'Unable to verify Meta token scopes for ' . $context . '. Reconnect this account and grant required permissions: ' . implode(', ', $requiredScopes),
                403
            );
        }

        $missing = array_values(array_filter($requiredScopes, fn ($scope) => !in_array($scope, $grantedScopes, true)));
        if ($missing !== []) {
            throw new \RuntimeException(
                'Missing Meta permissions for ' . $context . ': ' . implode(', ', $missing) . '. Please reconnect this account with these permissions.',
                403
            );
        }

        Log::info('Facebook: scope preflight passed', [
            'account_id' => $account->id,
            'provider' => $account->provider,
            'context' => $context,
            'granted_scopes_count' => count($grantedScopes),
            'required_scopes' => implode(',', $requiredScopes),
        ]);
    }

    public function refreshProfileData(SocialAccount $account): bool
    {
        try {
            $fields = 'name,picture.type(large)';
            if ($account->provider === 'instagram') {
                $fields = 'username,profile_picture_url';
            }

            $response = Http::timeout(30)->get("{$this->baseUrl}/{$this->apiVersion}/{$account->provider_account_id}", [
                'access_token' => $account->token,
                'fields' => $fields,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $updates = [];

                if ($account->provider === 'facebook') {
                    if (isset($data['name'])) {
                        $updates['name'] = $data['name'];
                    }
                    if (isset($data['picture']['data']['url'])) {
                        $updates['avatar'] = $data['picture']['data']['url'];
                    }
                } elseif ($account->provider === 'instagram') {
                    if (isset($data['username'])) {
                        $updates['name'] = $data['username'];
                    }
                    if (isset($data['profile_picture_url'])) {
                        $updates['avatar'] = $data['profile_picture_url'];
                    }
                }

                if (!empty($updates)) {
                    $account->update($updates);
                    Log::info("FacebookService: Refreshed profile data for {$account->provider} account {$account->id}");
                    return true;
                }
            } else {
                Log::warning('FacebookService: Failed to refresh profile data: ' . $response->body());
            }
        } catch (Exception $e) {
            Log::error('FacebookService: Profile Refresh Exception: ' . $e->getMessage());
        }

        return false;
    }

    /**
     * Ensure this app is subscribed to a Facebook Page for webhook events.
     *
     * @return array{success: bool, error?: string}
     */
    public function subscribePageToWebhooks(string $pageId, string $pageToken): array
    {
        try {
            $response = Http::timeout(30)
                ->asForm()
                ->post("{$this->baseUrl}/{$this->apiVersion}/{$pageId}/subscribed_apps", [
                    'access_token' => $pageToken,
                    'subscribed_fields' => 'feed,messages,messaging_postbacks,message_reads,message_deliveries',
                ]);

            if ($response->successful()) {
                return ['success' => true];
            }

            return [
                'success' => false,
                'error' => $response->body(),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
}
