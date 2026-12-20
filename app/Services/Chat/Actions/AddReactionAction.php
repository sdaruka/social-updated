<?php

namespace App\Services\Chat\Actions;

use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\User;
use App\Services\Facebook\ChatClient;
use Illuminate\Support\Facades\Log;

class AddReactionAction
{
    use \App\Traits\SanitizesUtf8;

    public function __construct(private readonly ChatClient $chatClient)
    {
    }

    public function handle(User $user, int $conversationId, int $messageId, string $emoji): ?array
    {
        $message = Message::with('conversation.socialAccount')->findOrFail($messageId);
        $conversation = $message->conversation;

        if ((int) $message->conversation_id !== $conversationId) {
            return null;
        }

        if (!$user->hasAccessToAccount($conversation->social_account_id)) {
            return null;
        }

        $existing = MessageReaction::where('message_id', $messageId)
            ->where('user_id', $user->id)
            ->where('emoji', $emoji)
            ->first();

        $action = 'added';
        if ($existing) {
            $existing->delete();
            $action = 'removed';
        } else {
            MessageReaction::create([
                'message_id' => $messageId,
                'user_id' => $user->id,
                'emoji' => $emoji,
            ]);
        }

        // Sync IG reactions
        if ($conversation->platform === 'instagram' && $message->external_id) {
            try {
                $this->chatClient->sendReaction(
                    $conversation->socialAccount,
                    $conversation->participant_id,
                    $message->external_id,
                    $emoji,
                    ($action === 'added') ? 'react' : 'unreact'
                );
            } catch (\Exception $e) {
                Log::error("Reaction sync failed: " . $e->getMessage());
            }
        }

        $reactions = MessageReaction::where('message_id', $messageId)
            ->get()
            ->groupBy('emoji')
            ->map(fn($g) => ['emoji' => $g->first()->emoji, 'count' => $g->count()])
            ->values();

        broadcast(new \App\Events\MessageReacted($conversation->id, $messageId, $reactions))->toOthers();

        return $this->sanitizeDataUtf8([
            'action' => $action,
            'reactions' => $reactions,
        ]);
    }
}
