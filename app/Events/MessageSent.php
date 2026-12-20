<?php

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $message;

    /**
     * Create a new event instance.
     */
    public function __construct(Message $message)
    {
        $this->message = $message->load(['conversation.socialAccount.sharedWithUsers']);
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel('chat.' . $this->message->conversation_id),
        ];

        if ($this->message->conversation && $this->message->conversation->socialAccount) {
            $account = $this->message->conversation->socialAccount;

            // 1. Owner
            $channels[] = new PrivateChannel('App.Models.User.' . $account->user_id);

            // 2. Shared Users
            if ($account->sharedWithUsers) {
                foreach ($account->sharedWithUsers as $user) {
                    $channels[] = new PrivateChannel('App.Models.User.' . $user->id);
                }
            }
        }

        \Illuminate\Support\Facades\Log::channel('facebook_webhooks')->info("DEBUG_CH: Broadcasting MessageSent to channels: " . implode(', ', array_map(fn($c) => $c->name, $channels)));

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }
}
