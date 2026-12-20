<?php

namespace App\Services\Social\LinkedIn;

use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use Exception;

class LinkedInService
{
    private string $baseUrl = 'https://api.linkedin.com/v2';
    private LinkedInTokenService $tokenService;

    public function __construct(?LinkedInTokenService $tokenService = null)
    {
        $this->tokenService = $tokenService ?? new LinkedInTokenService();
    }

    /**
     * Get the user's profile information.
     */
    public function getProfile(SocialAccount $account): array
    {
        $this->tokenService->ensureValidToken($account);

        $response = Http::withToken($account->token)
            ->get("{$this->baseUrl}/me");

        if (!$response->successful()) {
            throw new Exception('Failed to fetch LinkedIn profile: ' . $response->body());
        }

        return $response->json();
    }

    /**
     * Publish a new UGC Post.
     */
    public function publishPost(SocialAccount $account, string $text, ?string $mediaUrl = null, string $mediaType = 'NONE'): array
    {
        $this->tokenService->ensureValidToken($account);

        $urn = $account->platform_id; 
        if (!str_contains($urn, 'urn:li:')) {
            $urn = "urn:li:person:{$urn}";
        }

        $shareMediaCategory = $mediaType !== 'NONE' ? 'IMAGE' : 'NONE';

        $payload = [
            'author' => $urn,
            'lifecycleState' => 'PUBLISHED',
            'specificContent' => [
                'com.linkedin.ugc.ShareContent' => [
                    'shareCommentary' => [
                        'text' => $text,
                    ],
                    'shareMediaCategory' => $shareMediaCategory,
                ],
            ],
            'visibility' => [
                'com.linkedin.MemberNetworkVisibility' => 'PUBLIC',
            ],
        ];

        if ($shareMediaCategory !== 'NONE' && $mediaUrl) {
            $payload['specificContent']['com.linkedin.ugc.ShareContent']['media'] = [
                [
                    'status' => 'READY',
                    'originalUrl' => $mediaUrl,
                ],
            ];
        }

        $response = Http::withToken($account->token)
            ->withHeaders(['X-Restli-Protocol-Version' => '2.0.0'])
            ->post("{$this->baseUrl}/ugcPosts", $payload);

        if (!$response->successful()) {
            throw new Exception('LinkedIn UGC Post failed: ' . $response->body());
        }

        return $response->json();
    }

    /**
     * Get basic stats.
     */
    public function getPostStats(SocialAccount $account, string $urn): array
    {
        $this->tokenService->ensureValidToken($account);

        $response = Http::withToken($account->token)
            ->get("{$this->baseUrl}/organizationalEntityShareStatistics?shares[0]={$urn}");

        if (!$response->successful()) {
            throw new Exception('LinkedIn Analytics failed: ' . $response->body());
        }

        return $response->json('elements')[0] ?? [];
    }
}
