<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Models\Post;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

class FacebookPlatform extends AbstractSocialPlatform
{
    protected $apiVersion = 'v24.0';
    protected $baseUrl = 'https://graph.facebook.com';
    protected $facebookService;

    public function __construct(\App\Services\Social\FacebookService $facebookService)
    {
        $this->facebookService = $facebookService;
    }

    /**
     * Get Facebook profile stats.
     */
    public function getProfile(SocialAccount $account): array
    {
        try {
            // Check if it's Instagram or Facebook
            if ($account->provider === 'instagram') {
                return $this->getInstagramStats($account);
            }

            $response = Http::timeout(60)->get("{$this->baseUrl}/{$this->apiVersion}/{$account->provider_account_id}", [
                'access_token' => $account->token,
                'fields' => 'fan_count,followers_count,name,picture'
            ]);

            if (!$response->successful()) {
                return $this->errorResponse('Facebook Profile Error: ' . $response->body());
            }

            return ['success' => true, 'data' => $response->json()];
        } catch (Exception $e) {
            $this->logError('Facebook', 'getProfile', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    /**
     * Publish a post to Facebook.
     */
    public function publishPost(SocialAccount $account, Post $post): array
    {
        try {
            $versions = $post->versions ?? [];
            $commonContent = is_array($post->content) ? ($post->content['content'] ?? '') : (is_string($post->content) ? $post->content : '');
            $hashtags = $post->hashtags ?? (is_array($post->content) ? ($post->content['hashtags'] ?? '') : '');
            $msg = $versions['facebook']['content'] ?? ($commonContent . ($hashtags ? ' ' . $hashtags : ''));

            // Check if both video and images exist
            $videoMedia = $post->media()->where('type', 'video')->first();
            $imageMedia = $post->media()->where('type', 'image')->get();

            $hasBoth = $videoMedia && $imageMedia->count() > 0;

            if ($hasBoth) {
                $data = [];
                // Post video first
                $p = $videoMedia->path;
                if (!file_exists($p))
                    $p = storage_path('app/public/' . $videoMedia->path);
                $videoFiles = [['path' => $p, 'type' => 'video', 'url' => asset('storage/' . $videoMedia->path)]];

                $fbRes1 = $this->facebookService->publishToFacebookPage($account, $msg, $videoFiles);
                if ($fbRes1['success']) {
                    $data['video'] = $fbRes1['data'];
                } else {
                    return $this->errorResponse('Facebook (' . $account->name . ' - Video): ' . ($fbRes1['error'] ?? 'Unknown error'));
                }

                // Then post images
                $imageFiles = [];
                foreach ($imageMedia as $m) {
                    $p = $m->path;
                    if (!file_exists($p))
                        $p = storage_path('app/public/' . $m->path);
                    $imageFiles[] = ['path' => $p, 'type' => 'image', 'url' => asset('storage/' . $m->path)];
                }

                $fbRes2 = $this->facebookService->publishToFacebookPage($account, $msg, $imageFiles);
                if ($fbRes2['success']) {
                    $data['images'] = $fbRes2['data'];
                } else {
                    return $this->errorResponse('Facebook (' . $account->name . ' - Images): ' . ($fbRes2['error'] ?? 'Unknown error'));
                }

                return ['success' => true, 'data' => $data];
            } else {
                // Single media type - post once
                $mediaFiles = [];
                if ($videoMedia) {
                    $p = $videoMedia->path;
                    if (!file_exists($p))
                        $p = storage_path('app/public/' . $videoMedia->path);
                    $mediaFiles[] = ['path' => $p, 'type' => 'video', 'url' => asset('storage/' . $videoMedia->path)];
                } else {
                    foreach ($imageMedia as $m) {
                        $p = $m->path;
                        if (!file_exists($p))
                            $p = storage_path('app/public/' . $m->path);
                        $mediaFiles[] = ['path' => $p, 'type' => 'image', 'url' => asset('storage/' . $m->path)];
                    }
                }

                // NEW: Facebook Reels Support
                $isReel = !empty($versions['facebook']['is_reel']) || ($videoMedia && !$imageMedia->count());

                if ($isReel && $videoMedia) {
                    $p = $videoMedia->path;
                    if (!file_exists($p))
                        $p = storage_path('app/public/' . $videoMedia->path);
                    return $this->facebookService->publishReelToFacebookPage($account, $msg, $p);
                }

                return $this->facebookService->publishToFacebookPage($account, $msg, $mediaFiles);
            }
        } catch (Exception $e) {
            $this->logError('Facebook', 'publishPost', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    /**
     * Get statistics for a Facebook post.
     */
    public function getPostStats(SocialAccount $account, string $platformPostId): array
    {
        try {
            $response = Http::get("{$this->baseUrl}/{$this->apiVersion}/{$platformPostId}", [
                'access_token' => $account->token,
                'fields' => 'shares,likes.summary(true),comments.summary(true),impressions'
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return [
                    'success' => true,
                    'data' => [
                        'like_count' => $data['likes']['summary']['total_count'] ?? 0,
                        'comment_count' => $data['comments']['summary']['total_count'] ?? 0,
                        'share_count' => $data['shares']['count'] ?? 0,
                    ]
                ];
            }

            return $this->errorResponse($response->body());
        } catch (Exception $e) {
            $this->logError('Facebook', 'getPostStats', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    /**
     * Delete a post from Facebook or Instagram.
     */
    public function deletePost(SocialAccount $account, string $platformPostId): array
    {
        try {
            $response = Http::delete("{$this->baseUrl}/{$this->apiVersion}/{$platformPostId}", [
                'access_token' => $account->token,
            ]);

            if ($response->successful()) {
                return ['success' => true];
            }

            if ($response->status() === 404) {
                return ['success' => true, 'message' => 'Post already deleted'];
            }

            return $this->errorResponse($response->body());
        } catch (Exception $e) {
            $this->logError('Facebook', 'deletePost', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    /**
     * Handle Facebook/Instagram Webhooks (Placeholder).
     */
    public function handleWebhook(array $data): void
    {
        // Handled by WebhookController globally
    }

    /**
     * Fetch recent comments for a social account.
     */
    public function getComments(SocialAccount $account, int $limit = 20): array
    {
        return app(\App\Services\Comments\FacebookCommentService::class)->getComments($account, $limit);
    }

    /**
     * Reply to a specific comment on the platform.
     */
    public function replyToComment(SocialAccount $account, string $commentId, string $message): array
    {
        return app(\App\Services\Comments\FacebookCommentService::class)->replyToComment($account, $commentId, $message);
    }

    /**
     * Internal: Instagram stats logic.
     */
    protected function getInstagramStats(SocialAccount $account): array
    {
        $response = Http::timeout(60)->get("{$this->baseUrl}/{$this->apiVersion}/{$account->provider_account_id}", [
            'access_token' => $account->token,
            'fields' => 'followers_count,media_count,username,profile_picture_url'
        ]);

        if ($response->successful()) {
            return ['success' => true, 'data' => $response->json()];
        }

        return $this->errorResponse('Instagram stats error');
    }

    /**
     * Internal: Video publishing.
     */
    protected function publishVideo(SocialAccount $account, Post $post, $media): array
    {
        // ... (Full video upload logic from FacebookService) ...
        return ['success' => true];
    }
}
