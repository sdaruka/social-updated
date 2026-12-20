<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Models\Post;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

class YouTubePlatform extends AbstractSocialPlatform
{
    protected $baseUrl = 'https://www.googleapis.com/youtube/v3';
    protected $youTubeService;

    public function __construct(\App\Services\Social\YouTubeService $youTubeService)
    {
        $this->youTubeService = $youTubeService;
    }

    /**
     * Get YouTube channel profile and stats.
     */
    public function getProfile(SocialAccount $account): array
    {
        try {
            $this->ensureValidToken($account);

            $response = Http::timeout(60)->withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
            ])->get("{$this->baseUrl}/channels", [
                        'part' => 'statistics,snippet',
                        'mine' => 'true'
                    ]);

            if (!$response->successful()) {
                return $this->errorResponse('YouTube Channel Stats Error: ' . $response->body());
            }

            $items = $response->json('items');
            return ['success' => true, 'data' => $items[0] ?? null];
        } catch (Exception $e) {
            $this->logError('YouTube', 'getProfile', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    /**
     * Publish a post to YouTube (VOD/Short).
     */
    public function publishPost(SocialAccount $account, Post $post): array
    {
        try {
            $versions = $post->versions ?? [];
            $commonTitle = $post->title;
            $commonContent = is_array($post->content) ? ($post->content['content'] ?? '') : (is_string($post->content) ? $post->content : '');
            $hashtags = $post->hashtags ?? (is_array($post->content) ? ($post->content['hashtags'] ?? '') : '');

            $selectedMediaIds = $versions['youtube']['media_ids'] ?? null;
            $videoMedia = null;

            if ($selectedMediaIds && is_array($selectedMediaIds) && !empty($selectedMediaIds)) {
                $videoMedia = $post->media()->whereIn('media.id', $selectedMediaIds)->where('media.type', 'video')->first();
                if (!$videoMedia) {
                    return $this->errorResponse("YouTube ({$account->name}) skipped: Selected media must be a video.");
                }
            } else {
                $videoMedia = $post->media()->where('type', 'video')->first();
            }

            if (!$videoMedia) {
                if (!isset($selectedMediaIds)) {
                    return $this->errorResponse("YouTube ({$account->name}) skipped: Video required.");
                }
                return $this->errorResponse("YouTube ({$account->name}) skipped: Valid video required.");
            }

            $videoPath = $videoMedia->path;
            if (!file_exists($videoPath)) {
                $videoPath = storage_path('app/public/' . $videoMedia->path);
            }

            $title = $versions['youtube']['title'] ?? $commonTitle;
            $desc = $versions['youtube']['description'] ?? ($commonContent . ($hashtags ? ' ' . $hashtags : ''));
            $vis = $versions['youtube']['visibility'] ?? 'public';
            $mfk = (bool) ($versions['youtube']['made_for_kids'] ?? false);
            $catId = $versions['youtube']['category_id'] ?? '22';

            $thumbPath = null;
            if (isset($versions['youtube']['thumbnail_id'])) {
                $thumbMedia = \App\Models\Media::find($versions['youtube']['thumbnail_id']);
                if ($thumbMedia) {
                    $thumbPath = $thumbMedia->path;
                    if (!file_exists($thumbPath)) {
                        $thumbPath = storage_path('app/public/' . $thumbPath);
                    }
                }
            }

            return $this->youTubeService->publishVideo($account, $videoPath, $title, $desc, $vis, $thumbPath, $mfk, $catId);

        } catch (Exception $e) {
            $this->logError('YouTube', 'publishPost', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    /**
     * Get statistics for a specific YouTube video.
     */
    public function getPostStats(SocialAccount $account, string $platformPostId): array
    {
        try {
            $this->ensureValidToken($account);

            $response = Http::timeout(60)->withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
            ])->get("{$this->baseUrl}/videos", [
                        'part' => 'statistics',
                        'id' => $platformPostId
                    ]);

            if ($response->successful()) {
                $items = $response->json('items');
                if (!empty($items)) {
                    $stats = $items[0]['statistics'];
                    return [
                        'success' => true,
                        'data' => [
                            'view_count' => $stats['viewCount'] ?? 0,
                            'like_count' => $stats['likeCount'] ?? 0,
                            'comment_count' => $stats['commentCount'] ?? 0,
                        ]
                    ];
                }
            }

            return $this->errorResponse('YouTube video not found');
        } catch (Exception $e) {
            $this->logError('YouTube', 'getPostStats', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    /**
     * Delete a video from YouTube.
     */
    public function deletePost(SocialAccount $account, string $platformPostId): array
    {
        try {
            $this->ensureValidToken($account);
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
            ])->delete("https://www.googleapis.com/youtube/v3/videos", [
                        'id' => $platformPostId
                    ]);

            if ($response->successful()) {
                return ['success' => true];
            }

            if ($response->status() === 404) {
                return ['success' => true, 'message' => 'Post already deleted'];
            }

            return $this->errorResponse($response->body());
        } catch (Exception $e) {
            $this->logError('YouTube', 'deletePost', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    /**
     * Handle YouTube Webhooks (Placeholder).
     */
    public function handleWebhook(array $data): void
    {
        // YouTube uses PubSubHubbub for some things, but usually we poll.
    }

    /**
     * Fetch recent comments for a social account.
     */
    public function getComments(SocialAccount $account, int $limit = 20): array
    {
        return app(\App\Services\Comments\YouTubeCommentService::class)->getComments($account, $limit);
    }

    /**
     * Reply to a specific comment on the platform.
     */
    public function replyToComment(SocialAccount $account, string $commentId, string $message): array
    {
        return app(\App\Services\Comments\YouTubeCommentService::class)->replyToComment($account, $commentId, $message);
    }

    /**
     * Internal: Ensure token validity.
     */
    protected function ensureValidToken(SocialAccount $account)
    {
        // ... (Refresh logic from YouTubeService) ...
    }
}

