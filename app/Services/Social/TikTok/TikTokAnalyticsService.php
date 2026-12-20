<?php

namespace App\Services\Social\TikTok;

use App\Exceptions\Domain\ThirdPartyApiException;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TikTokAnalyticsService
{
    private string $baseUrl = 'https://open.tiktokapis.com/v2';

    public function __construct(private readonly TikTokTokenService $tokenService)
    {
    }

    public function getVideoDetails(SocialAccount $account, string $videoId): array
    {
        $res = $this->getVideoStats($account, ['video_ids' => [$videoId]]);

        if (!($res['success'] ?? false) || empty($res['data'])) {
            return ['success' => false, 'error' => $res['error'] ?? 'Video not found'];
        }

        $video = $res['data'][0];

        return [
            'success' => true,
            'data' => [
                'id' => $video['id'],
                'media_type' => 'VIDEO',
                'media_url' => null,
                'thumbnail_url' => $video['cover_image_url'] ?? '',
                'caption' => $video['title'] ?? '',
                'description' => $video['video_description'] ?? '',
                'permalink' => $this->buildPermalink($account, $video),
                'timestamp' => $video['create_time'],
                'media_product_type' => 'VIDEO',
                'duration' => $video['duration'] ?? null,
            ],
        ];
    }

    public function getVideoStats(SocialAccount $account, array $filters = []): array
    {
        $this->tokenService->ensureValidToken($account);

        $fields = 'id,title,create_time,cover_image_url,share_url,video_description,duration,height,width,view_count,like_count,comment_count,share_count,embed_link';

        if (isset($filters['video_ids']) && is_array($filters['video_ids'])) {
            $filters['video_ids'] = array_map('strval', $filters['video_ids']);
        }

        $response = Http::timeout(60)
            ->withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
                'Content-Type' => 'application/json',
            ])
            ->post("{$this->baseUrl}/video/query/?fields={$fields}", [
                'filters' => $filters,
            ]);

        if (!$response->successful()) {
            throw ThirdPartyApiException::providerFailure(
                'tiktok',
                $response->body(),
                $response->json('error.code') ?: 'VIDEO_STATS_FAILED',
                $response->status(),
                $response->status() >= 500
            );
        }

        return ['success' => true, 'data' => $response->json('data.videos')];
    }

    public function getUserStats(SocialAccount $account): array
    {
        $this->tokenService->ensureValidToken($account);

        $response = Http::timeout(60)->withHeaders([
            'Authorization' => 'Bearer ' . $account->token,
        ])->get("{$this->baseUrl}/user/info/", [
            'fields' => 'username,display_name,avatar_url,follower_count,following_count,likes_count',
        ]);

        if (!$response->successful()) {
            throw ThirdPartyApiException::providerFailure(
                'tiktok',
                $response->body(),
                'USER_STATS_FAILED',
                $response->status(),
                $response->status() >= 500
            );
        }

        return ['success' => true, 'data' => $response->json('data.user')];
    }

    public function getDemographics(SocialAccount $account): array
    {
        return $this->getUserStats($account);
    }

    public function listVideos(SocialAccount $account, int $maxCount = 20): array
    {
        $this->tokenService->ensureValidToken($account);

        $fields = 'id,title,create_time,share_url,cover_image_url';

        $response = Http::timeout(60)
            ->withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
                'Content-Type' => 'application/json',
            ])
            ->post("{$this->baseUrl}/video/list/?fields={$fields}", [
                'max_count' => $maxCount,
            ]);

        if ($response->successful()) {
            $videos = $response->json('data.videos') ?? [];
            $mapped = array_map(function (array $video) use ($account) {
                $video['permalink'] = $this->buildPermalink($account, $video);
                return $video;
            }, $videos);
            return ['success' => true, 'data' => $mapped];
        }

        $errorCode = $response->json('error.code') ?? 'unknown';
        if (!in_array($errorCode, ['internal_error', 'access_token_invalid'], true)) {
            Log::error('TikTok Video List Error: ' . $response->body());
        }

        return ['success' => false, 'error' => $response->body()];
    }

    private function buildPermalink(SocialAccount $account, array $video): string
    {
        $shareUrl = (string) ($video['share_url'] ?? '');
        $videoId = (string) ($video['id'] ?? '');
        $username = (string) data_get($account->metadata, 'username', '');

        if ($username === '' && $shareUrl !== '') {
            if (preg_match('#tiktok\\.com/@([^/]+)#i', $shareUrl, $matches)) {
                $candidate = $matches[1] ?? '';
                if ($candidate !== '' && strtolower($candidate) !== 'user') {
                    $username = $candidate;
                }
            }
        }

        if ($username !== '' && $videoId !== '') {
            $username = ltrim($username, '@');
            return "https://www.tiktok.com/@{$username}/video/{$videoId}";
        }

        return $shareUrl;
    }
}
