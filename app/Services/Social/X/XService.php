<?php

namespace App\Services\Social\X;

use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use Exception;

class XService
{
    private string $baseUrl = 'https://api.twitter.com/2';
    private XTokenService $tokenService;

    public function __construct(?XTokenService $tokenService = null)
    {
        $this->tokenService = $tokenService ?? new XTokenService();
    }

    /**
     * Get the user's profile information.
     */
    public function getProfile(SocialAccount $account): array
    {
        $this->tokenService->ensureValidToken($account);

        $response = Http::withToken($account->token)
            ->get("{$this->baseUrl}/users/me", [
                'user.fields' => 'public_metrics,profile_image_url'
            ]);

        if (!$response->successful()) {
            throw new Exception('Failed to fetch X profile: ' . $response->body());
        }

        return $response->json('data');
    }

    /**
     * Publish a new Tweet.
     */
    public function publishTweet(SocialAccount $account, string $text, ?string $mediaId = null): array
    {
        $this->tokenService->ensureValidToken($account);

        $payload = [
            'text' => substr($text, 0, 280)
        ];

        if ($mediaId) {
            $payload['media'] = ['media_ids' => [$mediaId]];
        }

        $response = Http::withToken($account->token)
            ->post("{$this->baseUrl}/tweets", $payload);

        if (!$response->successful()) {
            throw new Exception('Tweet creation failed: ' . $response->body());
        }

        return $response->json('data');
    }

    /**
     * Get analytics for a specific tweet.
     */
    public function getTweetAnalytics(SocialAccount $account, string $tweetId): array
    {
        $this->tokenService->ensureValidToken($account);

        $response = Http::withToken($account->token)
            ->get("{$this->baseUrl}/tweets/{$tweetId}", [
                'tweet.fields' => 'public_metrics,non_public_metrics,organic_metrics'
            ]);

        if (!$response->successful()) {
            throw new Exception('Analytics retrieval failed: ' . $response->body());
        }

        return $response->json('data.public_metrics') ?? [];
    }
}
