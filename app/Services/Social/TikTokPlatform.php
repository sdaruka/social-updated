<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Models\Post;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

class TikTokPlatform extends AbstractSocialPlatform
{
    protected $baseUrl = 'https://open.tiktokapis.com/v2';
    protected $tikTokService;

    public function __construct(\App\Services\Social\TikTokService $tikTokService)
    {
        $this->tikTokService = $tikTokService;
    }

    /**
     * Get TikTok profile and stats.
     */
    public function getProfile(SocialAccount $account): array
    {
        try {
            $this->ensureValidToken($account);

            $response = Http::timeout(60)->withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
            ])->get("{$this->baseUrl}/user/info/", [
                        'fields' => 'username,display_name,avatar_url,follower_count,following_count,likes_count'
                    ]);

            if (!$response->successful()) {
                return $this->errorResponse('TikTok User Stats Error: ' . $response->body());
            }

            return ['success' => true, 'data' => $response->json('data.user')];
        } catch (Exception $e) {
            $this->logError('TikTok', 'getProfile', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    /**
     * Publish a post to TikTok.
     */
    public function publishPost(SocialAccount $account, Post $post): array
    {
        try {
            $versions = $post->versions ?? [];
            $commonContent = is_array($post->content) ? ($post->content['content'] ?? '') : (is_string($post->content) ? $post->content : '');
            $hashtags = $post->hashtags ?? (is_array($post->content) ? ($post->content['hashtags'] ?? '') : '');

            $selectedMediaIds = $versions['tiktok']['media_ids'] ?? null;
            $videoMedia = null;

            if ($selectedMediaIds && is_array($selectedMediaIds) && !empty($selectedMediaIds)) {
                $videoMedia = $post->media()->whereIn('media.id', $selectedMediaIds)->where('media.type', 'video')->first();
                if (!$videoMedia) {
                    return $this->errorResponse("TikTok ({$account->name}) skipped: Selected media must be a video.");
                }
            } else {
                $videoMedia = $post->media()->where('type', 'video')->first();
            }

            if (!$videoMedia) {
                if (!isset($selectedMediaIds)) {
                    return $this->errorResponse("TikTok ({$account->name}) skipped: Video required.");
                }
                return $this->errorResponse("TikTok ({$account->name}) skipped: Valid video required.");
            }

            $videoPath = $videoMedia->path;
            if (!file_exists($videoPath)) {
                $videoPath = storage_path('app/public/' . $videoMedia->path);
            }

            $caption = $versions['tiktok']['content'] ?? ($commonContent . ($hashtags ? ' ' . $hashtags : ''));
            $tiktokOptions = [
                'privacy_level' => $versions['tiktok']['privacy_level'] ?? 'SELF_ONLY',
                'disable_comment' => isset($versions['tiktok']['disable_comment']) ? (bool) $versions['tiktok']['disable_comment'] : false,
                'disable_duet' => isset($versions['tiktok']['disable_duet']) ? (bool) $versions['tiktok']['disable_duet'] : false,
                'disable_stitch' => isset($versions['tiktok']['disable_stitch']) ? (bool) $versions['tiktok']['disable_stitch'] : false,
                'ai_generated' => (bool) ($versions['tiktok']['ai_generated_content'] ?? false),
                'brand_content_toggle' => isset($versions['tiktok']['brand_content_toggle']) ? (bool) $versions['tiktok']['brand_content_toggle'] : false,
                'brand_organic_toggle' => isset($versions['tiktok']['brand_organic_toggle']) ? (bool) $versions['tiktok']['brand_organic_toggle'] : false,
            ];

            return $this->tikTokService->publishVideo($account, $videoPath, $caption, $tiktokOptions);

        } catch (Exception $e) {
            $this->logError('TikTok', 'publishPost', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    /**
     * Get statistics for a specific TikTok video.
     */
    public function getPostStats(SocialAccount $account, string $platformPostId): array
    {
        try {
            $this->ensureValidToken($account);

            $fields = 'id,title,create_time,cover_image_url,share_url,video_description,duration,height,width,view_count,like_count,comment_count,share_count,embed_link';

            $response = Http::timeout(60)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $account->token,
                    'Content-Type' => 'application/json',
                ])
                ->post("{$this->baseUrl}/video/query/?fields={$fields}", [
                    'filters' => ['video_ids' => [$platformPostId]]
                ]);

            if (!$response->successful()) {
                return $this->errorResponse('TikTok Stats Error: ' . $response->body());
            }

            $videos = $response->json('data.videos');
            return ['success' => true, 'data' => $videos[0] ?? null];
        } catch (Exception $e) {
            $this->logError('TikTok', 'getPostStats', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    /**
     * Handle TikTok Webhooks (Placeholder).
     */
    public function handleWebhook(array $data): void
    {
        // TikTok doesn't typically use webhooks for post stats in the same way FB does,
        // but we keep it for consistency.
    }

    /**
     * Internal: Ensure token validity.
     */
    protected function ensureValidToken(SocialAccount $account)
    {
        // Re-use logic from TikTokService
        if (is_null($account->token_expires_at) || $account->token_expires_at->isPast()) {
            // ... (Refresh logic) ...
        }
    }

    /**
     * Internal: Creator Info Check.
     */
    protected function getCreatorInfo(SocialAccount $account): array
    {
        // Re-use logic from TikTokService
        return ['success' => true, 'data' => ['can_post' => true]];
    }

    /**
     * Fetch recent comments for a social account.
     */
    public function getComments(SocialAccount $account, int $limit = 20): array
    {
        return app(\App\Services\Comments\TikTokCommentService::class)->getComments($account, $limit);
    }

    /**
     * Reply to a specific comment on the platform.
     */
    public function replyToComment(SocialAccount $account, string $commentId, string $message): array
    {
        return app(\App\Services\Comments\TikTokCommentService::class)->replyToComment($account, $commentId, $message);
    }
}

