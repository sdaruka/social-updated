<?php

namespace App\Jobs\Repurpose;

use App\Models\RepurposeAsset;
use App\Models\RepurposeJob;
use App\Services\Media\Actions\ExtractVideoFramesAction;
use App\Services\Repurpose\RepurposeProgressService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateThumbnailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 300;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 2;

    /**
     * The number of seconds to wait before retrying the job.
     */
    public array $backoff = [30, 60];

    public function __construct(private readonly int $repurposeJobId)
    {
        $this->onQueue('media');
    }

    public function handle(ExtractVideoFramesAction $frames, RepurposeProgressService $progress): void
    {
        $job = RepurposeJob::findOrFail($this->repurposeJobId);

        Log::channel('repurpose')->info('Generating thumbnail', [
            'job_id' => $job->id,
        ]);

        try {
            $extracted = $frames->execute($job->media, 1);
            $first = $extracted[0] ?? null;
            if (!$first || empty($first['path'])) {
                $errorMsg = 'Failed to extract thumbnail frame.';
                Log::channel('repurpose')->warning($errorMsg, ['job_id' => $job->id]);
                $progress->fail($job, 'thumbnail', $errorMsg);
                return;
            }

            $disk = $job->media?->disk ?? 'public';
            $path = (string) $first['path'];
            $size = Storage::disk($disk)->exists($path) ? Storage::disk($disk)->size($path) : 0;

            RepurposeAsset::create([
                'repurpose_job_id' => $job->id,
                'platform' => 'all',
                'type' => 'thumbnail',
                'path' => $path,
                'mime_type' => 'image/jpeg',
                'size_bytes' => $size,
                'metadata' => ['timestamp' => $first['timestamp'] ?? null],
            ]);

            Log::channel('repurpose')->info('Thumbnail generated successfully', [
                'job_id' => $job->id,
                'path' => $path,
            ]);

            $progress->mark($job, 'thumbnail', 'completed', null, 95);
        } catch (Throwable $e) {
            Log::channel('repurpose')->error('Thumbnail generation failed', [
                'job_id' => $job->id,
                'error' => $e->getMessage(),
            ]);

            $progress->fail($job, 'thumbnail', $e->getMessage());
            throw $e;
        }
    }
}
