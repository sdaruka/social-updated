<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class RepurposeJobResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'media_id' => $this->media_id,
            'status' => $this->status,
            'platforms' => $this->platforms,
            'progress_percentage' => $this->progress_percentage,
            'total_cost' => $this->total_cost,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'error' => $this->error,
            'metadata' => $this->metadata,
            'assets' => $this->assets->map(function ($asset) {
                $disk = $this->media?->disk ?? 'public';
                $url = $asset->path ? Storage::disk($disk)->url($asset->path) : null;

                return [
                    'id' => $asset->id,
                    'platform' => $asset->platform,
                    'type' => $asset->type,
                    'path' => $asset->path,
                    'url' => $url,
                    'mime_type' => $asset->mime_type,
                    'size_bytes' => $asset->size_bytes,
                    'metadata' => $asset->metadata,
                ];
            }),
            'progress' => $this->progress->map(fn ($item) => [
                'step' => $item->step_name,
                'status' => $item->status,
                'message' => $item->message,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
