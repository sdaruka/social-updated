<?php

namespace App\Services\Comments;

use App\Services\Social\YouTubeService;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

class YouTubeCommentService extends YouTubeService
{
    /**
     * Fetch latest comments for the connected YouTube channel.
     * 
     * @param SocialAccount $account
     * @return array
     */
    public function getComments(SocialAccount $account, $limit = 20)
    {
        try {
            $this->ensureValidToken($account);

            // 1. Get Channel ID (if not cached in metadata)
            $channelId = $account->metadata['channel_id'] ?? null;
            if (!$channelId) {
                $channelResponse = Http::timeout(60)->withHeaders([
                    'Authorization' => 'Bearer ' . $account->token,
                ])->get('https://www.googleapis.com/youtube/v3/channels', [
                            'part' => 'id',
                            'mine' => 'true'
                        ]);

                if ($channelResponse->successful() && !empty($channelResponse->json('items'))) {
                    $channelId = $channelResponse->json('items')[0]['id'];
                    // Cache it
                    $meta = $account->metadata ?? [];
                    $meta['channel_id'] = $channelId;
                    $account->metadata = $meta;
                    $account->save();
                } else {
                    throw new Exception("Could not fetch Channel ID: " . $channelResponse->body());
                }
            }

            // 2. Fetch Comment Threads
            $response = Http::timeout(60)->withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
            ])->get('https://www.googleapis.com/youtube/v3/commentThreads', [
                        'part' => 'snippet,replies',
                        'allThreadsRelatedToChannelId' => $channelId,
                        'maxResults' => $limit, // Increased to catch older post activity
                        'order' => 'time'
                    ]);

            if (!$response->successful()) {
                throw new Exception("Failed to fetch comments: " . $response->body());
            }

            $items = $response->json('items') ?? [];
            $comments = [];

            foreach ($items as $item) {
                $topLevel = $item['snippet']['topLevelComment']['snippet'];
                $topLevelId = $item['snippet']['topLevelComment']['id'];
                $videoId = $item['snippet']['videoId'] ?? null; // Capture video ID

                // Add Top Level Comment
                $comments[] = [
                    'external_id' => $topLevelId,
                    'external_post_id' => $videoId, // Save to DB
                    'social_account_id' => $account->id,
                    'author_name' => $topLevel['authorDisplayName'],
                    'author_avatar' => $topLevel['authorProfileImageUrl'],
                    'content' => $topLevel['textDisplay'],
                    'platform' => 'youtube',
                    'published_at' => $topLevel['publishedAt'],
                    'parent_id' => null
                ];

                // Add Replies
                if (isset($item['replies']['comments'])) {
                    foreach ($item['replies']['comments'] as $reply) {
                        $replySnippet = $reply['snippet'];
                        $replyVideoId = $replySnippet['videoId'] ?? $videoId;

                        $comments[] = [
                            'external_id' => $reply['id'],
                            'external_post_id' => $replyVideoId,
                            'social_account_id' => $account->id,
                            'author_name' => $replySnippet['authorDisplayName'],
                            'author_avatar' => $replySnippet['authorProfileImageUrl'],
                            'content' => $replySnippet['textDisplay'],
                            'platform' => 'youtube',
                            'published_at' => $replySnippet['publishedAt'],
                            'parent_external_id' => $topLevelId // Helper for saving
                        ];
                    }
                }
            }

            return ['success' => true, 'data' => $comments];

        } catch (Exception $e) {
            Log::error("YouTubeCommentService Error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Reply to a comment. (Alias for replyToComment interface)
     */
    public function replyToComment(SocialAccount $account, string $commentId, string $message): array
    {
        return $this->reply($account, $commentId, $message);
    }

    /**
     * Reply to a comment.
     */
    public function reply(SocialAccount $account, $parentId, $text)
    {
        try {
            $this->ensureValidToken($account);

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
                'Content-Type' => 'application/json',
            ])->post('https://www.googleapis.com/youtube/v3/comments?part=snippet', [
                        'snippet' => [
                            'parentId' => $parentId,
                            'textOriginal' => $text
                        ]
                    ]);

            if ($response->successful()) {
                $data = $response->json();
                return [
                    'success' => true,
                    'data' => [
                        'external_id' => $data['id'],
                        'content' => $data['snippet']['textDisplay'],
                        'author_name' => $data['snippet']['authorDisplayName'],
                        'published_at' => $data['snippet']['publishedAt']
                    ]
                ];
            }

            return ['success' => false, 'error' => $response->body()];

        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    public function deleteComment(SocialAccount $account, $commentId)
    {
        try {
            $this->ensureValidToken($account);

            $response = Http::timeout(60)->withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
            ])->delete('https://www.googleapis.com/youtube/v3/comments', [
                        'id' => $commentId
                    ]);

            if ($response->successful()) {
                return ['success' => true];
            }

            // 404 means already deleted
            if ($response->status() === 404) {
                return ['success' => true];
            }

            return ['success' => false, 'error' => $response->body()];

        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}

