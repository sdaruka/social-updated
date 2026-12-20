<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\SocialAccount;
use App\Models\SocialApp;
use App\Exceptions\Domain\ThirdPartyApiException;
use Exception;

class TikTokService
{
    protected $baseUrl = 'https://open.tiktokapis.com/v2';

    /**
     * Publish a video to TikTok
     */
    /**
     * Get creator info before posting (required for TikTok audit compliance)
     */
    public function getCreatorInfo(SocialAccount $account)
    {
        try {
            $this->ensureValidToken($account);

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
                Log::error('TikTok Creator Info Failed', [
                    'response' => $response->body(),
                    'error_code' => $errorCode
                ]);

                // Check for quota/rate limit errors (Audit Compliance Requirement #b)
                $errorMessage = $body['error']['message'] ?? '';
                if (
                    $errorCode === 'rate_limit_exceeded' ||
                    $errorCode === 'reached_active_user_cap' ||
                    $errorCode === 'spam_risk_too_many_posts' ||
                    stripos($errorMessage, 'daily post cap') !== false ||
                    stripos($errorMessage, 'quota') !== false
                ) {

                    return [
                        'success' => true, // API call worked, but status is "cannot post"
                        'data' => [
                            'can_post' => false,
                            'error_message' => 'You have reached your daily TikTok posting limit. Please try again later.'
                        ]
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
                ]
            ];

        } catch (Exception $e) {
            Log::error('TikTok Creator Info Error', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Publish a video to TikTok
     */
    public function publishVideo(SocialAccount $account, string $videoPath, string $title, array $options = [], string $videoUrl = null)
    {
        try {
            $this->ensureValidToken($account);

            if (!file_exists($videoPath)) {
                throw new Exception("Video file not found: {$videoPath}");
            }

            // Determine Upload Method
            $isPullFromUrl = !empty($videoUrl);
            $chunks = [];
            $videoSize = filesize($videoPath);

            if (!$isPullFromUrl) {
                // ... (Existing Chunk Logic) ...
                $minChunkSize = 64 * 1024 * 1024;
                $currentPos = 0;

                if ($videoSize <= $minChunkSize) {
                    $chunks[] = ['start' => 0, 'size' => $videoSize];
                } else {
                    while ($currentPos < $videoSize) {
                        $remaining = $videoSize - $currentPos;
                        if ($remaining < ($minChunkSize * 2)) {
                            $chunks[] = ['start' => $currentPos, 'size' => $remaining];
                            break;
                        } else {
                            $chunks[] = ['start' => $currentPos, 'size' => $minChunkSize];
                            $currentPos += $minChunkSize;
                        }
                    }
                }
            }

            $totalChunks = count($chunks);

            // 1. INIT upload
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

            $sourceInfo = $isPullFromUrl ? [
                'source' => 'PULL_FROM_URL',
                'video_url' => $videoUrl
            ] : [
                'source' => 'FILE_UPLOAD',
                'video_size' => $videoSize,
                'chunk_size' => ($totalChunks === 1) ? $videoSize : 64 * 1024 * 1024,
                'total_chunk_count' => $totalChunks,
            ];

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

            // 2. Upload Execution (Only if FILE_UPLOAD)
            if (!$isPullFromUrl) {
                $uploadUrl = data_get($initResponse->json(), 'data.upload_url');
                $handle = fopen($videoPath, 'rb');

                foreach ($chunks as $i => $chunkInfo) {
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
                        fclose($handle);
                        throw new Exception("TikTok upload failed at chunk {$i}: " . $uploadResponse->body());
                    }
                }
                fclose($handle);
            }

            // 3. Status Polling - Increased timeout to allow TikTok processing
            // TikTok can take several minutes to process videos, especially with FILE_UPLOAD
            $publishId = data_get($initResponse->json(), 'data.publish_id');

            if (!$publishId) {
                Log::warning('TikTok upload completed but no publish_id returned');
                return ['success' => true, 'data' => $initResponse->json()];
            }

            // Increased from 30s to 5 minutes to allow video processing
            $maxAttempts = 60; // 60 attempts × 5 seconds = 5 minutes max
            $attempt = 0;


            while ($attempt < $maxAttempts) {
                sleep(5); // Increased from 3 to 5 seconds between checks
                $attempt++;

                $statusResponse = $this->checkPublishStatus($account, $publishId);

                if ($statusResponse['success']) {
                    $status = data_get($statusResponse, 'data.data.status');
                    $failReason = data_get($statusResponse, 'data.data.fail_reason');



                    if ($status === 'PUBLISH_COMPLETE') {
                        Log::info('TikTok video published successfully');

                        $finalData = $initResponse->json()['data'] ?? [];
                        $statusData = $statusResponse['data']['data'] ?? [];

                        // Merge status data into response
                        $mergedData = array_merge($finalData, $statusData);

                        // CRITICAL FIX: Use title matching to get the correct video ID
                        // The status response sometimes returns the wrong video ID (previous video)
                        // so we use listVideos() and match by title to ensure uniqueness
                        $videoId = null;

                        try {
                            $listResponse = $this->listVideos($account, 20);

                            if ($listResponse['success'] && !empty($listResponse['data'])) {
                                // Match by title (fuzzy matching since TikTok might truncate)
                                foreach ($listResponse['data'] as $video) {
                                    $videoTitle = $video['title'] ?? '';
                                    $createTime = $video['create_time'] ?? 0;

                                    // SECURITY CHECK: Only match videos created in the last hour (3600 seconds)
                                    // This prevents matching old videos if titles are empty or reused
                                    if ($createTime < (time() - 3600)) {
                                        continue;
                                    }

                                    // Match: either title contains the video title, or vice versa
                                    if (
                                        $title && ($videoTitle === $title ||
                                            stripos($videoTitle, $title) !== false ||
                                            stripos($title, $videoTitle) !== false)
                                    ) {
                                        $videoId = $video['id'];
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

                        // Fallback: Use video ID from status response if title matching failed
                        if (!$videoId) {
                            $statusId = $statusData['publicly_available_post_id'] ?? $statusData['publicaly_available_post_id'] ?? null;
                            if ($statusId) {
                                Log::warning("TikTok: Using video ID from status response (title matching failed)");
                                $mergedData['publicly_available_post_id'] = $statusId;
                                $videoId = $statusId;
                            }
                        }

                        // Fetch initial stats immediately if video ID is available
                        if ($videoId && is_numeric($videoId)) {
                            try {
                                $statsResponse = $this->getVideoStats($account, ['video_ids' => [(string) $videoId]]);

                                if ($statsResponse['success'] && !empty($statsResponse['data'])) {
                                    $videoData = $statsResponse['data'][0];
                                    $mergedData['stats'] = [
                                        'view_count' => $videoData['view_count'] ?? 0,
                                        'like_count' => $videoData['like_count'] ?? 0,
                                        'comment_count' => $videoData['comment_count'] ?? 0,
                                        'share_count' => $videoData['share_count'] ?? 0,
                                        'updated_at' => now()->toDateTimeString()
                                    ];

                                    // Update share URL from stats if not already set
                                    if (empty($mergedData['share_url']) && !empty($videoData['share_url'])) {
                                        $mergedData['share_url'] = $videoData['share_url'];
                                    }

                                    Log::info("TikTok stats fetched successfully for video {$videoId}");
                                }
                            } catch (Exception $e) {
                                Log::warning("Failed to fetch initial TikTok stats: " . $e->getMessage());
                                // Don't fail the entire publish if stats fetch fails
                            }
                        } else {
                            Log::error("TikTok: Could not determine video ID for published video");
                        }

                        return [
                            'success' => true,
                            'data' => $mergedData
                        ];
                    }

                    if ($status === 'FAILED') {
                        $errorMsg = $failReason ?: 'TikTok rejected the video during validation';
                        Log::error("TikTok publish failed: {$errorMsg}");
                        return ['success' => false, 'error' => $errorMsg];
                    }
                }
            }

            Log::warning("TikTok status check timed out after {$attempt} attempts for publish_id: {$publishId}");
            return [
                'success' => true,
                'data' => $initResponse->json(),
                'warning' => 'Upload completed but validation status unknown. Check TikTok app to confirm.'
            ];

        } catch (Exception $e) {
            Log::error('TikTok Publish Error', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Check the publish status of a TikTok video
     */
    public function checkPublishStatus(SocialAccount $account, string $publishId): array
    {
        try {
            $this->ensureValidToken($account);

            $response = Http::timeout(30)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $account->token,
                    'Content-Type' => 'application/json; charset=UTF-8',
                ])
                ->post("{$this->baseUrl}/post/publish/status/fetch/", [
                    'publish_id' => $publishId
                ]);

            if (!$response->successful()) {
                Log::error('TikTok Status Check Failed', [
                    'status' => $response->status(),
                    'body' => $response->body()
                ]);
                return ['success' => false, 'error' => 'Status check failed: ' . $response->status()];
            }

            return ['success' => true, 'data' => $response->json()];

        } catch (Exception $e) {
            Log::error('TikTok Status Check Error', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => 'TikTok Status Check Exception: ' . $e->getMessage()];
        }
    }

    /**
     * Ensure the access token is valid, refresh if necessary
     */
    public function ensureValidToken(SocialAccount $account, bool $force = false)
    {
        $shouldRefresh = $force
            || is_null($account->token_expires_at)
            || $account->token_expires_at->isPast()
            || $account->token_expires_at->copy()->subMinutes(30)->isPast();

        if ($shouldRefresh) {
            if (!$account->refresh_token) {
                Log::warning("TikTok: No refresh token available for account {$account->id}");
                throw new Exception("Session expired. Please Reconnect.");
            }

            try {
                $response = null;
                foreach ($this->resolveCredentialCandidates($account) as $credentials) {
                    $response = Http::timeout(60)->asForm()->post('https://open.tiktokapis.com/v2/oauth/token/', [
                        'client_key' => $credentials['client_id'],
                        'client_secret' => $credentials['client_secret'],
                        'grant_type' => 'refresh_token',
                        'refresh_token' => $account->refresh_token,
                    ]);

                    if ($response->successful()) {
                        break;
                    }
                }

                if ($response === null) {
                    throw new Exception('TikTok credentials are not configured.');
                }

                if ($response->successful()) {
                    $data = $response->json();

                    // Validate required fields exist
                    if (!isset($data['access_token'])) {
                        Log::error("TikTok: Token refresh response missing access_token for account {$account->id}", [
                            'response' => $data,
                            'status' => $response->status()
                        ]);

                        // Mark account as needing reconnection
                        $account->update(['is_active' => false]);

                        throw new Exception("TikTok token refresh failed: Invalid response format. Please reconnect.");
                    }

                    if (!isset($data['expires_in'])) {
                        Log::warning("TikTok: Token refresh response missing expires_in for account {$account->id}, using default");
                        $data['expires_in'] = 86400; // Default to 24 hours
                    }

                    $account->update([
                        'token' => $data['access_token'],
                        'token_expires_at' => now()->addSeconds($data['expires_in']),
                        'refresh_token' => $data['refresh_token'] ?? $account->refresh_token,
                    ]);
                    Log::info("TikTok: Successfully refreshed token for account {$account->id}");
                } else {
                    $error = $response->json();
                    Log::error("TikTok: Token refresh failed for account {$account->id}", [
                        'error' => $error,
                        'status' => $response->status()
                    ]);

                    // Mark account as needing reconnection
                    $account->update(['is_active' => false]);

                    throw new Exception("TikTok Re-authentication failed. Please Reconnect.");
                }
            } catch (Exception $e) {
                Log::error("TikTok: Token refresh exception for account {$account->id}: " . $e->getMessage());

                // Mark account as needing reconnection
                $account->update(['is_active' => false]);

                throw new Exception("TikTok Re-authentication failed. Please Reconnect.");
            }
        }
    }

    /**
     * @return array<int, array{client_id: string, client_secret: string}>
     */
    private function resolveCredentialCandidates(SocialAccount $account): array
    {
        $socialApp = null;
        if ($account->social_app_id) {
            $socialApp = SocialApp::query()
                ->where('id', $account->social_app_id)
                ->where('is_active', true)
                ->where('provider', 'tiktok')
                ->first();
        }

        if (!$socialApp) {
            $socialApp = SocialApp::query()
                ->where('is_active', true)
                ->where('provider', 'tiktok')
                ->orderByDesc('id')
                ->first();
        }

        $clientId = (string) ($socialApp->client_id ?? config('services.tiktok.client_id', ''));
        $clientSecret = (string) ($socialApp->client_secret ?? config('services.tiktok.client_secret', ''));
        $previousSecret = (string) ($socialApp->previous_client_secret ?? '');

        $candidates = [];
        if ($clientId !== '' && $clientSecret !== '') {
            $candidates[] = ['client_id' => $clientId, 'client_secret' => $clientSecret];
        }
        if ($clientId !== '' && $previousSecret !== '' && $previousSecret !== $clientSecret) {
            $candidates[] = ['client_id' => $clientId, 'client_secret' => $previousSecret];
        }

        return $candidates;
    }
    /**
     * Get detailed video metadata
     */
    public function getVideoDetails(SocialAccount $account, $videoId)
    {
        $res = $this->getVideoStats($account, ['video_ids' => [$videoId]]);

        if ($res['success'] && !empty($res['data'])) {
            $v = $res['data'][0];
            return [
                'success' => true,
                'data' => [
                    'id' => $v['id'],
                    'media_type' => 'VIDEO',
                    'media_url' => null, // TikTok does not provide direct download URL
                    'thumbnail_url' => $v['cover_image_url'] ?? '',
                    'caption' => $v['title'] ?? '',
                    'description' => $v['video_description'] ?? '',
                    'permalink' => $v['share_url'] ?? '',
                    'timestamp' => $v['create_time'],
                    'media_product_type' => 'VIDEO',
                    'duration' => $v['duration'] ?? null,
                ]
            ];
        }

        return ['success' => false, 'error' => $res['error'] ?? 'Video not found'];
    }

    /**
     * Get video stats
     */
    public function getVideoStats(SocialAccount $account, $filters = [])
    {
        $this->ensureValidToken($account);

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
                'filters' => $filters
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

    /**
     * Get user info and stats
     */
    public function getUserStats(SocialAccount $account)
    {
        $this->ensureValidToken($account);

        $response = Http::timeout(60)->withHeaders([
            'Authorization' => 'Bearer ' . $account->token,
        ])->get("{$this->baseUrl}/user/info/", [
                    'fields' => 'username,display_name,avatar_url,follower_count,following_count,likes_count'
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

    /**
     * Get TikTok demographics
     * Note: Detailed demographics usually require TikTok Business API scopes
     */
    public function getDemographics(SocialAccount $account)
    {
        return $this->getUserStats($account);
    }

    /**
     * List user's videos
     */
    public function listVideos(SocialAccount $account, int $maxCount = 20)
    {
        $this->ensureValidToken($account);

        $fields = 'id,title,create_time,share_url,cover_image_url';

        $response = Http::timeout(60)
            ->withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
                'Content-Type' => 'application/json',
            ])
            ->post("{$this->baseUrl}/video/list/?fields={$fields}", [
                'max_count' => $maxCount
            ]);

        if (!$response->successful()) {
            $errorData = $response->json();
            $errorCode = $errorData['error']['code'] ?? 'unknown';

            // Don't log errors for private accounts or empty results (expected behavior)
            if (!in_array($errorCode, ['internal_error', 'access_token_invalid'])) {
                Log::error('TikTok Video List Error: ' . $response->body());
            }

            return ['success' => false, 'error' => $response->body()];
        }

        return ['success' => true, 'data' => $response->json('data.videos')];
    }

    public function deletePost(SocialAccount $account, $postId)
    {
        return ['success' => false, 'error' => 'Deletion not supported by TikTok API'];
    }
}
