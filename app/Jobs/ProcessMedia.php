<?php

namespace App\Jobs;

use App\Models\Media;
use App\Events\MediaProcessed;
use App\Events\MediaProcessingProgress;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProcessMedia implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $media;
    public $timeout = 3600;

    public function __construct(Media $media)
    {
        $this->media = $media;
    }

    public function handle(\App\Services\Media\MediaProcessingService $service): void
    {
        try {
            $this->media->update(['status' => 'processing']);
            $result = $service->process($this->media);

            if ($result) {
                $this->media->update([
                    'status' => 'processed',
                    'optimized_path' => $result->optimizedPath,
                    'thumbnail_path' => $result->thumbnailPath,
                    'metadata' => array_merge($this->media->metadata ?? [], $result->metadata),
                    'processed_at' => now(),
                ]);

                MediaProcessed::dispatch($this->media);
            } else {
                $this->media->update(['status' => 'failed', 'error_message' => 'Processing service returned empty result.']);
                MediaProcessed::dispatch($this->media, "Processing failed.");
            }
        } catch (\Exception $e) {
            Log::error("ProcessMedia Job failed for Media #{$this->media->id}: " . $e->getMessage());
            $this->media->update([
                'status' => 'failed',
                'error_message' => $e->getMessage()
            ]);
            MediaProcessed::dispatch($this->media, "Exception: " . $e->getMessage());
        }
    }
}
