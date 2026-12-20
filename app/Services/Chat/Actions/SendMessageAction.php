<?php

namespace App\Services\Chat\Actions;

use App\Exceptions\Domain\ThirdPartyApiException;
use App\Models\Conversation;
use App\Models\User;
use App\Services\Facebook\ChatClient;
use App\Support\Observability\ObservabilityContext;
use Illuminate\Support\Facades\Log;

class SendMessageAction
{
    use \App\Traits\SanitizesUtf8;

    public function __construct(private readonly ChatClient $chatClient)
    {
    }

    public function handle(User $user, int $conversationId, array $data): ?array
    {
        $content = isset($data['content']) ? strip_tags($data['content']) : null;
        $attachment = $data['attachment'] ?? null;
        $attachmentUrl = $data['attachment_url'] ?? null;
        $attachmentType = $data['attachment_type'] ?? null;

        if (!$content && !$attachment && !$attachmentUrl) {
            return ['success' => false, 'error' => 'Message required', 'status' => 422];
        }

        $conversation = Conversation::with('socialAccount')->findOrFail($conversationId);
        $context = ObservabilityContext::context([
            'conversation_id' => $conversation->id,
            'account_id' => $conversation->social_account_id,
            'provider' => $conversation->platform,
            'user_id' => $user->id,
        ]);
        if (!$user->hasAccessToAccount($conversation->social_account_id)) {
            return null;
        }

        try {
            if ($attachment) {
                $path = $attachment->store('chat-attachments', 'public');
                $attachmentUrl = asset('storage/' . $path);
                $mime = $attachment->getMimeType();
                $attachmentType = $this->determineAttachmentType($mime, $path);
            }

            $externalMessageId = null;
            if (in_array($conversation->platform, ['facebook', 'instagram'])) {
                $result = $this->chatClient->sendChatMessage($conversation->socialAccount, $conversation, $content, $attachmentUrl, $attachmentType);
                if (!$result['success']) {
                    $message = (string) ($result['error'] ?? 'Provider error');
                    $isPolicy = str_contains(strtolower($message), 'policy');
                    throw ThirdPartyApiException::providerFailure(
                        'meta',
                        $message,
                        $isPolicy ? 'THIRD_PARTY_POLICY_BLOCKED' : 'THIRD_PARTY_API_FAILED',
                        502,
                        !$isPolicy,
                        ['platform' => $conversation->platform]
                    );
                }
                $externalMessageId = $result['data']['message_id'] ?? null;
            } else {
                $externalMessageId = 'local_' . uniqid();
            }

            $message = $conversation->messages()->create([
                'external_id' => $externalMessageId,
                'content' => $content,
                'attachment_url' => $attachmentUrl,
                'attachment_type' => $attachmentType,
                'is_from_me' => true,
                'sent_at' => now(),
                'reply_to_id' => $data['reply_to_id'] ?? null,
            ]);

            $conversation->update(['last_message_at' => now()]);
            broadcast(new \App\Events\MessageSent($message))->toOthers();
            $message->load('parentMessage');

            // Sanitize response
            return ['success' => true, 'data' => $this->sanitizeDataUtf8($message)];

        } catch (ThirdPartyApiException $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'error_code' => $e->errorCode(),
                'provider' => $e->provider(),
                'retryable' => $e->retryable(),
                'status' => $e->status(),
            ];
        } catch (\Throwable $e) {
            Log::error('Chat send action error', array_merge($context, [
                'error' => $e->getMessage(),
            ]));
            return ['success' => false, 'error' => 'Server error', 'status' => 500];
        }
    }

    protected function determineAttachmentType($mime, &$path): string
    {
        if (str_starts_with($mime, 'image/'))
            return 'image';

        if (str_starts_with($mime, 'video/') || str_starts_with($mime, 'audio/')) {
            if (str_contains($mime, 'webm')) {
                // FFmpeg conversion logic for Meta compatibility
                $mp3Path = str_replace(['.webm', '.bin'], '.mp3', $path);
                $fullWebmPath = storage_path('app/public/' . $path);
                $fullMp3Path = storage_path('app/public/' . $mp3Path);

                exec("nice -n 10 ffmpeg -threads 1 -i \"$fullWebmPath\" -vn -ab 128k \"$fullMp3Path\" 2>&1", $output, $returnCode);

                if ($returnCode === 0) {
                    $path = $mp3Path;
                    return 'audio';
                }
            }
            return str_starts_with($mime, 'video/') ? 'video' : 'audio';
        }

        return 'file';
    }
}
