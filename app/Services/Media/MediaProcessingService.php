<?php

namespace App\Services\Media;

use App\Models\Media;
use App\Services\Media\DTOs\ProcessedMediaResult;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class MediaProcessingService
{
    public function __construct(
        private readonly ImageProcessor $imageProcessor,
        private readonly VideoProcessor $videoProcessor
    ) {
    }

    public function process(Media $media): ProcessedMediaResult
    {
        $disk = $media->disk ?? config('filesystems.default');
        $originalPath = $media->path ?? $media->original_path;

        if (! $originalPath || ! Storage::disk($disk)->exists($originalPath)) {
            throw new InvalidArgumentException("Media file {$originalPath} not found.");
        }

        return $media->type === 'video'
            ? $this->videoProcessor->process($disk, $originalPath, $media->id)
            : $this->imageProcessor->process($disk, $originalPath, $media->id);
    }
}
