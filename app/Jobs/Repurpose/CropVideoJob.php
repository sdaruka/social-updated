<?php

namespace App\Jobs\Repurpose;

use App\Models\RepurposeAsset;
use App\Models\RepurposeJob;
use App\Services\Repurpose\RepurposeProgressService;
use App\Services\Repurpose\VideoTransformService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CropVideoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 600;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 2;

    /**
     * The number of seconds to wait before retrying the job.
     */
    public array $backoff = [60, 120];

    public function __construct(private readonly int $repurposeJobId)
    {
        $this->onQueue('media');
    }

    public function handle(VideoTransformService $transform, RepurposeProgressService $progress): void
    {
        $job = RepurposeJob::findOrFail($this->repurposeJobId);

        Log::channel('repurpose')->info('Transforming video', [
            'job_id' => $job->id,
            'platforms' => implode(', ', $job->platforms),
        ]);

        try {
            $outputs = $transform->transform($job->media, (array) $job->platforms);

            foreach ($outputs as $platform => $path) {
                $disk = $job->media?->disk ?? 'public';
                $size = Storage::disk($disk)->exists($path) ? Storage::disk($disk)->size($path) : 0;
                $mime = 'video/mp4';

                RepurposeAsset::create([
                    'repurpose_job_id' => $job->id,
                    'platform' => (string) $platform,
                    'type' => 'video',
                    'path' => $path,
                    'mime_type' => $mime,
                    'size_bytes' => $size,
                ]);

                Log::channel('repurpose')->info('Video transformed for platform', [
                    'job_id' => $job->id,
                    'platform' => $platform,
                    'path' => $path,
                ]);
            }

            $progress->mark($job, 'transform', 'completed', null, 85);
        } catch (Throwable $e) {
            Log::channel('repurpose')->error('Video transformation failed', [
                'job_id' => $job->id,
                'error' => $e->getMessage(),
            ]);

            $progress->fail($job, 'transform', $e->getMessage());
            throw $e;
        }
    }
}
