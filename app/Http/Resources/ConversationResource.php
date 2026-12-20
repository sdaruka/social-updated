<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\SocialAccountResource;
use App\Http\Controllers\Api\AttachmentProxyController;

class ConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'social_account_id' => $this->social_account_id,
            'external_id' => $this->external_id,
            'participant_id' => $this->participant_id,
            'participant_name' => $this->participant_name,
            'participant_avatar' => AttachmentProxyController::proxify($this->participant_avatar),
            'platform' => $this->platform,
            'social_account' => new SocialAccountResource($this->whenLoaded('socialAccount')),
            'last_message_at' => $this->last_message_at,
            'participant_email' => $this->participant_email,
            'participant_phone' => $this->participant_phone,
            'participant_location' => $this->participant_location,
            'notes' => $this->notes,
            'tags' => $this->tags,
            'is_archived' => $this->is_archived,
            'unread_count' => $this->unread_count,
            'last_message' => new MessageResource($this->whenLoaded('lastMessage')),
            'profile_url' => $this->profile_url,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

