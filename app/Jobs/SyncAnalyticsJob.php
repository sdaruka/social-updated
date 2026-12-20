<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\SocialAccount;
use App\Models\AnalyticsSnapshot;
use App\Services\Social\TikTokService;
use App\Services\Social\YouTubeService;
use App\Services\Social\FacebookService;
use Illuminate\Support\Facades\Log;
use App\Support\Observability\ObservabilityContext;
use Carbon\Carbon;

class SyncAnalyticsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, \App\Traits\HasStructuredLogs;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        Log::info("Starting SyncAnalyticsJob for all active accounts.", $this->getLogContext());

        $accounts = SocialAccount::where('is_active', true)->get();

        foreach ($accounts as $account) {
            /** @var SocialAccount $account */
            try {
                $stats = $this->fetchStats($account);

                if ($stats) {
                    // Phase 2: Fetch Demographics
                    $demographics = $this->fetchDemographics($account);
                    $stats['demographics'] = $demographics;

                    // Phase 3: Calculate Brand Health Score (0-100)
                    $healthScore = $this->calculateBrandHealth($account, $stats);
                    $stats['brand_health_score'] = $healthScore;

                    // 1. Update Social Account Metadata
                    $metadata = $account->metadata ?? [];
                    $currentStats = $metadata['stats'] ?? [];

                    // Calculate Delta for interest
                    $oldFollowers = (int) ($currentStats['follower_count'] ?? 0);
                    $newFollowers = (int) ($stats['follower_count'] ?? 0);
                    $stats['follower_delta'] = $newFollowers - $oldFollowers;
                    $stats['updated_at'] = now()->toDateTimeString();

                    $metadata['stats'] = array_merge($currentStats, $stats);
                    $account->update(['metadata' => $metadata]);

                    // 2. Create/Update Daily Snapshot
                    AnalyticsSnapshot::updateOrCreate(
                        [
                            'social_account_id' => $account->id,
                            'date' => Carbon::today(),
                        ],
                        [
                            'followers' => $newFollowers,
                            'impressions' => $stats['impressions'] ?? 0,
                            'reach' => $stats['reach'] ?? 0,
                            'engagement' => $stats['engagement'] ?? 0,
                            'metadata' => array_merge($stats, ['brand_health' => $healthScore]),
                        ]
                    );

                    Log::info("SyncAnalyticsJob: Successfully synced, snapshotted, and scored account {$account->id} ({$account->provider})", $this->getLogContext([
                        'account_id' => $account->id,
                        'provider' => $account->provider,
                    ]));
                }
            } catch (\Exception $e) {
                Log::error("SyncAnalyticsJob: Failed to sync account {$account->id}: " . $e->getMessage(), $this->getLogContext([
                    'account_id' => $account->id,
                    'provider' => $account->provider,
                ]));
            }
        }

        Log::info("Finished SyncAnalyticsJob.", ObservabilityContext::context());
    }

    protected function fetchStats(SocialAccount $account): ?array
    {
        try {
            $platformService = \App\Services\Social\SocialPlatformFactory::create($account);
            $res = $platformService->getProfile($account);

            if ($res['success'] && isset($res['data'])) {
                $data = $res['data'];
                $provider = $account->provider;

                if ($provider === 'tiktok') {
                    return [
                        'follower_count' => $data['follower_count'] ?? 0,
                        'following_count' => $data['following_count'] ?? 0,
                        'likes_count' => $data['likes_count'] ?? 0,
                    ];
                } elseif ($provider === 'youtube' || $provider === 'google') {
                    $s = $data['statistics'] ?? [];
                    return [
                        'follower_count' => $s['subscriberCount'] ?? 0,
                        'view_count' => $s['viewCount'] ?? 0,
                        'video_count' => $s['videoCount'] ?? 0,
                    ];
                } elseif ($provider === 'facebook') {
                    return [
                        'follower_count' => $data['fan_count'] ?? 0,
                    ];
                } elseif ($provider === 'instagram') {
                    return [
                        'follower_count' => $data['followers_count'] ?? 0,
                        'media_count' => $data['media_count'] ?? 0,
                    ];
                }
            }
        } catch (\Exception $e) {
            Log::warning("SyncAnalyticsJob: Error fetching stats for {$account->provider}: {$e->getMessage()}", $this->getLogContext([
                'account_id' => $account->id,
                'provider' => $account->provider,
            ]));
        }

        return null;
    }

    protected function fetchDemographics(SocialAccount $account): ?array
    {
        $provider = $account->provider;

        if (in_array($provider, ['facebook', 'instagram'])) {
            $facebook = app(\App\Services\Social\FacebookService::class);
            $res = $facebook->getDemographics($account);
            return $res['success'] ? $res['data'] : null;
        } elseif ($provider === 'youtube' || $provider === 'google') {
            $youTube = app(\App\Services\Social\YouTubeService::class);
            $res = $youTube->getDemographics($account);
            return $res['success'] ? $res['data'] : null;
        } elseif ($provider === 'tiktok') {
            $tikTok = app(\App\Services\Social\TikTokService::class);
            $res = $tikTok->getDemographics($account);
            return $res['success'] ? $res['data'] : null;
        }

        return null;
    }

    protected function calculateBrandHealth(SocialAccount $account, array $stats)
    {
        $score = 50; // Base score

        // 1. Follower Growth (30%)
        $delta = $stats['follower_delta'] ?? 0;
        if ($delta > 0)
            $score += 15;
        if ($delta > 100)
            $score += 15;
        if ($delta < 0)
            $score -= 10;

        // 2. Platform Health (20%)
        if ($account->is_active)
            $score += 20;

        // 3. Engagement (50%)
        // Mocking engagement depth for now since full post aggregation is separate
        // But if we have likes/comments in stats:
        $likes = (int) ($stats['likes_count'] ?? $stats['like_count'] ?? 0);
        if ($likes > 100)
            $score += 20;
        if ($likes > 1000)
            $score += 30;

        return min(100, max(0, $score));
    }
}

