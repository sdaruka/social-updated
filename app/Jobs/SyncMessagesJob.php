<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\User;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\Log;

class SyncMessagesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, \App\Traits\HasStructuredLogs;

    protected $userId;

    public function __construct($userId)
    {
        $this->userId = $userId;
    }

    public function handle()
    {
        $user = User::find($this->userId);
        if (!$user)
            return;

        $accounts = $user->socialAccounts;
        $facebookService = app(\App\Services\Social\FacebookService::class);

        foreach ($accounts as $account) {
            if ($account->provider === 'facebook') {
                $this->syncFacebookMessages($account, $facebookService);
            } else {
                // $this->syncMockMessages($account);
            }
        }
    }

    protected function syncFacebookMessages($account, $service)
    {
        // Log::info("SyncMessagesJob: Syncing Facebook messages for account {$account->id}");
        $result = $service->getConversations($account);

        if ($result['success']) {
            foreach ($result['data'] as $convData) {
                // Filter participants to find the external user (not the page itself)
                $participants = $convData['participants']['data'] ?? [];
                $participant = null;
                foreach ($participants as $p) {
                    if (isset($p['id']) && $p['id'] != $account->provider_account_id) {
                        $participant = $p;
                        break;
                    }
                }

                // Fallback to first participant if no match found
                if (!$participant && !empty($participants))
                    $participant = $participants[0];

                $participantId = $participant['id'] ?? null;

                // Extract Picture URL
                $avatarUrl = null;
                if (isset($participant['picture']['data']['url'])) {
                    $avatarUrl = $participant['picture']['data']['url'];
                } elseif (isset($participant['picture']) && is_string($participant['picture'])) {
                    $avatarUrl = $participant['picture'];
                }

                // Find existing conversation by Thread ID OR Participant ID (PSID)
                // This handles merging Webhook-created (PSID-based) and Sync-created (Thread ID-based) records
                $conversation = Conversation::where('social_account_id', $account->id)
                    ->where(function ($query) use ($convData, $participantId) {
                        $query->where('external_id', $convData['id'])
                            ->orWhere('participant_id', $participantId);
                    })->first();

                if ($conversation) {
                    $conversation->update([
                        'external_id' => $convData['id'], // Ensure we have the actual Thread ID
                        'participant_name' => $participant['name'] ?? $conversation->participant_name ?? 'Unknown',
                        'participant_id' => $participantId,
                        'participant_email' => $participant['email'] ?? $conversation->participant_email ?? null,
                        'participant_avatar' => $avatarUrl ?? $conversation->participant_avatar ?? null,
                        'last_message_at' => \Carbon\Carbon::parse($convData['updated_time']),
                    ]);
                } else {
                    $conversation = Conversation::create([
                        'social_account_id' => $account->id,
                        'external_id' => $convData['id'],
                        'participant_name' => $participant['name'] ?? 'Unknown',
                        'participant_id' => $participantId,
                        'participant_email' => $participant['email'] ?? null,
                        'participant_avatar' => $avatarUrl,
                        'platform' => 'facebook',
                        'last_message_at' => \Carbon\Carbon::parse($convData['updated_time']),
                    ]);
                }

                // Sync messages for this conversation
                $msgResult = $service->getMessages($account, $convData['id']);
                if ($msgResult['success']) {
                    foreach ($msgResult['data'] as $msgData) {
                        $attachment = $msgData['attachments']['data'][0] ?? null;
                        $attachmentUrl = null;
                        $attachmentType = null;

                        if ($attachment) {
                            $attachmentUrl = $attachment['payload']['url'] ??
                                $attachment['image_data']['url'] ??
                                $attachment['video_data']['url'] ?? null;
                            $attachmentType = $this->mapAttachmentType($attachment['type'] ?? null);
                        }

                        $conversation->messages()->updateOrCreate(
                            ['external_id' => $msgData['id']],
                            [
                                'content' => $msgData['message'] ?? '',
                                'is_from_me' => ($msgData['from']['id'] == $account->provider_account_id),
                                'sent_at' => \Carbon\Carbon::parse($msgData['created_time']),
                                'attachment_url' => $attachmentUrl,
                                'attachment_type' => $attachmentType,
                            ]
                        );
                    }

                    // Recalculate unread count after sync
                    $unreadCount = $conversation->messages()
                        ->where('is_from_me', false)
                        ->whereNull('read_at')
                        ->count();
                    $conversation->update(['unread_count' => $unreadCount]);
                }
            }
        } else {
            Log::error("SyncMessagesJob: Facebook sync failed", $this->getLogContext([
                'error' => $result['error'] ?? 'Unknown',
                'account_id' => $account->id
            ]));
        }
    }

    protected function syncMockMessages($account)
    {
        // Check if we already have conversations for this account
        if ($account->conversations()->exists()) {
            return;
        }

        // Log::info("SyncMessagesJob: Creating mock data for account {$account->id}");

        $mockData = [
            [
                'external_id' => 'mock_conv_' . $account->id . '_1',
                'participant_name' => 'Demo User 1',
                'participant_avatar' => 'https://i.pravatar.cc/150?u=demo1',
                'messages' => [
                    ['content' => 'Hello! This is a demo message from the Unified Chat system.', 'is_from_me' => false],
                    ['content' => 'Hi! I can see this message in real-time.', 'is_from_me' => true],
                ]
            ]
        ];

        foreach ($mockData as $data) {
            $conversation = Conversation::updateOrCreate(
                ['social_account_id' => $account->id, 'external_id' => $data['external_id']],
                [
                    'participant_name' => $data['participant_name'],
                    'participant_avatar' => $data['participant_avatar'],
                    'platform' => $account->provider,
                    'last_message_at' => now(),
                ]
            );

            foreach ($data['messages'] as $msg) {
                $conversation->messages()->updateOrCreate(
                    ['content' => $msg['content'], 'sent_at' => now()->subMinutes(rand(1, 60))],
                    ['is_from_me' => $msg['is_from_me']]
                );
            }
        }
    }

    protected function mapAttachmentType($fbType)
    {
        if (!$fbType)
            return 'file';
        $fbType = strtolower($fbType);
        if (str_contains($fbType, 'image'))
            return 'image';
        if (str_contains($fbType, 'video'))
            return 'video';
        if (str_contains($fbType, 'audio'))
            return 'audio';
        return 'file';
    }
}
