<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use Exception;

class LinkedInService
{
    private string $baseUrl = 'https://api.linkedin.com/v2';

    /**
     * Get the user's profile information.
     */
    public function getProfile(SocialAccount $account): array
    {
        $response = Http::withToken($account->token)
            ->get("{$this->baseUrl}/me");

        if (!$response->successful()) {
            throw new Exception('Failed to fetch LinkedIn profile: ' . $response->body());
        }

        return $response->json();
    }

    /**
     * Publish a new UGC Post (User Generated Content) to a LinkedIn Profile or Organization.
     */
    public function publishPost(SocialAccount $account, string $text, ?string $mediaUrl = null, string $mediaType = 'NONE'): array
    {
        // Must resolve the author URN. Usually standard person URN.
        // If it's a page, it's an organization URN.
        $urn = $account->platform_id; // Either urn:li:person:123 or urn:li:organization:123

        if (!str_contains($urn, 'urn:li:')) {
            $urn = "urn:li:person:{$urn}";
        }

        $shareMediaCategory = $mediaType !== 'NONE' ? 'IMAGE' : 'NONE'; // Default to IMAGE if media exists, logic can be expanded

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
                'com.linkedin.ugc.MemberNetworkVisibility' => 'PUBLIC',
            ],
        ];

        // If media is attached, we add it to the media array
        if ($shareMediaCategory !== 'NONE' && $mediaUrl) {
            $payload['specificContent']['com.linkedin.ugc.ShareContent']['media'] = [
                [
                    'status' => 'READY',
                    'description' => [
                        'text' => 'Media description',
                    ],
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
     * Get basic stats for a specific UGC post.
     */
    public function getPostStats(SocialAccount $account, string $urn): array
    {
        $response = Http::withToken($account->token)
            ->get("{$this->baseUrl}/organizationalEntityShareStatistics?shares[0]={$urn}");

        if (!$response->successful()) {
            throw new Exception('LinkedIn Analytics failed: ' . $response->body());
        }

        return $response->json('elements')[0] ?? [];
    }
}
