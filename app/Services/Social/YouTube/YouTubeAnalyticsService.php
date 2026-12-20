<?php

namespace App\Services\Social\YouTube;

use App\Models\SocialAccount;
use Exception;
use Illuminate\Support\Facades\Http;

class YouTubeAnalyticsService
{
    public function __construct(private readonly YouTubeTokenService $tokenService)
    {
    }

    public function getVideoDetails(SocialAccount $account, $videoId): array
    {
        $this->tokenService->ensureValidToken($account);

        $response = Http::timeout(60)->withHeaders([
            'Authorization' => 'Bearer ' . $account->token,
        ])->get('https://www.googleapis.com/youtube/v3/videos', [
            'part' => 'snippet,contentDetails,statistics',
            'id' => $videoId,
        ]);

        if (!$response->successful()) {
            return ['success' => false, 'error' => $response->body()];
        }

        $items = $response->json('items');
        if (empty($items)) {
            return ['success' => false, 'error' => 'Video not found'];
        }

        $item = $items[0];
        $snippet = $item['snippet'];
        $contentDetails = $item['contentDetails'] ?? [];
        $durationIso = $contentDetails['duration'] ?? null;
        $durationSeconds = 0;

        if ($durationIso) {
            $durationSeconds = $this->parseIso8601Duration($durationIso);
        }

        return [
            'success' => true,
            'data' => [
                'id' => $item['id'],
                'media_type' => 'VIDEO',
                'media_url' => null,
                'thumbnail_url' => $snippet['thumbnails']['maxres']['url'] ?? $snippet['thumbnails']['high']['url'] ?? $snippet['thumbnails']['medium']['url'] ?? '',
                'caption' => $snippet['title'],
                'description' => $snippet['description'],
                'permalink' => "https://www.youtube.com/watch?v=" . $item['id'],
                'timestamp' => $snippet['publishedAt'],
                'media_product_type' => 'VIDEO',
                'statistics' => $item['statistics'] ?? [],
                'duration' => $durationSeconds,
            ],
        ];
    }

    public function getVideosDetails(SocialAccount $account, array $videoIds): array
    {
        if (empty($videoIds)) {
            return ['success' => true, 'data' => []];
        }

        $this->tokenService->ensureValidToken($account);

        $response = Http::timeout(60)->withHeaders([
            'Authorization' => 'Bearer ' . $account->token,
        ])->get('https://www.googleapis.com/youtube/v3/videos', [
            'part' => 'snippet,contentDetails,statistics',
            'id' => implode(',', $videoIds),
        ]);

        if (!$response->successful()) {
            return ['success' => false, 'error' => $response->body()];
        }

        $items = $response->json('items') ?? [];
        $mapped = [];

        foreach ($items as $item) {
            $snippet = $item['snippet'];
            $mapped[$item['id']] = [
                'id' => $item['id'],
                'media_type' => 'VIDEO',
                'thumbnail_url' => $snippet['thumbnails']['high']['url'] ?? $snippet['thumbnails']['medium']['url'] ?? $snippet['thumbnails']['default']['url'] ?? '',
                'caption' => $snippet['title'],
                'description' => $snippet['description'],
                'permalink' => "https://www.youtube.com/watch?v=" . $item['id'],
                'timestamp' => $snippet['publishedAt'],
            ];
        }

        return ['success' => true, 'data' => $mapped];
    }

    public function getVideoStats(SocialAccount $account, $videoId): array
    {
        $res = $this->getVideoDetails($account, $videoId);

        if ($res['success']) {
            return ['success' => true, 'data' => $res['data']['statistics'] ?? []];
        }

        return $res;
    }

    public function getChannelStats(SocialAccount $account): array
    {
        $this->tokenService->ensureValidToken($account);

        $response = Http::timeout(60)->withHeaders([
            'Authorization' => 'Bearer ' . $account->token,
        ])->get('https://www.googleapis.com/youtube/v3/channels', [
            'part' => 'statistics,contentDetails',
            'mine' => 'true',
        ]);

        if (!$response->successful()) {
            return ['success' => false, 'error' => $response->body()];
        }

        $items = $response->json('items');
        if (empty($items)) {
            return ['success' => false, 'error' => 'Channel not found'];
        }

        return ['success' => true, 'data' => $items[0]];
    }

    public function getDemographics(SocialAccount $account): array
    {
        return $this->getChannelStats($account);
    }

    public function listVideos(SocialAccount $account, $limit = 20): array
    {
        try {
            $this->tokenService->ensureValidToken($account);
            $channelRes = $this->getChannelStats($account);

            if (!$channelRes['success']) {
                return $channelRes;
            }

            $uploadsPlaylistId = $channelRes['data']['contentDetails']['relatedPlaylists']['uploads'] ?? null;
            if (!$uploadsPlaylistId) {
                return ['success' => false, 'error' => 'Could not find uploads playlist.'];
            }

            $response = Http::timeout(60)->withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
            ])->get('https://www.googleapis.com/youtube/v3/playlistItems', [
                'part' => 'snippet,contentDetails',
                'playlistId' => $uploadsPlaylistId,
                'maxResults' => $limit,
            ]);

            if ($response->successful()) {
                $items = $response->json('items') ?? [];
                $videos = [];

                foreach ($items as $item) {
                    $snippet = $item['snippet'];
                    $contentDetails = $item['contentDetails'];

                    $videos[] = [
                        'id' => $contentDetails['videoId'],
                        'title' => $snippet['title'],
                        'description' => $snippet['description'],
                        'thumbnail_url' => $snippet['thumbnails']['medium']['url'] ?? $snippet['thumbnails']['default']['url'] ?? '',
                        'published_at' => $snippet['publishedAt'],
                        'permalink' => "https://www.youtube.com/watch?v=" . $contentDetails['videoId'],
                    ];
                }

                return ['success' => true, 'data' => $videos];
            }

            return ['success' => false, 'error' => $response->body()];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    protected function parseIso8601Duration($duration): int
    {
        try {
            $interval = new \DateInterval($duration);
            return ($interval->h * 3600) + ($interval->i * 60) + $interval->s;
        } catch (Exception $e) {
            return 0;
        }
    }
}

