<?php

namespace App\Services\Repurpose;

use App\Jobs\Repurpose\RepurposeOrchestratorJob;
use App\Models\Media;
use App\Models\RepurposeJob;
use App\Models\User;
use App\Services\AI\QuotaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class RepurposePipelineService
{
    public function __construct(
        private QuotaService $quotaService
    ) {}

    /**
     * Start a repurpose pipeline for a video media.
     *
     * @throws RuntimeException If media is not a video, still processing, or user lacks quota
     */
    public function start(Media $media, User $user, array $platforms): RepurposeJob
    {
        // Validate media type
        if ($media->type !== 'video') {
            throw new RuntimeException('Only video media can be repurposed.');
        }

        if ($media->status === 'processing') {
            throw new RuntimeException('Media is still processing.');
        }

        // Validate tenant ownership
        if ($media->tenant_id !== $user->tenantId()) {
            throw new RuntimeException('Media does not belong to user\'s tenant.');
        }

        // Check AI quota before starting
        $estimatedCost = $this->estimateCost($media, $platforms);
        if (!$this->quotaService->canUse($user, $estimatedCost)) {
            $remaining = $this->quotaService->getRemaining($user);
            throw new RuntimeException(
                "Insufficient AI quota. Estimated cost: \${$estimatedCost}, Remaining: \${$remaining}"
            );
        }

        return DB::transaction(function () use ($media, $user, $platforms) {
            $job = RepurposeJob::create([
                'tenant_id' => $user->tenantId(),
                'user_id' => $user->id,
                'media_id' => $media->id,
                'status' => 'pending',
                'platforms' => $platforms,
                'progress_percentage' => 0,
                'total_cost' => 0,
            ]);

            // Log the estimated cost for tracking
            $job->setMeta('estimated_cost', $estimatedCost);

            RepurposeOrchestratorJob::dispatch($job->id);

            Log::channel('repurpose')->info('Repurpose pipeline started', [
                'job_id' => $job->id,
                'tenant_id' => $job->tenant_id,
                'user_id' => $user->id,
                'media_id' => $media->id,
                'platforms' => $platforms,
                'estimated_cost' => $estimatedCost,
            ]);

            return $job;
        });
    }

    /**
     * Estimate the cost for repurposing a video.
     */
    public function estimateCost(Media $media, array $platforms): float
    {
        $duration = (int) ($media->duration ?? 0);
        if ($duration <= 0) {
            // Default estimate for unknown duration
            return 0.50 * count($platforms);
        }

        // Rough estimate: $0.006 per minute of transcription + $0.002 per platform for captions
        $transcriptionCost = ($duration / 60) * 0.006;
        $captionCost = count($platforms) * 0.002;

        return round($transcriptionCost + $captionCost, 4);
    }

    /**
     * Get cost breakdown for display to user.
     */
    public function getCostBreakdown(Media $media, array $platforms): array
    {
        $total = $this->estimateCost($media, $platforms);
        $duration = (int) ($media->duration ?? 0);

        return [
            'total_estimated_cost' => $total,
            'transcription_cost' => $duration > 0 ? round(($duration / 60) * 0.006, 4) : 0,
            'caption_cost_per_platform' => 0.002,
            'platform_count' => count($platforms),
            'currency' => 'USD',
        ];
    }
}
