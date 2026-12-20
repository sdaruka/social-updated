<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CallInitiated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $callingUserId;
    public $recipientId;
    public $conversationId;
    public $callerName;
    public $callerAvatar;

    /**
     * Create a new event instance.
     *
     * @return void
     */
    public function __construct($callingUserId, $recipientId, $conversationId, $callerName, $callerAvatar)
    {
        $this->callingUserId = $callingUserId;
        $this->recipientId = $recipientId;
        $this->conversationId = $conversationId;
        $this->callerName = $callerName;
        $this->callerAvatar = $callerAvatar;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return \Illuminate\Broadcasting\Channel|array
     */
    public function broadcastOn()
    {
        return [
            new PrivateChannel('chat.' . $this->conversationId)
        ];
    }


    public function broadcastAs()
    {
        return 'call.initiated';
    }
}
