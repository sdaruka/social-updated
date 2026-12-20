<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\SocialAccount;
use App\Models\SocialApp;
use App\Exceptions\Domain\ThirdPartyApiException;
use Exception;

class YouTubeService
{
    protected $accessToken;

    public function __construct($accessToken = null)
    {
        $this->accessToken = $accessToken;
    }
    /**
     * Create Live Broadcast & Stream (Simulated Live)
     */
    public function createLiveBroadcast(SocialAccount $account, $title, $description = '', $privacy = 'public')
    {
        set_time_limit(120);
        $this->ensureValidToken($account);
        $token = $account->token;


        try {
            Log::info("YouTube: Starting live broadcast creation", ['title' => $title]);

            // 1. Create Broadcast Object
            $broadcastResponse = Http::withToken($token)
                ->timeout(30) // Reduced from 60
                ->retry(2, 50) // Reduced from 3, 100
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->post('https://www.googleapis.com/youtube/v3/liveBroadcasts?part=snippet,status,contentDetails', [
                    'snippet' => [
                        'title' => substr($title, 0, 99),
                        'description' => substr($description, 0, 4900),
                        'scheduledStartTime' => now()->toIso8601String(),
                    ],
                    'status' => [
                        'privacyStatus' => $privacy,
                        'selfDeclaredMadeForKids' => false
                    ],
                    'contentDetails' => [
                        'latencyPreference' => 'low',
                        'enableAutoStart' => true,
                        'enableAutoStop' => true
                    ]
                ]);

            if (!$broadcastResponse->successful()) {
                throw ThirdPartyApiException::providerFailure(
                    'youtube',
                    $broadcastResponse->body(),
                    'BROADCAST_INIT_FAILED',
                    $broadcastResponse->status(),
                    $broadcastResponse->status() >= 500
                );
            }

            $broadcastId = $broadcastResponse['id'];
            Log::info("YouTube: Broadcast created", ['id' => $broadcastId]);

            // 2. Create Stream Object
            $streamResponse = Http::withToken($token)
                ->timeout(30)
                ->retry(2, 50)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->post('https://www.googleapis.com/youtube/v3/liveStreams?part=snippet,cdn', [
                    'snippet' => [
                        'title' => "Stream for " . substr($title, 0, 50),
                    ],
                    'cdn' => [
                        'resolution' => '1080p',
                        'frameRate' => '30fps',
                        'ingestionType' => 'rtmp'
                    ]
                ]);

            if (!$streamResponse->successful()) {
                throw ThirdPartyApiException::providerFailure(
                    'youtube',
                    $streamResponse->body(),
                    'STREAM_INIT_FAILED',
                    $streamResponse->status(),
                    $streamResponse->status() >= 500
                );
            }

            $streamId = $streamResponse['id'];
            $rtmpUrl = $streamResponse['cdn']['ingestionInfo']['ingestionAddress'] . '/' . $streamResponse['cdn']['ingestionInfo']['streamName'];
            Log::info("YouTube: Stream created", ['id' => $streamId]);

            // 3. Bind Broadcast to Stream
            Log::info("YouTube: Binding broadcast to stream", ['broadcastId' => $broadcastId, 'streamId' => $streamId]);
            $bindResponse = Http::withToken($token)
                ->timeout(30)
                ->retry(2, 50)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->post("https://www.googleapis.com/youtube/v3/liveBroadcasts/bind?id={$broadcastId}&part=id,contentDetails&streamId={$streamId}");

            if (!$bindResponse->successful()) {
                throw ThirdPartyApiException::providerFailure(
                    'youtube',
                    $bindResponse->body(),
                    'BIND_FAILED',
                    $bindResponse->status(),
                    $bindResponse->status() >= 500
                );
            }

            Log::info("YouTube: Broadcast fully initialized", ['broadcastId' => $broadcastId]);

            return [
                'success' => true,
                'data' => [
                    'id' => $broadcastId,
                    'broadcast_id' => $broadcastId,
                    'live_chat_id' => $broadcastResponse['snippet']['liveChatId'] ?? null,
                    'stream_url' => $rtmpUrl,
                    'share_url' => "https://youtu.be/{$broadcastId}"
                ]
            ];

        } catch (Exception $e) {
            Log::error("YouTube Live Error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function transitionBroadcast($broadcastId, $status)
    {
        try {
            $url = "https://www.googleapis.com/youtube/v3/liveBroadcasts/transition?broadcastStatus={$status}&id={$broadcastId}&part=id,status";

            $response = Http::withToken($this->accessToken)
                ->timeout(30)
                ->post($url);

            if ($response->successful()) {
                return $response->json();
            }

            throw new Exception("Failed to transition: " . $response->body());
        } catch (Exception $e) {
            Log::error("YouTube transition failed: " . $e->getMessage());
            throw $e;
        }
    }

    public function getLiveChatMessages($liveChatId, $pageToken = null)
    {
        try {
            $params = [
                'liveChatId' => $liveChatId,
                'part' => 'id,snippet,authorDetails'
            ];

            if ($pageToken) {
                $params['pageToken'] = $pageToken;
            }

            $response = Http::withToken($this->accessToken)
                ->timeout(10)
                ->get('https://www.googleapis.com/youtube/v3/liveChat/messages', $params);

            if ($response->successful()) {
                return $response->json();
            }

            throw new Exception("Failed to fetch chat: " . $response->body());
        } catch (Exception $e) {
            Log::error("YouTube chat fetch failed: " . $e->getMessage());
            return ['items' => [], 'pollingIntervalMillis' => 5000];
        }
    }

    public function sendLiveChatMessage($liveChatId, $message)
    {
        try {
            $response = Http::withToken($this->accessToken)
                ->timeout(10)
                ->post('https://www.googleapis.com/youtube/v3/liveChat/messages?part=snippet', [
                    'snippet' => [
                        'liveChatId' => $liveChatId,
                        'type' => 'textMessageEvent',
                        'textMessageDetails' => [
                            'messageText' => $message
                        ]
                    ]
                ]);

            if ($response->successful()) {
                return $response->json();
            }

            throw new Exception("Failed to send chat: " . $response->body());
        } catch (Exception $e) {
            Log::error("YouTube chat send failed: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Publish a video to YouTube
     * 
     * @param SocialAccount $account
     * @param string $videoPath Local path to video file
     * @param string $title Video title
     * @param string $description Video description
     * @param string $visibility 'public', 'private', or 'unlisted'
     * @param string|null $thumbnailPath Optional path to thumbnail image
     * @param bool $madeForKids Whether the video is made for kids
     * @param string $categoryId YouTube category ID
     * @return array
     */
    public function publishVideo(SocialAccount $account, $videoPath, $title, $description, $visibility = 'public', $thumbnailPath = null, $madeForKids = false, $categoryId = '22')
    {
        try {
            // Force PHP script to wait forever (or until job timeout) for this upload
            set_time_limit(0);

            $this->ensureValidToken($account);
            $token = $account->token;

            // Validate inputs
            if (strlen($title) > 100)
                $title = substr($title, 0, 97) . '...';
            if (strlen($description) > 5000)
                $description = substr($description, 0, 4997) . '...';

            $fileSize = filesize($videoPath);

            // =================================================================
            // STEP 1: Initiate Resumable Upload (Metadata)
            // =================================================================
            // FIX: Huge timeout (3600s = 1 hour) for metadata init too, to be safe.
            $response = Http::timeout(3600)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $token,
                    'X-Upload-Content-Length' => $fileSize,
                    'X-Upload-Content-Type' => 'video/mp4',
                    'Content-Type' => 'application/json; charset=UTF-8',
                ])->post('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status', [
                        'snippet' => [
                            'title' => $title,
                            'description' => $description,
                            'categoryId' => $categoryId,
                        ],
                        'status' => [
                            'privacyStatus' => $visibility,
                            'selfDeclaredMadeForKids' => $madeForKids,
                        ]
                    ]);

            if (!$response->successful()) {
                Log::error('YouTube Init Failed Body: ' . $response->body());
                throw new Exception('YouTube Init Failed: ' . $response->status() . ' - ' . $response->body());
            }

            $uploadUrl = $response->header('Location');
            if (empty($uploadUrl)) {
                throw new Exception('YouTube Init Failed: No Location header received.');
            }

            // =================================================================
            // STEP 2: Upload Video Binary (The Large File)
            // =================================================================
            $stream = fopen($videoPath, 'r');

            // FIX: Set huge timeout (7200s = 2 hours) so we wait until upload finishes
            $uploadResponse = Http::timeout(7200)
                ->withHeaders([
                    'Content-Length' => $fileSize,
                    'Content-Type' => 'video/mp4',
                ])->withBody($stream, 'video/mp4')->put($uploadUrl);

            if (is_resource($stream)) {
                fclose($stream);
            }

            if (!$uploadResponse->successful()) {
                throw new Exception('YouTube Binary Upload Failed: ' . $uploadResponse->status());
            }

            $videoId = $uploadResponse->json('id');
            $shareUrl = "https://youtu.be/{$videoId}";
            $watchUrl = "https://www.youtube.com/watch?v={$videoId}";

            // STEP 3: Set Thumbnail (Optional)
            if ($thumbnailPath && file_exists($thumbnailPath)) {
                $this->setThumbnail($account, $videoId, $thumbnailPath);
            }

            return [
                'success' => true,
                'data' => [
                    'id' => $videoId,
                    'url' => $watchUrl,
                    'share_url' => $shareUrl,
                    'publish_id' => $videoId,
                    'stats' => [
                        'view_count' => 0,
                        'like_count' => 0,
                        'comment_count' => 0,
                        'share_count' => 0,
                        'updated_at' => now()->toDateTimeString()
                    ]
                ]
            ];

        } catch (Exception $e) {
            Log::error('YouTube Publish Error: ' . $e->getMessage());
            return ['success' => false, 'error' => 'YouTube Error: ' . $e->getMessage()];
        }
    }

    /**
     * Delete a video from YouTube
     */
    public function deletePost(SocialAccount $account, $postId)
    {
        try {
            $this->ensureValidToken($account);
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
            ])->delete("https://www.googleapis.com/youtube/v3/videos", [
                        'id' => $postId
                    ]);

            if ($response->successful()) {
                return ['success' => true];
            }
            // 404 means it's already gone
            if ($response->status() === 404) {
                return ['success' => true, 'message' => 'Post already deleted'];
            }
            return ['success' => false, 'error' => $response->body()];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function setThumbnail(SocialAccount $account, $videoId, $imagePath)
    {
        // https://developers.google.com/youtube/v3/docs/thumbnails/set
        try {
            $imageContent = file_get_contents($imagePath);
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
                'Content-Type' => 'image/jpeg',
            ])->withBody($imageContent, 'image/jpeg')
                ->post("https://www.googleapis.com/upload/youtube/v3/thumbnails/set?videoId={$videoId}");

            if (!$response->successful()) {
                Log::warning("YouTube Thumbnail Failed for {$videoId}: " . $response->body());
            }
        } catch (Exception $e) {
            Log::warning("YouTube Thumbnail Exception for {$videoId}: " . $e->getMessage());
        }
    }

    /**
     * Get detailed video metadata
     */
    public function getVideoDetails(SocialAccount $account, $videoId)
    {
        $this->ensureValidToken($account);

        $response = Http::timeout(60)->withHeaders([
            'Authorization' => 'Bearer ' . $account->token,
        ])->get('https://www.googleapis.com/youtube/v3/videos', [
                    'part' => 'snippet,contentDetails,statistics',
                    'id' => $videoId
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
                'media_url' => null, // YouTube Does Not provide direct download URL via Official API
                'thumbnail_url' => $snippet['thumbnails']['maxres']['url'] ?? $snippet['thumbnails']['high']['url'] ?? $snippet['thumbnails']['medium']['url'] ?? '',
                'caption' => $snippet['title'],
                'description' => $snippet['description'],
                'permalink' => "https://www.youtube.com/watch?v=" . $item['id'],
                'timestamp' => $snippet['publishedAt'],
                'media_product_type' => 'VIDEO',
                'statistics' => $item['statistics'] ?? [],
                'duration' => $durationSeconds
            ]
        ];
    }

    /**
     * Parse ISO 8601 duration (e.g. PT1M5S) to seconds
     */
    protected function parseIso8601Duration($duration)
    {
        try {
            $interval = new \DateInterval($duration);
            return ($interval->h * 3600) + ($interval->i * 60) + $interval->s;
        } catch (Exception $e) {
            return 0;
        }
    }

    /**
     * Download Video from YouTube via yt-dlp (Future Provision)
     * 
     * @param string $videoId
     * @param string $savePath Absolute path to save the video
     * @return array
     */
    public function downloadVideo($videoIdOrUrl, $savePath)
    {
        // If it looks like a URL, use it directly. Otherwise treat as YouTube ID.
        $url = (filter_var($videoIdOrUrl, FILTER_VALIDATE_URL))
            ? $videoIdOrUrl
            : "https://www.youtube.com/watch?v=" . $videoIdOrUrl;

        // Detect OS and use appropriate binary
        $isWindows = PHP_OS_FAMILY === 'Windows';
        $binName = $isWindows ? 'yt-dlp.exe' : 'yt-dlp';
        $binPath = storage_path('app/bin/' . $binName);

        // 1. Check if yt-dlp exists
        if (!file_exists($binPath)) {
            Log::warning("YouTube Import: yt-dlp binary not found at {$binPath}.");
            return ['success' => false, 'error' => "YouTube download binary missing on server ({$binName})."];
        }

        // 2. Ensure executable on Linux/Mac
        if (!$isWindows && !is_executable($binPath)) {
            @chmod($binPath, 0755);
        }

        // 3. Detect JS Runtime (qjs) for Linux (CURRENTLY DISABLED due to infinite loop bug)
        $jsRuntimeArg = "";
        $qjsPath = storage_path('app/bin/qjs');
        if (!$isWindows && file_exists($qjsPath)) {
            if (!is_executable($qjsPath)) {
                @chmod($qjsPath, 0755);
            }
            // Temporarily disabled: qjs is hanging at 97% CPU trying to evaluate YouTube's heavily obfuscated JS.
            // yt-dlp will automatically fall back to its internal interpreter or NodeJS if available.
            // $jsRuntimeArg = " --js-runtime quickjs:" . escapeshellarg($qjsPath);
        }

        try {
            // Prevent PHP timeout
            set_time_limit(0);

            // 4. Execute yt-dlp download
            // Set custom TMPDIR to avoid "failed to map segment" errors on servers with noexec /tmp
            $tmpDir = storage_path('app/yt_dlp_temp');
            if (!file_exists($tmpDir)) {
                @mkdir($tmpDir, 0755, true);
            }

            $prefix = $isWindows ? '' : "export TMPDIR=" . escapeshellarg($tmpDir) . " && ";

            // Using 'best[ext=mp4][height<=720]' as primary choice to target the pre-muxed single file (fast) vs slow merge
            $command = sprintf(
                '%s%s%s -f "best[ext=mp4][height<=720]/best[ext=mp4]/best" --no-progress --no-warnings --force-ipv4 -o %s %s',
                $prefix,
                escapeshellarg($binPath),
                $jsRuntimeArg,
                escapeshellarg($savePath),
                escapeshellarg($url)
            );


            // Use shell_exec to capture output and errors more reliably
            $output = shell_exec($command . " 2>&1");


            // yt-dlp might append .mp4 even if we give a specific path without it
            $finalPath = $savePath;
            if (!file_exists($finalPath) && file_exists($savePath . ".mp4")) {
                $finalPath = $savePath . ".mp4";
            }

            $fileExists = file_exists($finalPath) && filesize($finalPath) > 0;

            if ($fileExists) {
                // If it was renamed with .mp4, move it back to the original predicted savePath if needed
                if ($finalPath !== $savePath) {
                    @rename($finalPath, $savePath);
                }
                return ['success' => true, 'path' => $savePath];
            }

            Log::error("YouTube Import Failed. FULL Output: " . $output);
            return ['success' => false, 'error' => 'yt-dlp failed to download video. Check server logs for full details.'];

        } catch (Exception $e) {
            Log::error("YouTube Import Exception: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Get detailed video metadata for multiple IDs
     */
    public function getVideosDetails(SocialAccount $account, array $videoIds)
    {
        if (empty($videoIds))
            return ['success' => true, 'data' => []];

        $this->ensureValidToken($account);

        $response = Http::timeout(60)->withHeaders([
            'Authorization' => 'Bearer ' . $account->token,
        ])->get('https://www.googleapis.com/youtube/v3/videos', [
                    'part' => 'snippet,contentDetails,statistics',
                    'id' => implode(',', $videoIds)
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

    /**
     * Get video stats
     */
    public function getVideoStats(SocialAccount $account, $videoId)
    {
        $res = $this->getVideoDetails($account, $videoId);
        if ($res['success']) {
            return ['success' => true, 'data' => $res['data']['statistics'] ?? []];
        }
        return $res;
    }

    public function getChannelStats(SocialAccount $account)
    {
        $this->ensureValidToken($account);

        $response = Http::timeout(60)->withHeaders([
            'Authorization' => 'Bearer ' . $account->token,
        ])->get('https://www.googleapis.com/youtube/v3/channels', [
                    'part' => 'statistics,contentDetails',
                    'mine' => 'true'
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

    /**
     * Get YouTube Channel demographics
     * Note: Full demographics require https://www.googleapis.com/auth/yt-analytics.readonly
     */
    public function getDemographics(SocialAccount $account)
    {
        // Basic stats are in getChannelStats. 
        // This is a placeholder for Analytics API integration.
        return $this->getChannelStats($account);
    }

    /**
     * List user's recent videos from their uploads playlist
     */
    public function listVideos(SocialAccount $account, $limit = 20)
    {
        try {
            $this->ensureValidToken($account);

            // 1. Get the 'uploads' playlist ID for the channel
            $channelRes = $this->getChannelStats($account);
            if (!$channelRes['success'])
                return $channelRes;

            $uploadsPlaylistId = $channelRes['data']['contentDetails']['relatedPlaylists']['uploads'] ?? null;
            if (!$uploadsPlaylistId) {
                return ['success' => false, 'error' => 'Could not find uploads playlist.'];
            }

            // 2. Fetch items from the uploads playlist
            $response = Http::timeout(60)->withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
            ])->get('https://www.googleapis.com/youtube/v3/playlistItems', [
                        'part' => 'snippet,contentDetails',
                        'playlistId' => $uploadsPlaylistId,
                        'maxResults' => $limit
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
                        'permalink' => "https://www.youtube.com/watch?v=" . $contentDetails['videoId']
                    ];
                }

                return ['success' => true, 'data' => $videos];
            }

            return ['success' => false, 'error' => $response->body()];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function ensureValidToken(SocialAccount $account, bool $force = false)
    {
        // Refresh if expires within 30 minutes or if forced
        $shouldRefresh = $force ||
            (!is_null($account->token_expires_at) && (
                $account->token_expires_at->isPast() ||
                $account->token_expires_at->copy()->subMinutes(30)->isPast()
            ));

        if ($shouldRefresh) {

            if (!$account->refresh_token || $account->refresh_token === 'INVALID_RECONNECT_REQUIRED') {
                Log::warning("YouTube: No valid refresh token available for account {$account->id}. Reconnect required.");
                $account->update(['is_active' => false]);
                throw new Exception("YouTube account needs reconnection. Please reconnect.");
            }
            try {
                $response = null;
                foreach ($this->resolveCredentialCandidates($account) as $credentials) {
                    $response = Http::timeout(15)->post('https://oauth2.googleapis.com/token', [
                        'client_id' => $credentials['client_id'],
                        'client_secret' => $credentials['client_secret'],
                        'refresh_token' => $account->refresh_token,
                        'grant_type' => 'refresh_token',
                    ]);

                    if ($response->successful()) {
                        break;
                    }
                }

                if ($response === null) {
                    throw new Exception('Google OAuth credentials are not configured.');
                }

                if ($response->successful()) {
                    $data = $response->json();
                    $account->update([
                        'token' => $data['access_token'],
                        'token_expires_at' => now()->addSeconds($data['expires_in']),
                    ]);
                    // Refresh token might not be returned again, so keep old one unless new one sent
                    if (isset($data['refresh_token'])) {
                        $account->update(['refresh_token' => $data['refresh_token']]);
                    }
                    Log::info("YouTube: Successfully refreshed token for account {$account->id}");
                } else {
                    $error = $response->json();
                    Log::error("YouTube: Token refresh failed for account {$account->id}", [
                        'error' => $error,
                        'status' => $response->status()
                    ]);

                    // Mark account as needing reconnection
                    $account->update(['is_active' => false]);

                    throw new Exception("YouTube Token Refresh Failed. Please Reconnect.");
                }
            } catch (Exception $e) {
                Log::error("YouTube: Token refresh exception for account {$account->id}: " . $e->getMessage());

                // Mark account as needing reconnection
                $account->update(['is_active' => false]);

                throw new Exception("YouTube Token Refresh Failed. Please Reconnect.");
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
                ->whereIn('provider', ['google', 'youtube'])
                ->first();
        }

        if (!$socialApp) {
            $socialApp = SocialApp::query()
                ->where('is_active', true)
                ->whereIn('provider', ['google', 'youtube'])
                ->orderByDesc('id')
                ->first();
        }

        $clientId = (string) ($socialApp->client_id ?? config('services.google.client_id', ''));
        $clientSecret = (string) ($socialApp->client_secret ?? config('services.google.client_secret', ''));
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
}
