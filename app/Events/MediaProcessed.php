<?php

namespace App\Events;

use App\Models\Media;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MediaProcessed implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $media;
    public $errorMessage;

    /**
     * Create a new event instance.
     */
    public function __construct(Media $media, ?string $errorMessage = null)
    {
        $this->media = $media;
        $this->errorMessage = $errorMessage;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('media.' . $this->media->user_id),
        ];
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->media->id,
            'thumbnail_url' => $this->media->thumbnail_url,
            'url' => $this->media->url,
            'type' => $this->media->type,
            'filename' => $this->media->filename,
            'size' => $this->media->size,
            'is_processed' => true,
            'error' => $this->errorMessage,
        ];
    }



    /**
     * Determine if this event should be broadcast.
     */
    public function broadcastWhen(): bool
    {
        return true;
    }
}
