<?php

namespace App\Jobs\Repurpose;

use App\Models\RepurposeJob;
use App\Services\Repurpose\RepurposeProgressService;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Throwable;

class RepurposeOrchestratorJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, Batchable;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 600;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying the job.
     */
    public int $backoff = 60;

    public function __construct(private readonly int $repurposeJobId)
    {
        $this->onQueue('media');
    }

    public function handle(RepurposeProgressService $progress): void
    {
        $job = RepurposeJob::findOrFail($this->repurposeJobId);

        Log::channel('repurpose')->info('Repurpose orchestrator started', [
            'job_id' => $job->id,
            'tenant_id' => $job->tenant_id,
            'user_id' => $job->user_id,
        ]);

        try {
            $progress->mark($job, 'orchestrate', 'running', null, 2);

            Bus::chain([
                new TranscribeVideoJob($job->id),
                new GenerateCaptionsJob($job->id),
                new GenerateSubtitlesJob($job->id),
                new CropVideoJob($job->id),
                new GenerateThumbnailJob($job->id),
                new FinalizeRepurposeJob($job->id),
            ])->dispatch();

            $progress->mark($job, 'orchestrate', 'completed', null, 5);

            Log::channel('repurpose')->info('Repurpose orchestrator completed', [
                'job_id' => $job->id,
            ]);
        } catch (Throwable $e) {
            Log::channel('repurpose')->error('Repurpose orchestrator failed', [
                'job_id' => $job->id,
                'error' => $e->getMessage(),
            ]);

            $progress->fail($job, 'orchestrate', $e->getMessage());
            throw $e;
        }
    }
}
