<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ClientSignal implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $conversationId;
    public $data;
    public $senderId;

    public function __construct($conversationId, $data, $senderId)
    {
        $this->conversationId = $conversationId;
        $this->data = $data;
        $this->senderId = $senderId;
    }

    public function broadcastOn()
    {
        return [
            new PrivateChannel('chat.' . $this->conversationId)
        ];
    }


    public function broadcastAs()
    {
        return 'client.signal';
    }
}
