<?php

namespace App\Services\Social\Actions;

use App\Models\SocialAccount;
use App\Models\User;
use App\Traits\SanitizesUtf8;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Two\User as SocialiteUser;

class ConnectSocialAccountAction
{
    use SanitizesUtf8;

    public function handle(
        User $user,
        string $provider,
        SocialiteUser $socialUser,
        string $token,
        ?string $refreshToken = null,
        ?int $expiresIn = null,
        ?array $metadata = null,
        ?int $socialAppId = null
    ): void {
        Log::info("connectAccount: Connecting {$provider}", [
            'user_id' => $user->id,
            'has_new_refresh_token' => !empty($refreshToken),
            'expires_in' => $expiresIn,
        ]);

        $name = $this->scrubUtf8($socialUser->getName() ?? $socialUser->getNickname());

        if ($provider === 'tiktok') {
            $raw = $socialUser->getRaw();
            if (isset($raw['data']['user']['username'])) {
                $name = $raw['data']['user']['username'];
            } elseif (isset($raw['username'])) {
                $name = $raw['username'];
            } elseif (isset($raw['profile_deep_link']) && preg_match('/@([^\/\?]+)/', $raw['profile_deep_link'], $matches)) {
                $name = $matches[1];
            } else {
                $name = $socialUser->getNickname() ?? $socialUser->getName();
            }
        } elseif (in_array($provider, ['twitter', 'instagram'])) {
            $name = $socialUser->getNickname() ?? $socialUser->getName();
        }

        $metadata = $this->sanitizeDataUtf8($metadata ?? []);
        $metadata['original_name'] = $this->scrubUtf8($socialUser->getName());
        $metadata['nickname'] = $this->scrubUtf8($socialUser->getNickname());

        $account = SocialAccount::withTrashed()
            ->where('provider', $provider)
            ->where('provider_account_id', $socialUser->getId())
            ->first();

        Log::info("connectAccount: Match found?", [
            'match_id' => $account?->id,
            'match_user_id' => $account?->user_id,
        ]);

        if ($account) {
            // Update the existing record regardless of who created it (Merge Logic)
            if ($account->trashed()) {
                $account->restore();
            }

            $safeRefreshToken = $refreshToken;
            if (!$safeRefreshToken) {
                try {
                    $safeRefreshToken = $account->refresh_token;
                } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
                    $safeRefreshToken = null;
                }
            }

            $account->update([
                'user_id' => $user->id, // Take ownership for current session
                'social_app_id' => $socialAppId ?? $account->social_app_id,
                'token' => $token,
                'refresh_token' => $safeRefreshToken,
                'token_expires_at' => $expiresIn ? now()->addSeconds($expiresIn) : null,
                'name' => $name,
                'avatar' => $socialUser->getAvatar(),
                'is_active' => true,
                'metadata' => array_merge($account->metadata ?? [], $metadata),
            ]);
        } else {
            $user->socialAccounts()->create([
                'social_app_id' => $socialAppId,
                'provider' => $provider,
                'provider_account_id' => $socialUser->getId(),
                'name' => $name,
                'avatar' => $socialUser->getAvatar(),
                'token' => $token,
                'refresh_token' => $refreshToken,
                'token_expires_at' => $expiresIn ? now()->addSeconds($expiresIn) : null,
                'metadata' => $metadata,
            ]);
        }

        Log::info("Social account connected/updated: {$provider} for user {$user->id}");
    }
}
