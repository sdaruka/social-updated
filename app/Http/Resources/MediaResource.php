<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MediaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'filename' => $this->filename,
            'path' => $this->path,
            'url' => $this->url,
            'mime_type' => $this->mime_type,
            'type' => $this->type,
            'status' => $this->status,
            'size' => $this->size,
            'duration' => $this->duration,
            'thumbnail_path' => $this->thumbnail_path,
            'optimized_path' => $this->optimized_path,
            'thumbnail_url' => $this->thumbnail_url,
            'is_processed' => $this->is_processed,
            'watermark_text' => $this->watermark_text,
            'metadata' => $this->metadata,
            'error_message' => $this->error_message,
            'processed_at' => $this->processed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

