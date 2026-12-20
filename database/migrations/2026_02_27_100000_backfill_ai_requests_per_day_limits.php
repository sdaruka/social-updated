<?php

use App\Models\Plan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = [
            'trial' => 50,
            'starter' => 500,
            'pro' => 2000,
            'business' => 5000,
        ];

        Plan::query()->chunkById(100, function ($plans) use ($defaults) {
            foreach ($plans as $plan) {
                $limits = is_array($plan->limits) ? $plan->limits : [];
                $key = strtolower((string) ($plan->slug ?: $plan->name));
                $recommended = $defaults[$key] ?? 100;
                $current = $limits['ai_requests_per_day'] ?? null;

                $needsBackfill = $current === null || (is_numeric($current) && (int) $current <= 0);
                $needsLegacyUpgrade = in_array($key, ['pro', 'business'], true) && is_numeric($current) && (int) $current === 100;

                if (!$needsBackfill && !$needsLegacyUpgrade) {
                    continue;
                }

                $limits['ai_requests_per_day'] = $recommended;
                $plan->limits = $limits;
                $plan->save();

                Log::info('Backfilled ai_requests_per_day plan limit', [
                    'plan_id' => $plan->id,
                    'plan_slug' => $plan->slug,
                    'new_limit' => $recommended,
                ]);
            }
        });
    }

    public function down(): void
    {
        // No destructive rollback for plan limits.
    }
};

