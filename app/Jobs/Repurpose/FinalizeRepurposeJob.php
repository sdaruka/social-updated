<?php

namespace App\Jobs\Repurpose;

use App\Models\RepurposeJob;
use App\Services\Repurpose\RepurposeProgressService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class FinalizeRepurposeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 60;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 2;

    /**
     * The number of seconds to wait before retrying the job.
     */
    public array $backoff = [10, 30];

    public function __construct(private readonly int $repurposeJobId)
    {
        $this->onQueue('media');
    }

    public function handle(RepurposeProgressService $progress): void
    {
        $job = RepurposeJob::findOrFail($this->repurposeJobId);

        Log::channel('repurpose')->info('Finalizing repurpose job', [
            'job_id' => $job->id,
        ]);

        try {
            $progress->mark($job, 'finalize', 'running', null, 98);
            $progress->complete($job);
            $progress->mark($job, 'finalize', 'completed', null, 100);

            Log::channel('repurpose')->info('Repurpose job completed', [
                'job_id' => $job->id,
                'total_cost' => $job->total_cost,
            ]);
        } catch (Throwable $e) {
            Log::channel('repurpose')->error('Finalize failed', [
                'job_id' => $job->id,
                'error' => $e->getMessage(),
            ]);

            $progress->fail($job, 'finalize', $e->getMessage());
            throw $e;
        }
    }
}
