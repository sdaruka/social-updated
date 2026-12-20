<?php

namespace App\Services\Comments;

use App\Services\Social\TikTokService;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

class TikTokCommentService extends TikTokService
{
    /**
     * Fetch latest comments for the TikTok account.
     * Iterates through latest videos.
     * 
     * @param SocialAccount $account
     * @return array
     */
    public function getComments(SocialAccount $account, $limit = 20)
    {
        try {
            $this->ensureValidToken($account);

            // 1. Get List of Recent Videos (TikTok API v2 limit is 20, but we can pass our own limit)
            $videosResponse = $this->listVideos($account, $limit);

            if (!$videosResponse['success']) {
                throw new Exception("TikTok listVideos failed: " . ($videosResponse['error'] ?? 'Unknown'));
            }

            $videos = $videosResponse['data'] ?? [];
            $allComments = [];
            $errors = [];

            foreach ($videos as $video) {
                $videoId = $video['id'];

                // 2. Fetch Comments for each video
                // POST /v2/video/comment/list/
                $response = Http::timeout(60)->withHeaders([
                    'Authorization' => 'Bearer ' . $account->token,
                    'Content-Type' => 'application/json',
                ])->post('https://open.tiktokapis.com/v2/video/comment/list/', [
                            'video_id' => $videoId,
                            'max_count' => 10
                        ]);

                if ($response->successful()) {
                    $json = $response->json();
                    $items = $json['data']['comments'] ?? []; // Adjust based on actual structure

                    foreach ($items as $item) {
                        $allComments[] = [
                            'external_id' => $item['id'],
                            'external_post_id' => $videoId,
                            'external_post_title' => $video['title'] ?? 'TikTok Video',
                            'external_post_thumbnail' => $video['thumbnail_url'] ?? $video['cover_image_url'] ?? '',
                            'external_post_url' => $video['permalink'] ?? "https://www.tiktok.com/@user/video/{$videoId}",
                            'social_account_id' => $account->id,
                            'author_name' => $item['user']['display_name'] ?? 'TikTok User',
                            'author_avatar' => $item['user']['avatar_url'] ?? null,
                            'content' => $item['text'],
                            'platform' => 'tiktok',
                            'published_at' => $item['create_time'],
                            'parent_id' => null,
                            'parent_external_id' => null
                        ];
                    }
                } else {
                    $errorMessage = $this->sanitizeErrorMessage(
                        $response->json('error.message')
                        ?? $response->json('error.code')
                        ?? $response->body()
                    );
                    $status = $response->status();

                    // Log::warning("TikTok comment list failed for video {$videoId}", [
                    //     'status' => $status,
                    //     'error' => $errorMessage,
                    // ]);

                    if ($status === 404) {
                        return [
                            'success' => false,
                            'error' => 'TikTok comments API is not available for this app/token (404). TikTok only exposes comment listing via the Research API.',
                        ];
                    }

                    $errors[] = "TikTok comment list failed for video {$videoId}: {$errorMessage}";
                }
            }

            if (empty($allComments) && !empty($errors)) {
                return ['success' => false, 'error' => $errors[0]];
            }

            return [
                'success' => true,
                'data' => $allComments,
                'warnings' => $errors,
            ];

        } catch (Exception $e) {
            Log::error("TikTokCommentService Error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function replyToComment(SocialAccount $account, string $commentId, string $message): array
    {
        return $this->reply($account, $commentId, $message);
    }

    public function reply(SocialAccount $account, $parentId, $text)
    {
        try {
            $this->ensureValidToken($account);

            // TikTok official documentation for API v2 does not explicitly list a reply endpoint.
            // This is a placeholder or legacy attempt.
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
                'Content-Type' => 'application/json',
            ])->post('https://open.tiktokapis.com/v2/comment/reply/', [
                        'comment_id' => $parentId,
                        'text' => $text
                    ]);

            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json()];
            }

            $error = $response->body();
            Log::warning("TikTok Reply Error: " . $error);

            return [
                'success' => false,
                'error' => "TikTok API rejection. Note: TikTok might not support programmatic replies via API v2 yet."
            ];

        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    private function sanitizeErrorMessage(string $message): string
    {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return 'Unknown TikTok API error.';
        }

        if (stripos($trimmed, '<!doctype') !== false || stripos($trimmed, '<html') !== false) {
            return 'TikTok API returned an HTML error page.';
        }

        return strip_tags($trimmed);
    }
}

