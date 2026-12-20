<?php

namespace App\Services\Comments;

use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

class InstagramCommentService
{
    protected $baseUrl = 'https://graph.facebook.com/v24.0';

    public function getComments(SocialAccount $account, $limit = 20)
    {
        try {
            $igUserId = $account->provider_account_id; // This should be the IG Business User ID
            $token = $account->token;

            // 1. Fetch Recent Media from IG User
            // We get the last 15 media items
            $endpoint = "{$this->baseUrl}/{$igUserId}/media";

            $response = Http::timeout(60)->get($endpoint, [
                'access_token' => $token,
                'fields' => 'id,caption,media_type,permalink,timestamp,media_url,thumbnail_url,comments.limit(100){id,text,timestamp,username,from{id,username},replies.limit(20){id,text,timestamp,username,from{id,username}}}',
                'limit' => $limit
            ]);

            if (!$response->successful()) {
                Log::error("Instagram Comment Sync Failed: " . $response->body());
                return ['success' => false, 'error' => $response->body()];
            }

            $mediaItems = $response->json('data') ?? [];
            $allComments = [];

            foreach ($mediaItems as $media) {
                // If media has no comments data, skip
                if (empty($media['comments']['data']))
                    continue;

                $mediaComments = $media['comments']['data'];
                $caption = $media['caption'] ?? '';
                $postData = [
                    'title' => $caption ? \Illuminate\Support\Str::limit($caption, 60) : 'Instagram Post',
                    'content' => $caption,
                    'thumbnail' => $media['media_url'] ?? $media['thumbnail_url'] ?? null,
                    'url' => $media['permalink'] ?? null
                ];

                foreach ($mediaComments as $comment) {
                    // Level 1 Comment
                    $allComments[] = $this->formatComment($comment, 'instagram', $media['id'], null, $postData);

                    // Level 2 Replies
                    if (!empty($comment['replies']['data'])) {
                        foreach ($comment['replies']['data'] as $reply) {
                            $allComments[] = $this->formatComment($reply, 'instagram', $media['id'], $comment['id'], $postData);
                        }
                    }
                }
            }

            return [
                'success' => true,
                'data' => $allComments,
                'headers' => $response->headers()
            ];

        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function reply(SocialAccount $account, $commentId, $message)
    {
        try {
            $response = Http::asForm()->post("{$this->baseUrl}/{$commentId}/replies", [
                'access_token' => $account->token,
                'message' => $message
            ]);

            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json()];
            }

            return ['success' => false, 'error' => $response->body()];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    private function formatComment($data, $platform, $postId, $parentId = null, $postData = [])
    {
        return [
            'external_id' => $data['id'],
            'author_name' => $data['username'] ?? 'Unknown User',
            'author_avatar' => $data['from']['profile_picture_url'] ?? null,
            'from_id' => $data['from']['id'] ?? null,
            'content' => $data['text'] ?? '',
            'platform' => $platform,
            'published_at' => $data['timestamp'],
            'external_post_id' => $postId,
            'parent_external_id' => $parentId,
            'external_url' => $data['permalink'] ?? null,
            'post_title' => $postData['title'] ?? null,
            'post_content' => $postData['content'] ?? null,
            'post_thumbnail' => $postData['thumbnail'] ?? null,
            'post_url' => $postData['url'] ?? null,
        ];
    }
}
