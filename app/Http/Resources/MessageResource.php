<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Controllers\Api\AttachmentProxyController;

class MessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'external_id' => $this->external_id,
            'content' => $this->content,
            'attachment_url' => AttachmentProxyController::proxify($this->attachment_url),
            'attachment_type' => $this->attachment_type,
            'type' => $this->type,
            'is_from_me' => $this->is_from_me,
            'sent_at' => $this->sent_at,
            'read_at' => $this->read_at,
            'delivered_at' => $this->delivered_at,
            'is_deleted' => $this->is_deleted,
            'reply_to_id' => $this->reply_to_id,
            'is_auto_response' => $this->is_auto_response,
            'ai_confidence' => $this->ai_confidence,
            'ai_model' => $this->ai_model,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

