<?php

namespace App\Services\Social\TikTok;

use App\Exceptions\Domain\ThirdPartyApiException;
use App\Models\SocialAccount;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TikTokPublishingService
{
    private string $baseUrl = 'https://open.tiktokapis.com/v2';
    private const MIN_CHUNK_SIZE = 5 * 1024 * 1024;
    private const MAX_CHUNK_SIZE = 64 * 1024 * 1024;
    private const DEFAULT_CHUNK_SIZE = 10 * 1024 * 1024;

    public function __construct(
        private readonly TikTokTokenService $tokenService,
        private readonly TikTokAnalyticsService $analyticsService
    ) {
    }

    public function getCreatorInfo(SocialAccount $account): array
    {
        try {
            $this->tokenService->ensureValidToken($account);

            $response = Http::timeout(30)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $account->token,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])
                ->withBody('{}', 'application/json')
                ->post("{$this->baseUrl}/post/publish/creator_info/query/");

            $body = $response->json();
            $errorCode = $body['error']['code'] ?? 'ok';

            if ($errorCode !== 'ok' || !$response->successful()) {
                $errorMessage = $body['error']['message'] ?? '';

                Log::error('TikTok Creator Info Failed', [
                    'response' => $response->body(),
                    'error_code' => $errorCode,
                ]);

                if (
                    $errorCode === 'rate_limit_exceeded'
                    || $errorCode === 'reached_active_user_cap'
                    || $errorCode === 'spam_risk_too_many_posts'
                    || stripos($errorMessage, 'daily post cap') !== false
                    || stripos($errorMessage, 'quota') !== false
                ) {
                    return [
                        'success' => true,
                        'data' => [
                            'can_post' => false,
                            'error_message' => 'You have reached your daily TikTok posting limit. Please try again later.',
                        ],
                    ];
                }

                throw ThirdPartyApiException::providerFailure(
                    'tiktok',
                    $errorMessage ?: 'Failed to fetch creator info',
                    $errorCode,
                    $response->status()
                );
            }

            $data = $body['data'] ?? [];

            return [
                'success' => true,
                'data' => [
                    'can_post' => true,
                    'creator_nickname' => $data['creator_nickname'] ?? $data['creator_username'] ?? '',
                    'comment_disabled' => $data['comment_disabled'] ?? false,
                    'duet_disabled' => $data['duet_disabled'] ?? false,
                    'stitch_disabled' => $data['stitch_disabled'] ?? false,
                    'max_video_post_duration_sec' => $data['max_video_post_duration_sec'] ?? 60,
                    'privacy_level_options' => $data['privacy_level_options'] ?? ['PUBLIC_TO_EVERYONE', 'SELF_ONLY', 'MUTUAL_FOLLOW_FRIENDS'],
                ],
            ];
        } catch (Exception $e) {
            Log::error('TikTok Creator Info Error', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function publishVideo(
        SocialAccount $account,
        string $videoPath,
        string $title,
        array $options = [],
        ?string $videoUrl = null
    ): array {
        try {
            $this->tokenService->ensureValidToken($account);

            if (!file_exists($videoPath)) {
                throw new Exception("Video file not found: {$videoPath}");
            }

            $isPullFromUrl = !empty($videoUrl);
            $videoSize = filesize($videoPath);
            $chunkSize = $this->resolveChunkSize($videoSize, $options);
            $chunks = $isPullFromUrl ? [] : $this->buildChunks($videoSize, $chunkSize);
            $totalChunks = count($chunks);

            $postInfo = [
                'title' => $title,
                'privacy_level' => $options['privacy_level'] ?? 'PUBLIC_TO_EVERYONE',
                'disable_duet' => $options['disable_duet'] ?? true,
                'disable_comment' => $options['disable_comment'] ?? true,
                'disable_stitch' => $options['disable_stitch'] ?? true,
                'video_cover_timestamp_ms' => 1000,
                'brand_content_toggle' => $options['brand_content_toggle'] ?? false,
                'brand_organic_toggle' => $options['brand_organic_toggle'] ?? false,
                'ai_generated' => $options['ai_generated'] ?? false,
            ];

            $sourceInfo = $isPullFromUrl
                ? [
                    'source' => 'PULL_FROM_URL',
                    'video_url' => $videoUrl,
                ]
                : [
                    'source' => 'FILE_UPLOAD',
                    'video_size' => $videoSize,
                    'chunk_size' => ($totalChunks === 1) ? $videoSize : $chunkSize,
                    'total_chunk_count' => $totalChunks,
                ];

            Log::info('TikTok Video Init Attempt', [
                'video_size' => $videoSize ?? null,
                'chunk_size_option' => $options['chunk_size'] ?? null,
                'resolved_chunk_size' => $chunkSize ?? null,
                'total_chunks_calc' => $totalChunks ?? null,
                'source_info' => $sourceInfo,
                'chunks_array' => $chunks,
            ]);

            $initResponse = Http::timeout(3600)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $account->token,
                    'Content-Type' => 'application/json; charset=UTF-8',
                ])
                ->post("{$this->baseUrl}/post/publish/video/init/", [
                    'post_info' => $postInfo,
                    'source_info' => $sourceInfo,
                ]);

            if (!$initResponse->successful()) {
                throw new Exception('TikTok Init Failed: ' . $initResponse->body());
            }

            if (!$isPullFromUrl) {
                $this->uploadChunks($initResponse->json('data.upload_url'), $videoPath, $videoSize, $chunks);
            }

            $publishId = $initResponse->json('data.publish_id');
            if (!$publishId) {
                Log::warning('TikTok upload completed but no publish_id returned');
                return ['success' => true, 'data' => $initResponse->json()];
            }

            return $this->pollPublishStatus($account, $publishId, $title, $initResponse->json('data') ?? []);
        } catch (Exception $e) {
            Log::error('TikTok Publish Error', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function checkPublishStatus(SocialAccount $account, string $publishId): array
    {
        try {
            $this->tokenService->ensureValidToken($account);

            $response = Http::timeout(30)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $account->token,
                    'Content-Type' => 'application/json; charset=UTF-8',
                ])
                ->post("{$this->baseUrl}/post/publish/status/fetch/", [
                    'publish_id' => $publishId,
                ]);

            if (!$response->successful()) {
                Log::error('TikTok Status Check Failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return ['success' => false, 'error' => 'Status check failed: ' . $response->status()];
            }

            return ['success' => true, 'data' => $response->json()];
        } catch (Exception $e) {
            Log::error('TikTok Status Check Error', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => 'TikTok Status Check Exception: ' . $e->getMessage()];
        }
    }

    public function deletePost(SocialAccount $account, string $postId): array
    {
        return ['success' => false, 'error' => 'Deletion not supported by TikTok API'];
    }

    /**
     * @return array<int, array{start:int,size:int}>
     */
    private function buildChunks(int $videoSize, int $chunkSize): array
    {
        if ($videoSize <= $chunkSize) {
            return [['start' => 0, 'size' => $videoSize]];
        }

        $chunks = [];
        $currentPos = 0;
        $totalChunks = (int) max(1, floor($videoSize / $chunkSize));

        for ($i = 0; $i < $totalChunks; $i++) {
            $isLastChunk = ($i === $totalChunks - 1);
            $currentChunkSize = $isLastChunk ? ($videoSize - $currentPos) : $chunkSize;
            $chunks[] = ['start' => $currentPos, 'size' => $currentChunkSize];
            $currentPos += $currentChunkSize;
        }

        return $chunks;
    }

    private function resolveChunkSize(int $videoSize, array $options): int
    {
        if ($videoSize <= self::MAX_CHUNK_SIZE) {
            return $videoSize;
        }

        $requested = (int) ($options['chunk_size'] ?? 0);
        if ($requested <= 0) {
            $requested = self::DEFAULT_CHUNK_SIZE;
        }

        if ($requested < self::MIN_CHUNK_SIZE) {
            $requested = self::MIN_CHUNK_SIZE;
        }

        if ($requested > self::MAX_CHUNK_SIZE) {
            $requested = self::MAX_CHUNK_SIZE;
        }

        // We MUST cap chunk size to half of MAX_CHUNK_SIZE (32MB) because we use floor(), 
        // meaning the final "oversized" chunk can be up to ~2x the chunk size. 
        // This ensures the final chunk absolutely never falls out of the 64MB TikTok limit.
        $safeMaxChunkSize = (int) (self::MAX_CHUNK_SIZE / 2);
        if ($requested > $safeMaxChunkSize) {
            $requested = $safeMaxChunkSize;
        }

        return $requested;
    }

    /**
     * @param array<int, array{start:int,size:int}> $chunks
     */
    private function uploadChunks(string $uploadUrl, string $videoPath, int $videoSize, array $chunks): void
    {
        $handle = fopen($videoPath, 'rb');
        if (!is_resource($handle)) {
            throw new Exception('Unable to read video file for upload.');
        }

        try {
            foreach ($chunks as $index => $chunkInfo) {
                fseek($handle, $chunkInfo['start']);
                $chunkData = fread($handle, $chunkInfo['size']);
                $chunkLength = strlen($chunkData);
                $rangeEnd = $chunkInfo['start'] + $chunkLength - 1;

                $uploadResponse = Http::timeout(7200)
                    ->withBody($chunkData, 'video/mp4')
                    ->withHeaders([
                        'Content-Range' => "bytes {$chunkInfo['start']}-{$rangeEnd}/{$videoSize}",
                        'Content-Length' => $chunkLength,
                    ])
                    ->put($uploadUrl);

                if (!$uploadResponse->successful()) {
                    throw new Exception("TikTok upload failed at chunk {$index}: " . $uploadResponse->body());
                }
            }
        } finally {
            fclose($handle);
        }
    }

    private function pollPublishStatus(
        SocialAccount $account,
        string $publishId,
        string $title,
        array $initData
    ): array {
        $maxAttempts = 60;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            sleep(5);
            $statusResponse = $this->checkPublishStatus($account, $publishId);

            if (!($statusResponse['success'] ?? false)) {
                continue;
            }

            $status = data_get($statusResponse, 'data.data.status');
            $failReason = data_get($statusResponse, 'data.data.fail_reason');

            if ($status === 'FAILED') {
                $errorMsg = $failReason ?: 'TikTok rejected the video during validation';
                Log::error("TikTok publish failed: {$errorMsg}");
                return ['success' => false, 'error' => $errorMsg];
            }

            if ($status === 'PUBLISH_COMPLETE') {
                $statusData = data_get($statusResponse, 'data.data', []);
                $mergedData = array_merge($initData, is_array($statusData) ? $statusData : []);
                return $this->enrichPublishedVideoData($account, $title, $mergedData);
            }
        }

        Log::warning("TikTok status check timed out for publish_id: {$publishId}");

        return [
            'success' => true,
            'data' => $initData,
            'warning' => 'Upload completed but validation status unknown. Check TikTok app to confirm.',
        ];
    }

    private function enrichPublishedVideoData(SocialAccount $account, string $title, array $mergedData): array
    {
        $videoId = null;

        try {
            $listResponse = $this->analyticsService->listVideos($account, 20);

            if (($listResponse['success'] ?? false) && !empty($listResponse['data'])) {
                foreach ($listResponse['data'] as $video) {
                    $videoTitle = $video['title'] ?? '';
                    $createTime = (int) ($video['create_time'] ?? 0);

                    if ($createTime < (time() - 3600)) {
                        continue;
                    }

                    if (
                        $title
                        && (
                            $videoTitle === $title
                            || stripos($videoTitle, $title) !== false
                            || stripos($title, $videoTitle) !== false
                        )
                    ) {
                        $videoId = (string) $video['id'];
                        $mergedData['publicly_available_post_id'] = $videoId;
                        $mergedData['share_url'] = $video['share_url'] ?? '';
                        Log::info("TikTok: Matched video by title - ID: {$videoId}");
                        break;
                    }
                }
            }
        } catch (Exception $e) {
            Log::warning("Failed to list videos for title matching: " . $e->getMessage());
        }

        if (!$videoId) {
            $fallbackId = $mergedData['publicly_available_post_id'] ?? $mergedData['publicaly_available_post_id'] ?? null;
            if ($fallbackId) {
                $videoId = (string) $fallbackId;
                $mergedData['publicly_available_post_id'] = $videoId;
                Log::warning('TikTok: Using video ID from status response (title matching failed)');
            }
        }

        if ($videoId && is_numeric($videoId)) {
            try {
                $statsResponse = $this->analyticsService->getVideoStats($account, ['video_ids' => [$videoId]]);
                if (($statsResponse['success'] ?? false) && !empty($statsResponse['data'])) {
                    $videoData = $statsResponse['data'][0];
                    $mergedData['stats'] = [
                        'view_count' => $videoData['view_count'] ?? 0,
                        'like_count' => $videoData['like_count'] ?? 0,
                        'comment_count' => $videoData['comment_count'] ?? 0,
                        'share_count' => $videoData['share_count'] ?? 0,
                        'updated_at' => now()->toDateTimeString(),
                    ];

                    if (empty($mergedData['share_url']) && !empty($videoData['share_url'])) {
                        $mergedData['share_url'] = $videoData['share_url'];
                    }
                }
            } catch (Exception $e) {
                Log::warning("Failed to fetch initial TikTok stats: " . $e->getMessage());
            }
        } else {
            Log::error('TikTok: Could not determine video ID for published video');
        }

        Log::info('TikTok video published successfully');
        return ['success' => true, 'data' => $mergedData];
    }
}
