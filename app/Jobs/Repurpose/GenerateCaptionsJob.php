<?php

namespace App\Jobs\Repurpose;

use App\Models\RepurposeJob;
use App\Services\AI\ModelPricingService;
use App\Services\AI\QuotaService;
use App\Services\Repurpose\CaptionService;
use App\Services\Repurpose\RepurposeProgressService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateCaptionsJob implements ShouldQueue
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

    public function handle(
        CaptionService $captions,
        RepurposeProgressService $progress,
        ModelPricingService $pricing,
        QuotaService $quota
    ): void {
        $job = RepurposeJob::findOrFail($this->repurposeJobId);

        Log::channel('repurpose')->info('Generating captions', [
            'job_id' => $job->id,
            'platforms' => implode(', ', $job->platforms),
        ]);

        try {
            $transcript = (string) ($job->metadata['transcript'] ?? '');
            if ($transcript === '') {
                $transcript = 'Generate a caption based on the video content.';
            }

            $captionPayload = [];
            $hashtagsPayload = [];
            $totalCost = 0.0;

            foreach ((array) $job->platforms as $platform) {
                $result = $captions->generate($transcript, (string) $platform);
                if (!($result['success'] ?? false)) {
                    $errorMsg = (string) ($result['error'] ?? 'Caption generation failed.');
                    Log::channel('repurpose')->warning('Caption generation failed for platform', [
                        'job_id' => $job->id,
                        'platform' => $platform,
                        'error' => $errorMsg,
                    ]);
                    $progress->fail($job, 'captions', $errorMsg);
                    return;
                }

                $captionPayload[$platform] = (string) ($result['caption'] ?? '');
                $hashtagsPayload[$platform] = (array) ($result['hashtags'] ?? []);

                $estimate = $pricing->estimateTextCost(
                    $result['model'] ?? null,
                    $result['provider'] ?? null,
                    (array) ($result['usage'] ?? []),
                    $transcript,
                    $captionPayload[$platform]
                );

                $totalCost += (float) ($estimate['cost'] ?? 0);
                if ($job->user) {
                    $quota->recordUsage(
                        $job->user,
                        (string) ($result['provider'] ?? 'ai'),
                        (string) ($result['model'] ?? 'unknown'),
                        (int) ($estimate['total_tokens'] ?? 0),
                        (float) ($estimate['cost'] ?? 0)
                    );
                }
            }

            $job->setMeta('captions', $captionPayload);
            $job->setMeta('hashtags', $hashtagsPayload);

            // Use atomic update to prevent race conditions in cost tracking
            DB::table('repurpose_jobs')
                ->where('id', $job->id)
                ->lockForUpdate()
                ->increment('total_cost', $totalCost);

            // Refresh the job model with updated cost
            $job->refresh();

            Log::channel('repurpose')->info('Captions generated successfully', [
                'job_id' => $job->id,
                'total_cost' => $totalCost,
            ]);

            $progress->mark($job, 'captions', 'completed', null, 45);
        } catch (Throwable $e) {
            Log::channel('repurpose')->error('Caption generation failed with exception', [
                'job_id' => $job->id,
                'error' => $e->getMessage(),
            ]);

            $progress->fail($job, 'captions', $e->getMessage());
            throw $e;
        }
    }
}
