<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Events\ClientTyping;
use App\Events\MessageReactionUpdated;
use App\Events\MessageRead;
use App\Events\MessageSent;
use App\Models\AnalyticsSnapshot;
use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\SocialAccount;
use App\Services\Social\FacebookService;
use App\Traits\NotifiesInbox;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait HandlesWebhookEvents
{
    use NotifiesInbox;

    protected function verifyWebhook(Request $request)
    {
        $verifyToken = config('services.facebook.webhook_token', 'bhumisco_social_ver_2025_secure');
        if ($request->query('hub_verify_token') === $verifyToken) {
            return response($request->query('hub_challenge'), 200);
        }

        return response('Invalid Verify Token', 403);
    }

    protected function processWebhookEvents(array $payload): void
    {
        if (isset($payload['entry'][0]['messaging'])) {
            $this->processMessagingEntry($payload['entry'][0]['messaging']);
        }

        if (isset($payload['entry'][0]['changes'])) {
            $this->processChangesEntry($payload['entry']);
        }
    }

    protected function processMessagingEntry(array $messagingEvents): void
    {
        foreach ($messagingEvents as $event) {
            $this->handleMessagingEvent($event);
        }
    }

    protected function handleMessagingEvent(array $event): void
    {
        $senderId = $event['sender']['id'];
        Log::channel('facebook_webhooks')->info("DEBUG_CH: Processing event for sender: {$senderId}");

        $conversation = $this->findOrCreateConversation($event);
        if (!$conversation) {
            return;
        }

        if (isset($event['message']['text']) || isset($event['message']['attachments'])) {
            $this->handleIncomingMessage($event, $conversation);
        }

        if (isset($event['read'])) {
            $this->handleReadReceipt($event, $conversation);
        }

        if (isset($event['sender_action'])) {
            $this->handleTypingIndicator($event, $conversation);
        }

        if (isset($event['reaction'])) {
            $this->handleReaction($event, $conversation);
        }
    }

    protected function findOrCreateConversation(array $event): ?Conversation
    {
        $senderId = $event['sender']['id'];
        $pageId = $event['recipient']['id'];

        $socialAccount = SocialAccount::where('provider_account_id', $pageId)->first();
        if (!$socialAccount) {
            Log::channel('facebook_webhooks')->warning("Webhook: Social Account not found for Page ID {$pageId}");

            return null;
        }

        $conversation = Conversation::where('participant_id', $senderId)
            ->where('social_account_id', $socialAccount->id)
            ->first();

        Log::channel('facebook_webhooks')->info('DEBUG_CH: Conversation found: ' . ($conversation ? $conversation->id : 'NOT FOUND'));

        if ($conversation) {
            return $conversation;
        }

        try {
            $profile = app(FacebookService::class)->getUserProfile($senderId, $socialAccount->token);
            if (!$profile) {
                Log::warning("Webhook: Could not fetch profile for sender {$senderId}");

                return null;
            }

            $conversation = Conversation::create([
                'social_account_id' => $socialAccount->id,
                'external_id' => $senderId,
                'participant_id' => $senderId,
                'participant_name' => trim(($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? '')),
                'participant_avatar' => $profile['profile_pic'] ?? null,
                'platform' => 'facebook',
                'last_message_at' => now(),
            ]);
            Log::info("Webhook: Created new conversation for sender {$senderId}");

            return $conversation;
        } catch (\Exception $e) {
            Log::error('Webhook: Exception during profile fetch/create: ' . $e->getMessage());

            return null;
        }
    }

    protected function handleIncomingMessage(array $event, Conversation $conversation): void
    {
        $messageId = $event['message']['mid'];
        $messageText = $event['message']['text'] ?? 'NO_TEXT';
        Log::channel('facebook_webhooks')->info("DEBUG_CH: Found message ID: {$messageId} with text: {$messageText}");

        $existingMessage = Message::where('external_id', $messageId)->first();
        if ($existingMessage) {
            Log::channel('facebook_webhooks')->info("Webhook: Duplicate message ignored: {$messageId}");

            return;
        }

        $attachmentUrl = null;
        $attachmentType = null;
        $attachmentBaseType = null;

        if (isset($event['message']['attachments']) && is_array($event['message']['attachments'])) {
            foreach ($event['message']['attachments'] as $attachment) {
                if (isset($attachment['payload']['url'])) {
                    $attachmentUrl = $attachment['payload']['url'];
                }
                $attachmentBaseType = $attachment['type'] ?? null;
                $attachmentType = $this->mapAttachmentType($attachmentBaseType);
            }
        }

        try {
            Log::channel('facebook_webhooks')->info('DEBUG_CH: Attempting to updateOrCreate message');
            $msg = $conversation->messages()->updateOrCreate(
                ['external_id' => $event['message']['mid']],
                [
                    'content' => $event['message']['text'] ?? '',
                    'is_from_me' => false,
                    'sent_at' => now(),
                    'attachment_url' => $attachmentUrl,
                    'attachment_type' => $attachmentType,
                    'type' => $attachmentUrl ? (($attachmentBaseType === 'image') ? 'image' : 'file') : 'text',
                ]
            );

            $conversation->touch('last_message_at');

            if ($msg->wasRecentlyCreated && !$msg->is_from_me) {
                $conversation->increment('unread_count');
                broadcast(new MessageSent($msg));
            }
        } catch (\Exception $e) {
            Log::channel('facebook_webhooks')->error('DEBUG_CH: EXCEPTION during message processing: ' . $e->getMessage());
            Log::channel('facebook_webhooks')->error($e->getTraceAsString());
        }
    }

    protected function handleReadReceipt(array $event, Conversation $conversation): void
    {
        $watermark = $event['read']['watermark'];
        $readAt = now();

        $conversation->messages()
            ->where('is_from_me', true)
            ->whereNull('read_at')
            ->where('created_at', '<=', Carbon::createFromTimestamp($watermark / 1000))
            ->update(['read_at' => $readAt]);

        $conversation->update(['unread_count' => 0]);

        broadcast(new MessageRead($conversation->id, null, $readAt));
    }

    protected function handleTypingIndicator(array $event, Conversation $conversation): void
    {
        $isTyping = $event['sender_action'] === 'typing_on';
        broadcast(new ClientTyping($conversation->id, $isTyping));
    }

    protected function handleReaction(array $event, Conversation $conversation): void
    {
        $reaction = $event['reaction'];
        $messageMid = $reaction['mid'] ?? null;
        $action = $reaction['action'] ?? 'react';
        $emoji = $reaction['emoji'] ?? '';

        if (!$messageMid) {
            return;
        }

        $targetMessage = Message::where('external_id', $messageMid)->first();
        if (!$targetMessage) {
            return;
        }

        if ($action === 'react' && $emoji) {
            MessageReaction::firstOrCreate([
                'message_id' => $targetMessage->id,
                'user_id' => null,
                'emoji' => $emoji,
            ]);
        } elseif ($action === 'unreact') {
            MessageReaction::where('message_id', $targetMessage->id)
                ->where('emoji', $emoji)
                ->whereNull('user_id')
                ->delete();
        }

        broadcast(new MessageReactionUpdated(
            $targetMessage->conversation_id,
            $targetMessage->id,
            $targetMessage->reactions()->get()
        ));
    }

    protected function processChangesEntry(array $entries): void
    {
        foreach ($entries as $entry) {
            if (!isset($entry['changes'])) {
                continue;
            }

            $pageId = $entry['id'] ?? null;
            $account = $pageId ? SocialAccount::where('provider_account_id', $pageId)->first() : null;
            if (!$account) {
                continue;
            }

            foreach ($entry['changes'] as $change) {
                $item = $change['value']['item'] ?? '';
                if ($change['field'] === 'feed') {
                    if ($item === 'comment') {
                        $this->handleFeedItem($change['value'], $account);
                    } elseif (in_array($item, ['reaction', 'like', 'share'], true)) {
                        $this->handleEngagementItem($change['value'], $account);
                    }
                }
            }
        }
    }

    protected function handleFeedItem(array $val, SocialAccount $account): void
    {
        if (($val['verb'] ?? 'add') !== 'add') {
            return;
        }

        $externalId = $val['comment_id'] ?? null;
        $parentId = $val['parent_id'] ?? null;

        $internalParentId = null;
        if ($parentId && $parentId !== $externalId) {
            $parentComment = Comment::where('external_id', $parentId)->first();
            $internalParentId = $parentComment ? $parentComment->id : null;
        }

        $postId = $val['post_id'] ?? null;
        $postTitle = null;
        $postThumbnail = null;
        $postUrl = null;

        if ($postId) {
            try {
                $fbRes = Http::get("https://graph.facebook.com/v24.0/{$postId}", [
                    'access_token' => $account->token,
                    'fields' => 'message,full_picture,permalink_url',
                ]);
                if ($fbRes->successful()) {
                    $fbData = $fbRes->json();
                    $postTitle = Str::limit($fbData['message'] ?? null, 100);
                    $postThumbnail = $fbData['full_picture'] ?? null;
                    $postUrl = $fbData['permalink_url'] ?? null;
                }
            } catch (\Exception $e) {
                Log::warning("Webhook: Failed to fetch post metadata for {$postId}: " . $e->getMessage());
            }
        }

        $attachmentUrl = $this->extractFacebookAttachmentUrl($val);
        $attachmentType = $this->extractFacebookAttachmentType($val);

        if (empty($val['message']) && !$attachmentUrl) {
            try {
                $commentRes = Http::get("https://graph.facebook.com/v24.0/{$externalId}", [
                    'access_token' => $account->token,
                    'fields' => 'id,message,attachment',
                ]);
                if ($commentRes->successful()) {
                    $commentData = $commentRes->json();
                    $val['message'] = $commentData['message'] ?? '';
                    if (isset($commentData['attachment'])) {
                        $val['attachment'] = $commentData['attachment'];
                        $attachmentUrl = $this->extractFacebookAttachmentUrl($val);
                        $attachmentType = $this->extractFacebookAttachmentType($val);
                    }
                }
            } catch (\Exception $e) {
                Log::warning('Webhook: Fallback fetch failed: ' . $e->getMessage());
            }
        }

        $comment = Comment::updateOrCreate(
            ['external_id' => $externalId],
            [
                'social_account_id' => $account->id,
                'external_post_id' => $postId,
                'parent_id' => $internalParentId,
                'author_name' => $val['from']['name'] ?? 'Unknown User',
                'author_avatar' => isset($val['from']['id']) ? "https://graph.facebook.com/{$val['from']['id']}/picture?type=normal" : null,
                'content' => $val['message'] ?? '',
                'platform' => 'facebook',
                'is_reply_by_me' => ($val['from']['id'] ?? '') == $account->provider_account_id,
                'published_at' => is_numeric($val['created_time'] ?? null) ? Carbon::createFromTimestamp($val['created_time']) : now(),
                'is_read' => ($val['from']['id'] ?? '') == $account->provider_account_id,
                'external_post_title' => $postTitle,
                'external_post_thumbnail' => $postThumbnail,
                'external_post_url' => $postUrl,
                'attachment_url' => $attachmentUrl,
                'attachment_type' => $attachmentType,
            ]
        );

        $this->notifyInboxUsers($account, $comment);
        $this->incrementDailyEngagement($account->id, 'comments');
    }

    protected function handleEngagementItem(array $val, SocialAccount $account): void
    {
        $verb = $val['verb'] ?? 'add';
        $item = $val['item'] ?? '';

        if ($verb === 'add') {
            if ($item === 'like' || $item === 'reaction') {
                $this->incrementDailyEngagement($account->id, 'likes');
            } elseif ($item === 'share') {
                $this->incrementDailyEngagement($account->id, 'shares');
            }
        } elseif ($verb === 'remove') {
            if ($item === 'like' || $item === 'reaction') {
                $this->decrementDailyEngagement($account->id, 'likes');
            } elseif ($item === 'share') {
                $this->decrementDailyEngagement($account->id, 'shares');
            }
        }
    }

    protected function incrementDailyEngagement($accountId, $field): void
    {
        if (!$this->supportsEngagementMetrics()) {
            return;
        }

        $snapshot = AnalyticsSnapshot::firstOrCreate(
            ['social_account_id' => $accountId, 'date' => Carbon::today()],
            ['followers' => 0, 'impressions' => 0, 'reach' => 0, 'engagement' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0]
        );
        $snapshot->increment($field);
        $snapshot->increment('engagement');
    }

    protected function decrementDailyEngagement($accountId, $field): void
    {
        if (!$this->supportsEngagementMetrics()) {
            return;
        }

        $snapshot = AnalyticsSnapshot::where('social_account_id', $accountId)
            ->where('date', Carbon::today())
            ->first();
        if ($snapshot && $snapshot->{$field} > 0) {
            $snapshot->decrement($field);
            $snapshot->decrement('engagement');
        }
    }

    private function supportsEngagementMetrics(): bool
    {
        return Schema::hasColumns('analytics_snapshots', ['likes', 'comments', 'shares']);
    }

    protected function mapAttachmentType($fbType)
    {
        if (!$fbType) {
            return 'file';
        }

        $fbType = strtolower($fbType);
        if (str_contains($fbType, 'image')) {
            return 'image';
        }
        if (str_contains($fbType, 'video')) {
            return 'video';
        }
        if (str_contains($fbType, 'audio')) {
            return 'audio';
        }

        return 'file';
    }

    protected function extractFacebookAttachmentUrl($val)
    {
        if (isset($val['attachment']['type']) && ($val['attachment']['type'] === 'sticker' || $val['attachment']['type'] === 'photo')) {
            if (!empty($val['attachment']['url'])) {
                return $val['attachment']['url'];
            }
        }

        if (!empty($val['photo'])) {
            return $val['photo'];
        }

        if (!empty($val['sticker_id'])) {
            return "https://www.facebook.com/images/stickers/{$val['sticker_id']}.png";
        }

        return null;
    }

    protected function extractFacebookAttachmentType($val)
    {
        $type = $val['attachment']['type'] ?? null;
        if ($type === 'sticker' || !empty($val['sticker_id'])) {
            return 'sticker';
        }
        if ($type === 'photo' || !empty($val['photo'])) {
            return 'image';
        }

        return null;
    }

    public function handlePostStats(Request $request)
    {
        if ($request->isMethod('get') && $request->query('hub_mode') === 'subscribe') {
            $verifyToken = config('services.facebook.webhook_token', 'bhumisco_social_ver_2025_secure');
            if ($request->query('hub_verify_token') === $verifyToken) {
                return response($request->query('hub_challenge'), 200);
            }

            return response('Invalid Verify Token', 403);
        }

        $payload = $request->getContent();
        $signature = $request->header('Authorization');
        $clientSecret = config('services.tiktok.client_secret');

        if ($clientSecret && $signature) {
            $expected = hash_hmac('sha256', $payload, $clientSecret);
            if (!hash_equals($expected, $signature)) {
                Log::warning("TikTok Webhook: Invalid Signature. Received: $signature, Expected: $expected");
            }
        }

        $data = $request->all();
        Log::info('Post Stats Webhook: Received', $data);

        if (isset($data['event']) && $data['event'] === 'video.metrics.update') {
            $ownerId = $data['data']['owner_id'] ?? null;
            if ($ownerId) {
                $account = SocialAccount::where('provider_account_id', $ownerId)
                    ->where('provider', 'tiktok')
                    ->first();

                if ($account) {
                    $metrics = $data['data']['metrics'] ?? [];
                    $likes = $metrics['likes'] ?? 0;
                    $comments = $metrics['comments'] ?? 0;
                    $shares = $metrics['shares'] ?? 0;

                    $snapshot = AnalyticsSnapshot::firstOrCreate(
                        ['social_account_id' => $account->id, 'date' => Carbon::today()],
                        ['followers' => 0, 'impressions' => 0, 'reach' => 0, 'engagement' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0]
                    );

                    $snapshot->increment('likes', $likes);
                    $snapshot->increment('comments', $comments);
                    $snapshot->increment('shares', $shares);
                    $snapshot->increment('engagement', $likes + $comments + $shares);
                }
            }
        }

        Cache::put('webhook_last_received_post_stats', now()->toIso8601String(), 86400);

        return response('EVENT_RECEIVED', 200);
    }
}
