<?php

namespace App\Jobs;

use App\Models\Media;
use App\Services\Media\MediaProcessingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ProcessMediaUpload implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private readonly int $mediaId)
    {
        $this->onQueue('media');
    }

    public function handle(MediaProcessingService $processingService): void
    {
        $media = Media::findOrFail($this->mediaId);

        $media->update(['status' => 'processing', 'error_message' => null]);

        try {
            $result = $processingService->process($media);

            $media->update([
                'status' => 'ready',
                'optimized_path' => $result->optimizedPath,
                'thumbnail_path' => $result->thumbnailPath,
                'metadata' => $result->metadata,
            ]);
        } catch (Throwable $exception) {
            $media->update([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }
}
