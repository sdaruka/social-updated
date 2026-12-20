<?php

namespace App\Services\Engagements;

use App\Models\Comment;
use App\Models\Engagement;
use App\Models\Message;
use App\Services\Moderation\ModerationService;
use App\Services\Moderation\SentimentService;

class EngagementSyncService
{
    public function __construct(
        private readonly ModerationService $moderation,
        private readonly SentimentService $sentiment
    ) {
    }

    public function syncFromComment(Comment $comment): void
    {
        $account = $comment->socialAccount;
        if (!$account || !$account->user) {
            return;
        }

        $tenantId = $account->user->tenantId();
        $content = (string) $comment->content;
        $moderation = $this->moderation->evaluate($content, $tenantId);
        $isSpam = (bool) $comment->is_spam || (bool) ($moderation['is_spam'] ?? false);
        $sentiment = $this->sentiment->analyze($content);

        if ($isSpam && !$comment->is_spam) {
            $comment->updateQuietly(['is_spam' => true]);
        }

        $engagement = Engagement::where([
            'source_type' => Comment::class,
            'source_id' => $comment->id,
        ])->first() ?: new Engagement();

        $engagement->forceFill([
            'tenant_id' => $tenantId,
            'social_account_id' => $comment->social_account_id,
            'platform' => $comment->platform,
            'type' => 'comment',
            'direction' => $comment->is_reply_by_me ? 'outbound' : 'inbound',
            'external_id' => $comment->external_id,
            'external_post_id' => $comment->external_post_id,
            'author_name' => $comment->author_name,
            'author_avatar' => $comment->author_avatar,
            'content' => $comment->content,
            'attachment_url' => $comment->attachment_url,
            'attachment_type' => $comment->attachment_type,
            'status' => $isSpam ? 'archived' : 'open',
            'is_read' => (bool) $comment->is_read,
            'is_spam' => $isSpam,
            'sentiment' => $sentiment,
            'published_at' => $comment->published_at,
            'metadata' => [
                'post_id' => $comment->post_id,
                'external_post_title' => $comment->external_post_title,
                'external_post_url' => $comment->external_post_url,
                'moderation' => $moderation,
            ],
            'source_type' => Comment::class,
            'source_id' => $comment->id,
        ])->save();

        if ($engagement->wasRecentlyCreated && !$engagement->is_spam) {
            \App\Jobs\Replies\ApplyAutoReplyRulesJob::dispatch($engagement->id);
        }
    }

    public function syncFromMessage(Message $message): void
    {
        $conversation = $message->conversation;
        $account = $conversation?->socialAccount;

        if (!$conversation || !$account || !$account->user) {
            return;
        }

        $tenantId = $account->user->tenantId();
        $content = (string) $message->content;
        $moderation = $this->moderation->evaluate($content, $tenantId);
        $isSpam = (bool) ($moderation['is_spam'] ?? false);
        $sentiment = $this->sentiment->analyze($content);

        $engagement = Engagement::where([
            'source_type' => Message::class,
            'source_id' => $message->id,
        ])->first() ?: new Engagement();

        $engagement->forceFill([
            'tenant_id' => $tenantId,
            'social_account_id' => $conversation->social_account_id,
            'platform' => $conversation->platform,
            'type' => 'message',
            'direction' => $message->is_from_me ? 'outbound' : 'inbound',
            'external_id' => $message->external_id,
            'author_name' => $message->is_from_me ? $account->name : $conversation->participant_name,
            'author_avatar' => $message->is_from_me ? $account->avatar : $conversation->participant_avatar,
            'content' => $message->content,
            'attachment_url' => $message->attachment_url,
            'attachment_type' => $message->attachment_type,
            'status' => $message->is_deleted ? 'archived' : 'open',
            'is_read' => (bool) $message->read_at,
            'is_spam' => $isSpam,
            'sentiment' => $sentiment,
            'published_at' => $message->sent_at ?? $message->created_at,
            'metadata' => [
                'conversation_id' => $message->conversation_id,
                'reply_to_id' => $message->reply_to_id,
                'moderation' => $moderation,
            ],
            'source_type' => Message::class,
            'source_id' => $message->id,
        ])->save();

        if ($engagement->wasRecentlyCreated && !$engagement->is_spam) {
            \App\Jobs\Replies\ApplyAutoReplyRulesJob::dispatch($engagement->id);
        }
    }

    public function deleteForSource(string $sourceType, int $sourceId): void
    {
        Engagement::where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->delete();
    }
}
