<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use App\Models\Media;

class MediaProcessingProgress implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $mediaId;
    public $percentage;
    public $userId;

    public function __construct($mediaId, $percentage, $userId)
    {
        $this->mediaId = $mediaId;
        $this->percentage = $percentage;
        $this->userId = $userId;
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('media.' . $this->userId),
        ];
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->mediaId,
            'percentage' => $this->percentage,
        ];
    }
}
