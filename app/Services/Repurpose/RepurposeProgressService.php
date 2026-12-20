<?php

namespace App\Services\Repurpose;

use App\Models\RepurposeJob;
use App\Models\RepurposeJobProgress;

class RepurposeProgressService
{
    public function mark(RepurposeJob $job, string $step, string $status, ?string $message = null, ?int $percent = null): void
    {
        RepurposeJobProgress::updateOrCreate(
            [
                'repurpose_job_id' => $job->id,
                'step_name' => $step,
            ],
            [
                'status' => $status,
                'message' => $message,
            ]
        );

        if ($status === 'running' && $job->status === 'pending') {
            $job->status = 'processing';
            $job->started_at = $job->started_at ?? now();
        }

        if ($percent !== null) {
            $job->progress_percentage = max(0, min(100, $percent));
        }

        $job->save();
    }

    public function fail(RepurposeJob $job, string $step, string $message): void
    {
        $this->mark($job, $step, 'failed', $message);
        $job->status = 'failed';
        $job->error = $message;
        $job->finished_at = now();
        $job->save();
    }

    public function complete(RepurposeJob $job): void
    {
        $job->status = 'completed';
        $job->progress_percentage = 100;
        $job->finished_at = now();
        $job->save();
    }
}
