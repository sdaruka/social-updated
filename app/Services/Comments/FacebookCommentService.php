<?php

namespace App\Services\Comments;

use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

class FacebookCommentService
{
    protected $baseUrl = 'https://graph.facebook.com/v24.0';

    public function getComments(SocialAccount $account, $limit = 20)
    {
        try {
            $pageId = $account->provider_account_id;
            $token = $account->token;

            $response = $this->fetchFeedPrimary($pageId, $token, (int) $limit);

            // Graph sometimes returns OAuthException code=1 on very heavy field expansions.
            // Retry once with a lighter payload so scheduled sync remains reliable.
            if (!$response->successful() && $this->shouldFallbackToLiteRequest($response)) {
                Log::warning('Facebook comment sync: primary request failed, retrying with lite fields', [
                    'account_id' => $account->id,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                $response = $this->fetchFeedLite($pageId, $token, (int) $limit);
            }

            if (!$response->successful()) {
                Log::error("Facebook Comment Sync Failed: " . $response->body());
                return ['success' => false, 'error' => $response->body()];
            }

            $posts = $response->json('data') ?? [];
            $allComments = [];

            foreach ($posts as $post) {
                // If post has no comments data, skip
                if (empty($post['comments']['data']))
                    continue;

                $postComments = $post['comments']['data'];
                $message = $post['message'] ?? '';
                $postData = [
                    'title' => $message ? \Illuminate\Support\Str::limit($message, 60) : 'Facebook Post',
                    'content' => $message,
                    'thumbnail' => $post['full_picture'] ?? null,
                    'url' => $post['permalink_url'] ?? null
                ];

                foreach ($postComments as $comment) {
                    // Level 1 Comment
                    $allComments[] = $this->formatComment($comment, $account->provider, $post['id'], null, $postData);

                    // Level 2 Replies
                    if (!empty($comment['comments']['data'])) {
                        foreach ($comment['comments']['data'] as $reply) {
                            $allComments[] = $this->formatComment($reply, $account->provider, $post['id'], $comment['id'], $postData);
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

    private function fetchFeedPrimary(string $pageId, string $token, int $limit)
    {
        $endpoint = "{$this->baseUrl}/{$pageId}/feed";
        $commentLimit = max(5, min(25, $limit));

        return Http::timeout(60)->get($endpoint, [
            'access_token' => $token,
            'fields' => "id,message,created_time,from{id,name,picture},permalink_url,full_picture,comments.limit({$commentLimit}){id,message,created_time,from{id,name,picture},permalink_url,attachment,parent,comment_count,comments.limit(10){id,message,created_time,from{id,name,picture},permalink_url,attachment}}",
            'limit' => max(1, min(50, $limit)),
        ]);
    }

    private function fetchFeedLite(string $pageId, string $token, int $limit)
    {
        $endpoint = "{$this->baseUrl}/{$pageId}/feed";
        $commentLimit = max(5, min(20, $limit));

        return Http::timeout(45)->get($endpoint, [
            'access_token' => $token,
            'fields' => "id,message,created_time,permalink_url,full_picture,comments.limit({$commentLimit}){id,message,created_time,from{id,name},permalink_url,parent,comment_count}",
            'limit' => max(1, min(30, $limit)),
        ]);
    }

    private function shouldFallbackToLiteRequest($response): bool
    {
        if ($response->serverError()) {
            return true;
        }

        $errorCode = (int) ($response->json('error.code') ?? 0);
        $errorType = strtolower((string) ($response->json('error.type') ?? ''));
        $message = strtolower((string) ($response->json('error.message') ?? ''));

        return $errorCode === 1
            || str_contains($message, 'unknown error')
            || str_contains($errorType, 'oauth');
    }

    public function replyToComment(SocialAccount $account, string $commentId, string $message): array
    {
        return $this->reply($account, $commentId, $message);
    }

    public function reply(SocialAccount $account, $commentId, $message)
    {
        try {
            $response = Http::asForm()->post("{$this->baseUrl}/{$commentId}/comments", [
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
            'author_name' => $data['from']['name'] ?? 'Unknown User',
            'author_avatar' => $data['from']['picture']['data']['url'] ?? null,
            'from_id' => $data['from']['id'] ?? null,
            'content' => $data['message'] ?? '',
            'platform' => $platform,
            'published_at' => $data['created_time'],
            'external_post_id' => $postId,
            'parent_external_id' => $parentId,
            'external_url' => $data['permalink_url'] ?? null,
            'post_title' => $postData['title'] ?? null,
            'post_content' => $postData['content'] ?? null,
            'post_thumbnail' => $postData['thumbnail'] ?? null,
            'post_url' => $postData['url'] ?? null,
            'attachment_url' => $this->extractAttachmentUrl($data),
            'attachment_type' => $this->extractAttachmentType($data),
        ];
    }

    private function extractAttachmentUrl($data)
    {
        if (isset($data['attachment']['media']['image']['src'])) {
            return $data['attachment']['media']['image']['src'];
        }

        if (isset($data['attachment']['type']) && $data['attachment']['type'] === 'sticker') {
            return $data['attachment']['url'] ?? null;
        }

        return null;
    }

    private function extractAttachmentType($data)
    {
        $type = $data['attachment']['type'] ?? null;
        if ($type === 'sticker')
            return 'sticker';
        if ($type === 'photo' || $type === 'image')
            return 'image';
        return null;
    }
}
