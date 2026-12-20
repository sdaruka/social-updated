<?php

namespace App\Jobs\Repurpose;

use App\Models\RepurposeJob;
use App\Services\Repurpose\RepurposeProgressService;
use App\Services\Repurpose\SpeechToTextService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class TranscribeVideoJob implements ShouldQueue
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
    public array $backoff = [30, 60];

    public function __construct(private readonly int $repurposeJobId)
    {
        $this->onQueue('ai');
    }

    public function handle(SpeechToTextService $speech, RepurposeProgressService $progress): void
    {
        $job = RepurposeJob::findOrFail($this->repurposeJobId);

        Log::channel('repurpose')->info('Transcribing video', [
            'job_id' => $job->id,
            'media_id' => $job->media_id,
        ]);

        try {
            $result = $speech->transcribe($job->media);
            if (!($result['success'] ?? false)) {
                $errorMsg = (string) ($result['error'] ?? 'Transcription failed.');
                Log::channel('repurpose')->warning('Transcription failed', [
                    'job_id' => $job->id,
                    'error' => $errorMsg,
                ]);
                $progress->fail($job, 'transcribe', $errorMsg);
                return;
            }

            $job->setMeta('transcript', $result['text'] ?? '');
            $job->setMeta('transcription_provider', $result['provider'] ?? null);
            $job->setMeta('transcription_model', $result['model'] ?? null);
            $job->save();

            Log::channel('repurpose')->info('Video transcribed successfully', [
                'job_id' => $job->id,
                'transcript_length' => strlen($result['text'] ?? ''),
            ]);

            $progress->mark($job, 'transcribe', 'completed', null, 25);
        } catch (Throwable $e) {
            Log::channel('repurpose')->error('Transcription failed with exception', [
                'job_id' => $job->id,
                'error' => $e->getMessage(),
            ]);

            $progress->fail($job, 'transcribe', $e->getMessage());
            throw $e;
        }
    }
}
