<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Controllers\Api\AttachmentProxyController;

class SocialAccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $metadata = is_array($this->metadata) ? $this->metadata : [];
        $stats = is_array($metadata['stats'] ?? null) ? $metadata['stats'] : [];
        $streamKey = (string) ($metadata['live_stream_key'] ?? '');

        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'provider_account_id' => $this->provider_account_id,
            'name' => $this->name,
            'avatar' => AttachmentProxyController::proxify($this->avatar),
            'is_active' => (bool) $this->is_active,
            'follower_count' => (int) ($stats['follower_count'] ?? 0),
            'metadata' => [
                'live_server_url' => (string) ($metadata['live_server_url'] ?? ''),
                'live_share_url' => (string) ($metadata['live_share_url'] ?? ''),
                'has_live_stream_key' => $streamKey !== '',
            ],
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

