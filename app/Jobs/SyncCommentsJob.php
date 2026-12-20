<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique; // Prevent queue flooding
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\User;
use App\Models\Comment;
use Illuminate\Support\Facades\Log;
use App\Notifications\NewCommentReceived;
use App\Models\SocialAccount;
use App\Events\CommentReceived;
use App\Traits\NotifiesInbox;
use App\Traits\SanitizesUtf8;

class SyncCommentsJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, NotifiesInbox, SanitizesUtf8, \App\Traits\HasStructuredLogs;

    protected $userId;
    protected $isDeepSync;

    public $tries = 3;

    /**
     * Calculate the number of seconds to wait before retrying the job.
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userId, $isDeepSync = false)
    {
        $this->userId = $userId;
        $this->isDeepSync = $isDeepSync;
    }

    /**
     * The unique ID of the job.
     */
    public function uniqueId()
    {
        return $this->userId;
    }

    /**
     * Get the amount of time the unique lock should be maintained.
     */
    public function uniqueFor()
    {
        return 600; // 10 minutes (matches schedule frequency)
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $user = User::find($this->userId);
        if (!$user) {
            Log::error("SyncCommentsJob: User {$this->userId} not found.", $this->getLogContext());
            return;
        }

        $accounts = $user->socialAccounts;
        $count = 0;
        $syncType = $this->isDeepSync ? 'DEEP' : 'QUICK';

        foreach ($accounts as $account) {
            // "Soft Disable" Check
            if (!$account->is_active) {
                continue;
            }

            try {
                if ($account->provider === 'youtube' || ($account->provider === 'google' && ($account->metadata['type'] ?? '') === 'youtube_channel')) {
                    $limit = $this->isDeepSync ? 100 : 20;
                    $service = app(\App\Services\Comments\YouTubeCommentService::class);
                    $result = $service->getComments($account, $limit);

                    // Retry once on 401
                    if (!$result['success'] && str_contains($result['error'] ?? '', '401')) {
                        $service->ensureValidToken($account, true);
                        $result = $service->getComments($account);
                    }

                    if ($result['success']) {
                        $comments = $result['data'];

                        // 1. Collect all video IDs to fetch metadata in batch
                        $videoIds = array_unique(array_filter(array_column($comments, 'external_post_id')));
                        $videoMetadata = [];
                        if (!empty($videoIds)) {
                            $metaRes = $service->getVideosDetails($account, $videoIds);

                            // Retry once on 401
                            if (!$metaRes['success'] && str_contains($metaRes['error'] ?? '', '401')) {
                                $service->ensureValidToken($account, true);
                                $metaRes = $service->getVideosDetails($account, $videoIds);
                            }

                            if ($metaRes['success']) {
                                $videoMetadata = $metaRes['data'];
                            } else {
                                Log::error("SyncCommentsJob: Failed to fetch YouTube metadata", $this->getLogContext([
                                    'error' => $metaRes['error'] ?? 'Unknown',
                                    'account_id' => $account->id
                                ]));
                            }
                        }

                        // 2. Sort by parent_external_id null first
                        usort($comments, function ($a, $b) {
                            $aIsReply = isset($a['parent_external_id']);
                            $bIsReply = isset($b['parent_external_id']);
                            return $aIsReply <=> $bIsReply;
                        });

                        foreach ($comments as $c) {
                            $parentId = null;
                            if (isset($c['parent_external_id'])) {
                                $parent = Comment::where('social_account_id', $account->id)
                                    ->where('external_id', $c['parent_external_id'])->first();
                                $parentId = $parent ? $parent->id : null;
                                if (!$parentId)
                                    continue;
                            }

                            $postId = null;
                            $extPostId = $c['external_post_id'] ?? null;

                            // Get Metadata for this video
                            $meta = $videoMetadata[$extPostId] ?? [];

                            if ($extPostId) {
                                // 1. Targeted lookup (Handle both youtube and google provider names)
                                $searchProvider = $account->provider; // e.g., 'google' or 'youtube'
                                $post = \App\Models\Post::where(function ($q) use ($searchProvider, $account, $extPostId) {
                                    $q->where('results->' . $searchProvider . '->' . $account->id . '->publish_id', $extPostId)
                                        ->orWhere('results->' . $searchProvider . '->' . $account->id . '->id', $extPostId)
                                        ->orWhere('results->' . $searchProvider . '->id', $extPostId);
                                })->first();

                                // 2. Fallback lookup (search anywhere in results JSON string)
                                if (!$post) {
                                    $post = \App\Models\Post::where('results', 'LIKE', '%' . $extPostId . '%')->first();
                                }

                                if ($post) {
                                    $postId = $post->id;
                                }
                            }

                            $comment = Comment::updateOrCreate(
                                [
                                    'social_account_id' => $account->id,
                                    'external_id' => $c['external_id']
                                ],
                                [
                                    'author_name' => $this->scrubUtf8($c['author_name']),
                                    'author_avatar' => $c['author_avatar'],
                                    'content' => $this->scrubUtf8($c['content']),
                                    'platform' => $c['platform'],
                                    'published_at' => \Carbon\Carbon::parse($c['published_at']),
                                    'external_post_id' => $extPostId,
                                    'external_url' => $c['external_url'] ?? null,
                                    'external_post_title' => $this->scrubUtf8($meta['caption'] ?? $c['external_post_title'] ?? null),
                                    'external_post_thumbnail' => $meta['thumbnail_url'] ?? $c['external_post_thumbnail'] ?? null,
                                    'external_post_url' => $meta['permalink'] ?? $c['external_post_url'] ?? null,
                                    'parent_id' => $parentId,
                                    'post_id' => $postId
                                ]
                            );

                            $comment->syncEngagement();

                            if ($comment->wasRecentlyCreated) {
                                $this->notifyUsers($account, $comment);
                            }
                            $count++;
                        }
                    } else {
                        Log::error("SyncCommentsJob: YouTube sync failed", $this->getLogContext([
                            'error' => $result['error'] ?? 'Unknown',
                            'account_id' => $account->id
                        ]));
                    }
                } elseif ($account->provider === 'tiktok') {
                    $limit = $this->isDeepSync ? 100 : 20;
                    $service = app(\App\Services\Comments\TikTokCommentService::class);
                    $result = $service->getComments($account, $limit);

                    if ($result['success']) {
                        $comments = $result['data'];

                        foreach ($comments as $c) {
                            $postId = null;
                            $extPostId = $c['external_post_id'] ?? null;
                            if ($extPostId) {
                                // 1. Targeted lookup
                                $post = \App\Models\Post::where(function ($q) use ($account, $extPostId) {
                                    $q->where('results->tiktok->' . $account->id . '->publish_id', $extPostId)
                                        ->orWhere('results->tiktok->' . $account->id . '->id', $extPostId)
                                        ->orWhere('results->tiktok->' . $account->id . '->publicly_available_post_id', $extPostId);
                                })->first();

                                // 2. Fallback lookup
                                if (!$post) {
                                    $post = \App\Models\Post::where('results', 'LIKE', '%' . $extPostId . '%')->first();
                                }

                                if ($post) {
                                    $postId = $post->id;
                                }
                            }

                            $comment = Comment::updateOrCreate(
                                [
                                    'social_account_id' => $account->id,
                                    'external_id' => $c['external_id']
                                ],
                                [
                                    'author_name' => $this->scrubUtf8($c['author_name']),
                                    'author_avatar' => $c['author_avatar'],
                                    'content' => $this->scrubUtf8($c['content']),
                                    'platform' => $c['platform'],
                                    'published_at' => \Carbon\Carbon::parse($c['published_at']),
                                    'external_post_id' => $extPostId,
                                    'external_url' => $c['external_url'] ?? null,
                                    'external_post_title' => $this->scrubUtf8($c['external_post_title'] ?? null),
                                    'external_post_thumbnail' => $c['external_post_thumbnail'] ?? null,
                                    'external_post_url' => $c['external_post_url'] ?? null,
                                    'parent_id' => null,
                                    'post_id' => $postId
                                ]
                            );

                            $comment->syncEngagement();

                            if ($comment->wasRecentlyCreated) {
                                $this->notifyUsers($account, $comment);
                            }
                            $count++;
                        }
                    } else {
                        // Log::error("SyncCommentsJob: TikTok sync failed for account {$account->id}", $this->getLogContext([
                        //     'error' => $result['error'] ?? 'Unknown',
                        //     'account_id' => $account->id
                        // ]));
                    }
                } elseif ($account->provider === 'facebook') {
                    $limit = $this->isDeepSync ? 100 : 20;
                    $service = app(\App\Services\Comments\FacebookCommentService::class);
                    $result = $service->getComments($account, $limit);

                    // Check Meta App Usage
                    if (isset($result['headers']) && $this->isRateLimited($result['headers'])) {
                        break;
                    }

                    if ($result['success']) {
                        $comments = $result['data'];

                        foreach ($comments as $c) {
                            $parentId = null;
                            if (isset($c['parent_external_id'])) {
                                $parent = Comment::where('social_account_id', $account->id)
                                    ->where('external_id', $c['parent_external_id'])->first();
                                $parentId = $parent ? $parent->id : null;
                            }

                            $postId = null;
                            $extPostId = $c['external_post_id'] ?? null;
                            if ($extPostId) {
                                // 1. Targeted lookup
                                $post = \App\Models\Post::where(function ($q) use ($account, $extPostId) {
                                    $q->where('results->facebook->' . $account->id . '->id', $extPostId)
                                        ->orWhere('results->facebook->' . $account->id . '->publish_id', $extPostId);
                                })->first();

                                // 2. Fallback lookup
                                if (!$post) {
                                    $post = \App\Models\Post::where('results', 'LIKE', '%' . $extPostId . '%')->first();
                                }

                                if ($post) {
                                    $postId = $post->id;
                                }
                            }

                            $updateData = [
                                'author_name' => $this->scrubUtf8($c['author_name']),
                                'content' => $this->scrubUtf8($c['content']),
                                'platform' => $c['platform'],
                                'published_at' => \Carbon\Carbon::parse($c['published_at']),
                                'external_post_id' => $extPostId,
                                'external_url' => $c['external_url'] ?? null,
                                'parent_id' => $parentId,
                                'post_id' => $postId,
                                'is_reply_by_me' => ($c['from_id'] ?? '') == $account->provider_account_id,
                                'external_post_title' => $this->scrubUtf8($c['post_title'] ?? null),
                                'external_post_content' => $this->scrubUtf8($c['post_content'] ?? null),
                                'external_post_url' => $c['post_url'] ?? null,
                            ];

                            // Always update avatar and thumbnail if they are provided, to refresh signatures
                            if ($c['author_avatar']) {
                                $updateData['author_avatar'] = $c['author_avatar'];
                            }
                            if ($c['post_thumbnail']) {
                                $updateData['external_post_thumbnail'] = $c['post_thumbnail'];
                            }

                            $comment = Comment::updateOrCreate(
                                [
                                    'social_account_id' => $account->id,
                                    'external_id' => $c['external_id']
                                ],
                                $updateData
                            );

                            $comment->syncEngagement();

                            if ($comment->wasRecentlyCreated) {
                                $this->notifyUsers($account, $comment);
                            }
                            $count++;
                        }
                    } else {
                        Log::error("SyncCommentsJob: Facebook sync failed for account {$account->id}", $this->getLogContext([
                            'error' => $result['error'] ?? 'Unknown',
                            'account_id' => $account->id
                        ]));
                    }
                } elseif ($account->provider === 'instagram') {
                    $limit = $this->isDeepSync ? 100 : 20;
                    $service = app(\App\Services\Comments\InstagramCommentService::class);
                    $result = $service->getComments($account, $limit);

                    // Check Meta App Usage (Instagram uses same Graph API headers)
                    if (isset($result['headers']) && $this->isRateLimited($result['headers'])) {
                        break;
                    }

                    if ($result['success']) {
                        $comments = $result['data'];

                        foreach ($comments as $c) {
                            $parentId = null;
                            if (isset($c['parent_external_id'])) {
                                $parent = Comment::where('social_account_id', $account->id)
                                    ->where('external_id', $c['parent_external_id'])->first();
                                $parentId = $parent ? $parent->id : null;
                            }

                            $postId = null;
                            $extPostId = $c['external_post_id'] ?? null;
                            if ($extPostId) {
                                // 1. Targeted lookup
                                $post = \App\Models\Post::where(function ($q) use ($account, $extPostId) {
                                    $q->where('results->instagram->' . $account->id . '->id', $extPostId)
                                        ->orWhere('results->instagram->' . $account->id . '->publish_id', $extPostId);
                                })->first();

                                // 2. Fallback lookup
                                if (!$post) {
                                    $post = \App\Models\Post::where('results', 'LIKE', '%' . $extPostId . '%')->first();
                                }

                                if ($post) {
                                    $postId = $post->id;
                                }
                            }

                            $updateData = [
                                'author_name' => $this->scrubUtf8($c['author_name']),
                                'content' => $this->scrubUtf8($c['content']),
                                'platform' => $c['platform'],
                                'published_at' => \Carbon\Carbon::parse($c['published_at']),
                                'external_post_id' => $extPostId,
                                'external_url' => $c['external_url'] ?? null,
                                'parent_id' => $parentId,
                                'post_id' => $postId,
                                'is_reply_by_me' => ($c['from_id'] ?? '') == $account->provider_account_id,
                                'external_post_title' => $this->scrubUtf8($c['post_title'] ?? null),
                                'external_post_content' => $this->scrubUtf8($c['post_content'] ?? null),
                                'external_post_url' => $c['post_url'] ?? null,
                            ];

                            if ($c['author_avatar']) {
                                $updateData['author_avatar'] = $c['author_avatar'];
                            }
                            if ($c['post_thumbnail']) {
                                $updateData['external_post_thumbnail'] = $c['post_thumbnail'];
                            }

                            $comment = Comment::updateOrCreate(
                                [
                                    'social_account_id' => $account->id,
                                    'external_id' => $c['external_id']
                                ],
                                $updateData
                            );

                            $comment->syncEngagement();

                            if ($comment->wasRecentlyCreated) {
                                $this->notifyUsers($account, $comment);
                            }
                            $count++;
                        }
                    } else {
                        Log::error("SyncCommentsJob: Instagram sync failed for account {$account->id}", $this->getLogContext([
                            'error' => $result['error'] ?? 'Unknown',
                            'account_id' => $account->id
                        ]));
                    }
                }
            } catch (\Exception $e) {
                Log::error("SyncCommentsJob exception", $this->getLogContext([
                    'error' => $e->getMessage(),
                    'account_id' => $account->id
                ]));
            }
        }
    }

    /**
     * Check if Meta Rate Limits are approaching.
     */
    private function isRateLimited($headers)
    {
        $appUsage = $headers['X-App-Usage'][0] ?? null;
        if (!$appUsage)
            return false;

        try {
            $usage = json_decode($appUsage, true);
            foreach ($usage as $key => $value) {
                if ($value >= 85) { // 85% threshold
                    return true;
                }
            }
        } catch (\Exception $e) {
            // Ignore parse errors
        }

        return false;
    }


    private function notifyUsers(SocialAccount $account, Comment $comment)
    {
        $this->notifyInboxUsers($account, $comment);
    }
}
