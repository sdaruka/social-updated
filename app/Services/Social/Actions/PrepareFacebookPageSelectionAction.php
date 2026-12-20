<?php

namespace App\Services\Social\Actions;

use App\Models\User;
use App\Services\Social\FacebookService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PrepareFacebookPageSelectionAction
{
    public function __construct(private readonly FacebookService $facebookService)
    {
    }

    public function handle(User $user, string $provider, string $token, ?int $socialAppId = null): ?string
    {
        $longLived = $this->facebookService->exchangeForLongLivedToken($token);
        $effectiveToken = $longLived['success'] ? $longLived['access_token'] : $token;

        $allPages = [];
        $nextUrl = "https://graph.facebook.com/v24.0/me/accounts?" . http_build_query([
            'access_token' => $effectiveToken,
            'limit' => 100,
            'fields' => 'id,name,access_token,picture{url},category,fan_count,instagram_business_account{id,username,profile_picture_url,media_count,followers_count}',
        ]);

        while ($nextUrl) {
            $response = Http::get($nextUrl);
            if ($response->successful()) {
                $payload = $response->json();
                $allPages = array_merge($allPages, $payload['data'] ?? []);
                $nextUrl = $payload['paging']['next'] ?? null;
            } else {
                Log::error('Facebook Callback: Failed to fetch pages: ' . $response->body());
                $nextUrl = null;
            }
        }

        if (empty($allPages)) {
            return null;
        }

        $key = Str::random(32);
        Cache::put("social_temp_{$key}", [
            'pages' => $allPages,
            'provider' => $provider,
            'token' => $effectiveToken,
            'user_id' => $user->id,
            'social_app_id' => $socialAppId,
        ], 600);

        return $key;
    }
}
