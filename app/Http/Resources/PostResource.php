<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'status' => $this->status,
            'scheduled_at' => $this->scheduled_at,
            'platforms' => $this->platforms,
            'platform_accounts' => $this->platform_accounts,
            'title' => $this->title,
            'computed_title' => $this->computed_title,
            'content' => $this->content,
            'hashtags' => $this->hashtags,
            'versions' => $this->versions,
            'results' => $this->results,
            'thumbnail_url' => $this->thumbnail_url,
            'media' => MediaResource::collection($this->whenLoaded('media')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

