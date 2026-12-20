<?php

namespace App\Jobs\Repurpose;

use App\Models\RepurposeAsset;
use App\Models\RepurposeJob;
use App\Services\Repurpose\RepurposeProgressService;
use App\Services\Repurpose\SubtitleService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateSubtitlesJob implements ShouldQueue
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
        $this->onQueue('ai');
    }

    public function handle(SubtitleService $subtitles, RepurposeProgressService $progress): void
    {
        $job = RepurposeJob::findOrFail($this->repurposeJobId);

        Log::channel('repurpose')->info('Generating subtitles', [
            'job_id' => $job->id,
        ]);

        try {
            $transcript = (string) ($job->metadata['transcript'] ?? '');
            if ($transcript === '') {
                $errorMsg = 'Transcript missing for subtitles.';
                Log::channel('repurpose')->warning($errorMsg, ['job_id' => $job->id]);
                $progress->fail($job, 'subtitles', $errorMsg);
                return;
            }

            $duration = (int) ($job->media?->duration ?? 0);
            $srt = $subtitles->generateSrt($transcript, $duration > 0 ? $duration : null);

            $path = 'repurpose/subtitles/repurpose_' . $job->id . '.srt';
            Storage::disk('public')->put($path, $srt);

            RepurposeAsset::create([
                'repurpose_job_id' => $job->id,
                'platform' => 'all',
                'type' => 'subtitle',
                'path' => $path,
                'mime_type' => 'text/plain',
                'size_bytes' => strlen($srt),
            ]);

            Log::channel('repurpose')->info('Subtitles generated successfully', [
                'job_id' => $job->id,
                'path' => $path,
            ]);

            $progress->mark($job, 'subtitles', 'completed', null, 65);
        } catch (Throwable $e) {
            Log::channel('repurpose')->error('Subtitle generation failed', [
                'job_id' => $job->id,
                'error' => $e->getMessage(),
            ]);

            $progress->fail($job, 'subtitles', $e->getMessage());
            throw $e;
        }
    }
}
