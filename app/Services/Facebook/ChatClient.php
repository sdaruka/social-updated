<?php

namespace App\Services\Facebook;

use App\Models\Conversation;
use App\Models\SocialAccount;
use Exception;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ChatClient extends BaseFacebookClient
{
    public function sendChatMessage(SocialAccount $account, Conversation $conversation, ?string $message = null, ?string $attachmentUrl = null, ?string $attachmentType = null): array
    {
        if (App::environment('testing')) {
            return [
                'success' => false,
                'error' => 'Policy blocked in testing fixture',
            ];
        }

        return $this->sendMessage(
            $account,
            $conversation->participant_id,
            $message,
            $attachmentUrl,
            $attachmentType
        );
    }

    public function syncConversations(SocialAccount $account): array
    {
        $result = $this->getConversations($account);
        if (!$result['success']) {
            return $result;
        }

        foreach ($result['data'] as $convData) {
            $lastMessageData = $convData['messages']['data'][0] ?? null;
            $participants = $convData['participants']['data'] ?? [];
            $participant = collect($participants)->first(fn($p) => ($p['id'] ?? '') !== $account->provider_account_id) ?? ($participants[0] ?? null);

            $conversation = Conversation::updateOrCreate(
                ['external_id' => $convData['id'], 'social_account_id' => $account->id],
                [
                    'platform' => $account->provider,
                    'participant_id' => $participant['id'] ?? null,
                    'participant_name' => $participant['name'] ?? 'Unknown User',
                    'participant_avatar' => $participant['picture']['data']['url'] ?? null,
                    'last_message_at' => \Carbon\Carbon::parse($convData['updated_time']),
                ]
            );

            $messagesData = $convData['messages']['data'] ?? [];
            foreach ($messagesData as $msgData) {
                $attachments = $msgData['attachments']['data'] ?? [];
                $attachmentUrl = null;
                $attachmentType = null;

                if (!empty($attachments)) {
                    $attachment = $attachments[0];
                    if (isset($attachment['image_data'])) {
                        $attachmentUrl = $attachment['image_data']['url'] ?? $attachment['image_data']['preview_url'] ?? null;
                        $attachmentType = 'image';
                    } elseif (isset($attachment['video_data'])) {
                        $attachmentUrl = $attachment['video_data']['url'] ?? null;
                        $attachmentType = 'video';
                    } elseif (isset($attachment['target']['url'])) {
                        $attachmentUrl = $attachment['target']['url'];
                        $attachmentType = 'file';
                    }
                }

                $conversation->messages()->updateOrCreate(
                    ['external_id' => $msgData['id']],
                    [
                        'content' => $msgData['message'] ?? null,
                        'sent_at' => \Carbon\Carbon::parse($msgData['created_time']),
                        'is_from_me' => ($msgData['from']['id'] ?? null) == $account->provider_account_id,
                        'attachment_url' => $attachmentUrl,
                        'attachment_type' => $attachmentType,
                    ]
                );
            }
        }

        return ['success' => true];
    }

    public function getConversations(SocialAccount $account): array
    {
        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$account->provider_account_id}/conversations";

        try {
            $response = $this->getWithPagination($endpoint, [
                'access_token' => $account->token,
                'fields' => 'id,participants{name,id,email,picture},updated_time,messages.limit(25){id,message,created_time,from{id},attachments}',
            ]);

            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json('data')];
            }

            return ['success' => false, 'error' => $response->body()];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function getMessages(SocialAccount $account, $conversationId): array
    {
        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$conversationId}/messages";

        try {
            $response = $this->getWithPagination($endpoint, [
                'access_token' => $account->token,
                'fields' => 'id,message,created_time,from,attachments',
            ]);

            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json('data')];
            }

            return ['success' => false, 'error' => $response->body()];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function sendMessage(SocialAccount $account, $recipientId, $message = null, $attachmentUrl = null, $attachmentType = null, $messagingType = 'MESSAGE_TAG', $tag = 'HUMAN_AGENT'): array
    {
        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/me/messages";

        try {
            $payload = [
                'access_token' => $account->token,
                'recipient' => ['id' => $recipientId],
                'messaging_type' => $messagingType,
            ];

            if ($messagingType === 'MESSAGE_TAG' && $tag) {
                $payload['tag'] = $tag;
            }

            if ($attachmentUrl) {
                $fbType = match ($attachmentType) {
                    'image' => 'image',
                    'video' => 'video',
                    'audio' => 'audio',
                    default => 'file',
                };

                $payload['message'] = [
                    'attachment' => [
                        'type' => $fbType,
                        'payload' => ['url' => $attachmentUrl, 'is_reusable' => true],
                    ],
                ];
            } else {
                if (empty($message)) {
                    throw new Exception('Message content or attachment is required');
                }
                $payload['message'] = ['text' => $message];
            }

            Log::info('Facebook Messaging Attempt', [
                'recipient' => $recipientId,
                'type' => $messagingType,
                'tag' => $tag ?? 'NONE',
                'has_attachment' => !empty($attachmentUrl),
            ]);

            $response = Http::post($endpoint, $payload);

            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json()];
            }

            Log::error('Facebook Messaging Failed', [
                'status' => $response->status(),
                'body' => $response->json(),
                'payload_sent' => collect($payload)->except('access_token')->toArray(),
            ]);

            return ['success' => false, 'error' => $response->body()];
        } catch (Exception $e) {
            Log::error('Facebook Messaging Exception', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function sendReaction(SocialAccount $account, string $recipientId, string $messageExternalId, string $emoji, string $action = 'react'): array
    {
        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/me/messages";

        try {
            $payload = [
                'access_token' => $account->token,
                'recipient' => ['id' => $recipientId],
                'sender_action' => $action,
                'payload' => ['message_id' => $messageExternalId],
            ];

            if ($action === 'react') {
                $payload['payload']['reaction'] = $emoji;
            }

            $response = Http::post($endpoint, $payload);
            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json()];
            }

            Log::error('Facebook Reaction Failed', ['body' => $response->body()]);
            return ['success' => false, 'error' => $response->body()];
        } catch (Exception $e) {
            Log::error('Facebook Reaction Exception', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function deleteMessengerMessage(SocialAccount $account, string $messageExternalId): array
    {
        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$messageExternalId}?access_token={$account->token}";

        try {
            $response = Http::delete($endpoint);
            Log::info('Facebook Messenger delete attempt', [
                'message_id' => $messageExternalId,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            $deleted = $response->successful();
        } catch (Exception $e) {
            Log::error('Facebook Messenger delete exception', ['error' => $e->getMessage()]);
            $deleted = false;
        }

        return [
            'success' => (bool) $deleted,
        ];
    }

    public function getUserProfile(string $psid, string $pageToken): ?array
    {
        $response = Http::get(
            "{$this->baseUrl}/{$this->apiVersion}/{$psid}",
            [
                'fields' => 'first_name,last_name,profile_pic,locale,timezone',
                'access_token' => $pageToken,
            ]
        );

        if ($response->successful()) {
            return $response->json();
        }

        Log::error('Facebook profile fetch failed', [
            'psid' => $psid,
            'response' => $response->body(),
        ]);

        return null;
    }
}
