<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageRead implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $conversation_id;
    public $message_id;
    public $read_at;

    /**
     * Create a new event instance.
     */
    public function __construct($conversation_id, $message_id = null, $read_at = null)
    {
        $this->conversation_id = $conversation_id;
        $this->message_id = $message_id;
        $this->read_at = $read_at ?? now();
    }

    /**
     * Get the channels the event should broadcast on.
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('chat.' . $this->conversation_id),
        ];
    }

    public function broadcastAs()
    {
        return 'message.read';
    }
}
