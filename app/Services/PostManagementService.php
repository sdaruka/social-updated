<?php

namespace App\Services;

use App\Models\Post;
use Illuminate\Support\Facades\Log;
use App\Support\Observability\ObservabilityContext;
use App\Services\Social\YouTubeService;
use App\Services\Social\FacebookService;
use App\Services\Social\TikTokService;
use App\Jobs\PublishPostJob;

class PostManagementService
{
    protected $youTubeService;
    protected $tikTokService;
    protected $facebookService;

    public function __construct(
        YouTubeService $youTubeService,
        TikTokService $tikTokService,
        FacebookService $facebookService
    ) {
        $this->youTubeService = $youTubeService;
        $this->tikTokService = $tikTokService;
        $this->facebookService = $facebookService;
    }
    /**
     * Unified parser for engagement stats across all platforms/formats. village
     * @param array $data The platform-specific data from the results JSON. village
     * @return array Standardized stats: ['views', 'likes', 'comments', 'shares']
     */
    public function parseStats($data)
    {
        $s = [
            'views' => 0,
            'likes' => 0,
            'comments' => 0,
            'shares' => 0,
            'updated_at' => null
        ];

        if (!is_array($data))
            return $s;

        // 1. Locate the 'stats' block (Modern Format) or use root (Legacy/Tiktok)
        $statsBlock = $data['stats'] ?? $data;

        // 2. Map fields (supporting multiple naming conventions: viewCount, view_count, views)
        $s['views'] = (int) ($statsBlock['viewCount'] ?? $statsBlock['view_count'] ?? $statsBlock['views'] ?? $statsBlock['play_count'] ?? 0);
        $s['likes'] = (int) ($statsBlock['likeCount'] ?? $statsBlock['like_count'] ?? $statsBlock['likes'] ?? 0);
        $s['comments'] = (int) ($statsBlock['commentCount'] ?? $statsBlock['comment_count'] ?? $statsBlock['comments'] ?? 0);
        $s['shares'] = (int) ($statsBlock['shareCount'] ?? $statsBlock['share_count'] ?? $statsBlock['shares'] ?? 0);

        $s['updated_at'] = $statsBlock['updated_at'] ?? null;

        return $s;
    }

    public function retryPost(Post $post, $accountId = null)
    {
        // 1. Prepare clean state
        $data = ['status' => 'processing'];
        $results = $post->results ?? [];

        if ($accountId) {
            // --- Granular Retry ---
            Log::info("PostManagementService: Retrying Post {$post->id} for Account {$accountId}.", ObservabilityContext::context([
                'post_id' => $post->id,
                'account_id' => $accountId
            ]));

            $account = \App\Models\SocialAccount::find($accountId);
            if (!$account) {
                Log::error("Retry failed: Account {$accountId} not found.", ObservabilityContext::context(['account_id' => $accountId]));
                return;
            }

            // Clean up specific error for this account from the 'errors' array
            if (isset($results['errors']) && is_array($results['errors'])) {
                $accName = $account->name;
                $results['errors'] = array_values(array_filter($results['errors'], function ($e) use ($accName) {
                    return !str_contains($e, "({$accName})");
                }));

                // If no errors left, we can remove the key (optional, but cleaner)
                if (empty($results['errors']))
                    unset($results['errors']);

                $data['results'] = $results;
            }

            // Dispatch ONLY for this account
            PublishPostJob::dispatch($post, $account);

        } else {
            // --- Full Retry (FAILED Accounts only by default) ---
            Log::info("PostManagementService: Retrying Post {$post->id} across all failed accounts.", ObservabilityContext::context(['post_id' => $post->id]));

            // Clear ALL previous errors but keep track of successes to avoid double posting
            if (!empty($post->results)) {
                unset($results['errors']);     // Remove old error list
                unset($results['job_error']);  // Remove old system crash errors
                unset($results['failed_at']);
                $data['results'] = $results;
            }

            $platformAccounts = $post->platform_accounts ?? [];
            $accounts = \App\Models\SocialAccount::whereIn('id', $platformAccounts)->get();

            foreach ($accounts as $account) {
                // Check if this specific account already has a successful result
                $provider = $account->provider;
                $alreadyPublished = false;

                if (isset($results[$provider])) {
                    $res = $results[$provider];
                    // Handle both direct and accId-keyed results
                    if (isset($res[$account->id])) {
                        $res = $res[$account->id];
                    }

                    if (
                        is_array($res) && (
                            isset($res['id']) ||
                            isset($res['publish_id']) ||
                            isset($res['share_url']) ||
                            isset($res['permalink']) ||
                            isset($res['url'])
                        )
                    ) {
                        $alreadyPublished = true;
                    }
                }

                if (!$alreadyPublished) {
                    PublishPostJob::dispatch($post, $account);
                } else {
                    \Log::info("PostManagementService: Skipping already published account {$account->id} for Post {$post->id}");
                }
            }
        }

        // 3. Update Post
        $post->update($data);
    }

    public function cleanupRemotePosts(Post $post)
    {
        if (empty($post->results) || !is_array($post->results)) {
            return [];
        }

        // FIX: Use $post->user instead of Auth::user()
        // Use all accessible accounts to ensure we can cleanup shared assets too
        if (!$post->user)
            return [];
        $accounts = $post->user->allAccessibleSocialAccounts()->keyBy('id');

        $messages = [];

        $normalize = function ($data) {
            if (!is_array($data))
                return [];
            if (isset($data['id']) || isset($data['publish_id']))
                return [0 => $data];
            return $data;
        };

        foreach ($post->results as $provider => $data) {
            if (!is_array($data))
                continue;

            foreach ($normalize($data) as $accId => $res) {
                if (!is_array($res))
                    continue;

                $remoteId = $res['id'] ?? $res['publish_id'] ?? null;
                if (!$remoteId)
                    continue;

                $account = null;
                if ($accId && $accId !== 0)
                    $account = $accounts[$accId] ?? null;

                // FIX: Use $post->user
                if (!$account)
                    $account = $post->user->allAccessibleSocialAccounts()->where('provider', $provider)->first();

                if ($account) {
                    try {
                        $result = ['success' => false];

                        if ($provider === 'youtube') {
                            $result = $this->youTubeService->deletePost($account, $remoteId);
                        } elseif ($provider === 'facebook' || $provider === 'instagram') {
                            $result = $this->facebookService->deletePost($account, $remoteId);
                        } elseif ($provider === 'tiktok') {
                            $result = $this->tikTokService->deletePost($account, $remoteId);
                        }

                        if ($result['success']) {
                            if (!isset($result['message']))
                                $messages[] = "Removed from " . ucfirst($provider) . ".";
                        }
                    } catch (\Exception $e) {
                        Log::warning("Exception deleting remote post {$provider}: " . $e->getMessage());
                    }
                }
            }
        }
        return $messages;
    }

    public function refreshPostStats(Post $post)
    {
        // FIX: Ensure user exists before trying to fetch their accounts
        if (!$post->user) {
            Log::warning("Skipping stats refresh for Post {$post->id}: User not found.");
            return false;
        }

        $results = $post->results ?? [];
        $updated = false;

        $normalize = function ($data) {
            if (!is_array($data))
                return [];
            if (isset($data['id']) || isset($data['publish_id']))
                return [0 => $data];
            return $data;
        };

        // 1. Refresh Platform Stats
        if ($this->refreshTikTok($post, $results, $normalize))
            $updated = true;
        if ($this->refreshYouTube($post, $results, $normalize))
            $updated = true;
        if ($this->refreshFacebook($post, $results, $normalize))
            $updated = true;
        if ($this->refreshInstagram($post, $results, $normalize))
            $updated = true;

        // Always ensure status is synchronized with available results
        if ($post->status !== 'published') {
            $hasSuccessfulResult = false;
            foreach ($results as $platform => $data) {
                if (!in_array($platform, ['facebook', 'instagram', 'youtube', 'tiktok']))
                    continue;

                if (is_array($data)) {
                    foreach ($data as $accId => $res) {
                        if (
                            is_array($res) && (
                                isset($res['id']) ||
                                isset($res['publicly_available_post_id']) ||
                                isset($res['publish_id']) ||
                                isset($res['share_url'])
                            )
                        ) {
                            $hasSuccessfulResult = true;
                            break 2;
                        }
                    }
                }
            }

            if ($hasSuccessfulResult) {
                $post->status = 'published';
                $post->save();
                \Log::info("Post {$post->id} status forced to 'published' via stats check.");
                $updated = true;
            }
        }

        if ($updated) {
            $post->results = $results;
            $post->save();

            // Invalidate Analytics Cache for this user
            try {
                if ($post->user_id) {
                    \Illuminate\Support\Facades\Cache::tags(["user_{$post->user_id}_analytics"])->flush();
                }
            } catch (\Exception $e) {
                // Ignore cache flush errors to prevent breaking the flow
            }

            return true;
        }

        return false;
    }
    private function refreshTikTok(Post $post, array &$results, callable $normalize): bool
    {
        $updated = false;
        try {
            if (in_array('tiktok', $post->platforms)) {
                // Identify which accounts we need to check
                $tiktokAccountIds = \App\Models\SocialAccount::whereIn('id', $post->platform_accounts ?? [])
                    ->where('provider', 'tiktok')
                    ->pluck('id')
                    ->toArray();

                foreach ($tiktokAccountIds as $accId) {
                    $accIdStr = (string) $accId;

                    // Get existing data or initialize
                    if (isset($results['tiktok'][$accIdStr])) {
                        $data = $results['tiktok'][$accIdStr];
                    } elseif (isset($results['tiktok']) && !is_array(reset($results['tiktok']))) {
                        // Handle legacy flat structure
                        $data = $results['tiktok'];
                    } else {
                        $data = [];
                    }

                    $publishId = $data['publish_id'] ?? $data['data']['publish_id'] ?? null;
                    $videoId = $data['publicly_available_post_id'] ?? $data['publicaly_available_post_id'] ?? null;
                    if (is_array($videoId))
                        $videoId = $videoId[0] ?? null;

                    $account = \App\Models\SocialAccount::find($accId);
                    if (!$account)
                        continue;

                    // Proactive Recovery
                    if (!$videoId) {
                        $recoveredId = null;

                        // Path A: Check by Publish ID
                        if ($publishId) {
                            $statusResponse = $this->tikTokService->checkPublishStatus($account, $publishId);
                            if ($statusResponse['success']) {
                                $recoveredId = data_get($statusResponse, 'data.data.publicly_available_post_id');
                                if (!$recoveredId)
                                    $recoveredId = data_get($statusResponse, 'data.data.publicaly_available_post_id');
                                if (is_array($recoveredId))
                                    $recoveredId = $recoveredId[0] ?? null;
                            }
                        }

                        // Path B: Title matching
                        if (!$recoveredId) {
                            $listResponse = $this->tikTokService->listVideos($account, 20);
                            if ($listResponse['success'] && !empty($listResponse['data'])) {
                                // Get target title
                                $postTitle = $post->title;
                                if (is_array($postTitle)) {
                                    $postTitle = $post->versions['tiktok']['title'] ?? $post->title['title'] ?? $post->content['content'] ?? null;
                                } else {
                                    $postTitle = $post->title ?? $post->content;
                                }

                                foreach ($listResponse['data'] as $video) {
                                    $vTitle = $video['title'] ?? '';
                                    $titleMatch = $postTitle && (stripos($vTitle, $postTitle) !== false || stripos($postTitle, $vTitle) !== false);

                                    $publishTime = ($post->scheduled_at ?? $post->created_at)->timestamp;
                                    $vCreateTime = $video['create_time'] ?? 0;
                                    $timeMatch = abs($vCreateTime - $publishTime) < 43200;

                                    if ($timeMatch && ($titleMatch || empty($postTitle))) {
                                        $recoveredId = $video['id'];
                                        break;
                                    }
                                }
                            }
                        }

                        if ($recoveredId) {
                            $videoId = $recoveredId;
                            $data['publicly_available_post_id'] = $videoId;
                            $updated = true;
                            $post->status = 'published';
                        }
                    }

                    // Process Stats
                    if ($videoId && is_numeric($videoId)) {
                        $response = $this->tikTokService->getVideoStats($account, ['video_ids' => [(string) $videoId]]);
                        if ($response['success'] && !empty($response['data'])) {
                            $videoData = $response['data'][0];

                            $rawStats = $videoData['statistics'] ?? $videoData;
                            $viewCount = $videoData['view_count'] ?? $rawStats['view_count'] ?? $videoData['play_count'] ?? $rawStats['play_count'] ?? 0;
                            $likeCount = $videoData['like_count'] ?? $rawStats['like_count'] ?? $videoData['digg_count'] ?? $rawStats['digg_count'] ?? 0;
                            $commentCount = $videoData['comment_count'] ?? $rawStats['comment_count'] ?? 0;
                            $shareCount = $videoData['share_count'] ?? $rawStats['share_count'] ?? 0;

                            $stats = [
                                'view_count' => (int) $viewCount,
                                'like_count' => (int) $likeCount,
                                'comment_count' => (int) $commentCount,
                                'share_count' => (int) $shareCount,
                                'updated_at' => now()->toDateTimeString()
                            ];

                            $data['stats'] = $stats;
                            if (!empty($videoData['share_url']))
                                $data['share_url'] = $videoData['share_url'];
                            $updated = true;
                        }
                    }

                    if (!isset($results['tiktok']) || !is_array($results['tiktok'])) {
                        $results['tiktok'] = [];
                    }
                    $results['tiktok'][$accIdStr] = $data;
                }
            }
        } catch (\Exception $e) {
            Log::error("TikTok Refresh Exception for post {$post->id}: " . $e->getMessage());
        }
        return $updated;
    }

    private function refreshYouTube(Post $post, array &$results, callable $normalize): bool
    {
        $updated = false;
        try {
            if (in_array('youtube', $post->platforms) && isset($results['youtube'])) {
                foreach ($normalize($results['youtube']) as $accId => $data) {
                    $videoId = $data['id'] ?? null;
                    if ($videoId) {
                        $account = ($accId && $accId !== 0)
                            ? \App\Models\SocialAccount::find($accId)
                            : $post->user->socialAccounts()->where('provider', 'youtube')->first();

                        if ($account) {
                            $response = $this->youTubeService->getVideoStats($account, $videoId);
                            if ($response['success']) {
                                $stats = $response['data'];
                                $newStats = [
                                    'view_count' => $stats['viewCount'] ?? 0,
                                    'like_count' => $stats['likeCount'] ?? 0,
                                    'comment_count' => $stats['commentCount'] ?? 0,
                                    'share_count' => 0,
                                    'updated_at' => now()->toDateTimeString()
                                ];

                                if ($accId && $accId !== 0) {
                                    $results['youtube'][$accId]['stats'] = $newStats;
                                } else {
                                    $results['youtube']['stats'] = $newStats;
                                }
                                $updated = true;
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            Log::error("YouTube Refresh Exception for post {$post->id}: " . $e->getMessage());
        }
        return $updated;
    }

    private function refreshFacebook(Post $post, array &$results, callable $normalize): bool
    {
        $updated = false;
        try {
            if (isset($results['facebook'])) {
                foreach ($normalize($results['facebook']) as $accId => $data) {
                    if (!isset($data['id']))
                        continue;
                    $postId = $data['id'];

                    $account = ($accId && $accId !== 0)
                        ? \App\Models\SocialAccount::find($accId)
                        : $post->user->socialAccounts()->where('provider', 'facebook')->first();

                    if ($account) {
                        $response = $this->facebookService->getPostStats($account, $postId);
                        if ($response['success']) {
                            $stats = $response['data'];
                            $stats['updated_at'] = now()->toDateTimeString();

                            if ($accId && $accId !== 0) {
                                $results['facebook'][$accId]['stats'] = $stats;
                                if (!empty($stats['url']))
                                    $results['facebook'][$accId]['url'] = $stats['url'];
                            } else {
                                $results['facebook']['stats'] = $stats;
                                if (!empty($stats['url']))
                                    $results['facebook']['url'] = $stats['url'];
                            }
                            $updated = true;
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            Log::error("Facebook Refresh Exception for post {$post->id}: " . $e->getMessage());
        }
        return $updated;
    }

    private function refreshInstagram(Post $post, array &$results, callable $normalize): bool
    {
        $updated = false;
        try {
            if (isset($results['instagram'])) {
                foreach ($normalize($results['instagram']) as $accId => $data) {
                    if (!isset($data['id']))
                        continue;
                    $mediaId = $data['id'];

                    $account = ($accId && $accId !== 0)
                        ? \App\Models\SocialAccount::find($accId)
                        : $post->user->socialAccounts()->where('provider', 'instagram')->first();

                    if ($account) {
                        $response = $this->facebookService->getInstagramStats($account, $mediaId);
                        if ($response['success']) {
                            $stats = $response['data'];
                            $stats['updated_at'] = now()->toDateTimeString();

                            if ($accId && $accId !== 0) {
                                $results['instagram'][$accId]['stats'] = $stats;
                            } else {
                                $results['instagram']['stats'] = $stats;
                            }
                            $updated = true;
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            Log::error("Instagram Refresh Exception for post {$post->id}: " . $e->getMessage());
        }
        return $updated;
    }
}
