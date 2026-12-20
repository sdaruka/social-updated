<?php

namespace App\Services\Social\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Two\User as SocialiteUser;

class PrepareYouTubeChannelSelectionAction
{
    public function handle(User $user, string $provider, SocialiteUser $socialUser, ?int $socialAppId = null): ?string
    {
        Log::info('SocialCallback: Fetching YouTube channels', [
            'user_id' => $user->id,
            'has_token' => !empty($socialUser->token),
            'has_refresh_token' => !empty($socialUser->refreshToken),
            'expires_in' => $socialUser->expiresIn,
        ]);

        if (empty($socialUser->refreshToken)) {
            Log::warning('SocialCallback: No refresh token received from Google! Check access_type=offline and prompt=consent.');
        }

        $response = Http::get('https://www.googleapis.com/youtube/v3/channels', [
            'access_token' => $socialUser->token,
            'part' => 'snippet,contentDetails,statistics',
            'mine' => 'true',
        ]);

        Log::info('SocialCallback: YouTube channels API response', [
            'status' => $response->status(),
            'item_count' => count($response->json('items') ?? []),
            'body_preview' => substr($response->body(), 0, 300),
        ]);

        if (!$response->successful() || empty($response->json('items'))) {
            Log::error('SocialCallback: YouTube channel fetch failed or empty', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            return null;
        }

        $key = Str::random(32);
        Cache::put("social_temp_{$key}", [
            'pages' => $response->json('items'),
            'provider' => $provider,
            'token' => $socialUser->token,
            'refresh_token' => $socialUser->refreshToken,
            'expires_in' => $socialUser->expiresIn,
            'user_id' => $user->id,
            'social_app_id' => $socialAppId,
        ], 600);

        Log::info('SocialCallback: Redirecting to select-pages', [
            'key' => $key,
            'channel_count' => count($response->json('items')),
        ]);

        return $key;
    }
}
