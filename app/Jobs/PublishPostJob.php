<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Log;
use App\Notifications\PostPublished;
use App\Notifications\PostFailed;
use App\Support\Observability\ObservabilityContext;

class PublishPostJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $post;
    protected $account;

    public $timeout = 7200; // 2 hours for large video uploads
    public $tries = 3; // Allow retries for transient network issues

    /**
     * Calculate the number of seconds to wait before retrying the job.
     */
    public function backoff(): array
    {
        return [10, 60, 300]; // Wait 10s, then 1m, then 5m before retrying
    }

    /**
     * Create a new job instance.
     */
    public function __construct(Post $post, SocialAccount $account)
    {
        $this->post = $post;
        $this->account = $account;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $this->post->refresh();
        $this->account->refresh();

        $account = $this->account;
        $post = $this->post;
        $provider = $account->provider;
        $context = ObservabilityContext::context([
            'post_id' => $post->id,
            'account_id' => $account->id,
            'provider' => $provider,
            'job_id' => $this->job?->getJobId(),
            'attempt' => $this->attempts(),
        ]);

        // 1. Check if already published for THIS specific account
        $results = $post->results ?? [];
        if (isset($results[$provider][$account->id]['id']) || isset($results[$provider][$account->id]['publish_id'])) {
            \Log::info('PublishPostJob skipped (already published)', $context);
            return;
        }

        set_time_limit(7200);

        // 2. Identify and Instantiate Platform Provider
        try {
            $platformService = \App\Services\Social\SocialPlatformFactory::create($account);
        } catch (\InvalidArgumentException $e) {
            \Log::error('PublishPostJob failed: unsupported provider', array_merge($context, ['exception' => $e->getMessage()]));
            return;
        }

        // Circuit Breaker: Prevent hammering APIs if a specific account is failing consistently
        $circuitBreakerKey = "publish_breaker:{$provider}:{$account->id}";

        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($circuitBreakerKey, 3)) {
            $seconds = \Illuminate\Support\Facades\RateLimiter::availableIn($circuitBreakerKey);
            \Log::warning("PublishPostJob Circuit Breaker OPEN for {$provider}", array_merge($context, [
                'retry_after' => $seconds
            ]));

            // Re-queue the job with a delay instead of marking as failed immediately
            $this->release($seconds);
            return;
        }

        try {
            // 3. Publish using the unified interface
            $response = $platformService->publishPost($account, $post);

            if ($response['success']) {
                // Reset circuit breaker on success
                \Illuminate\Support\Facades\RateLimiter::clear($circuitBreakerKey);
            } else {
                // Record a failed attempt
                \Illuminate\Support\Facades\RateLimiter::hit($circuitBreakerKey, 600); // Lock for 10 mins after 3 failures
            }

            // 4. Update Results Atomically
            \Illuminate\Support\Facades\DB::transaction(function () use ($post, $account, $response, $provider, $context) {
                // Lock the post record for update to prevent concurrent jobs from overwriting each other
                $lockedPost = Post::where('id', $post->id)->lockForUpdate()->first();
                $latestResults = $lockedPost->results ?? [];

                if ($response['success']) {
                    $latestResults[$provider][$account->id] = $response['data'] ?? ['raw_response' => $response];
                    \Log::info('PublishPostJob publish success', $context);
                } else {
                    $errorMessage = "{$provider} ({$account->name}): " . ($response['error'] ?? 'Unknown error');
                    $latestResults['errors'] = array_unique(array_merge($latestResults['errors'] ?? [], [$errorMessage]));
                    \Log::warning('PublishPostJob publish rejected by provider', array_merge($context, [
                        'error' => $errorMessage,
                    ]));
                }

                $lockedPost->results = $latestResults;

                // 5. Update Post Status Logic (IMPROVED)
                $allAccountIds = $lockedPost->platform_accounts ?? [];

                // Count successes and errors more reliably
                $accountsWithResults = [];

                // Check each platform for results
                foreach ($latestResults as $platform => $platformData) {
                    // Skip non-platform keys
                    if (!in_array($platform, ['facebook', 'instagram', 'youtube', 'tiktok', 'twitter', 'linkedin'])) {
                        continue;
                    }

                    // TikTok and others store data by account ID
                    if (is_array($platformData)) {
                        foreach ($platformData as $accId => $data) {
                            if (in_array($accId, $allAccountIds) && is_array($data)) {
                                // Check if this is actual post data (has ID or publish_id)
                                if (isset($data['id']) || isset($data['publish_id']) || isset($data['share_url'])) {
                                    $accountsWithResults[] = $accId;
                                }
                            }
                        }
                    }
                }

                // Count errors that correspond to our accounts
                $accountsWithErrors = [];
                if (isset($latestResults['errors'])) {
                    foreach ($latestResults['errors'] as $err) {
                        // Try to extract account info from error message
                        if (str_contains($err, "({$account->name})")) {
                            $accountsWithErrors[] = $account->id;
                        }
                    }
                }

                $successCount = count(array_unique($accountsWithResults));
                $errorCount = count(array_unique($accountsWithErrors));

                // Status Update Logic
                if ($successCount > 0) {
                    // At least one success = published
                    $lockedPost->status = 'published';
                } elseif (($successCount + $errorCount) >= count($allAccountIds) && count($allAccountIds) > 0) {
                    // All accounts attempted, none succeeded = failed
                    $lockedPost->status = 'failed';
                }
                // Otherwise, keep as 'processing' (default)

                $lockedPost->save();
            });

            // 6. Notifications (Optional: on first success)
            if ($response['success']) {
                $post->refresh();
                // Check if this was the very first success to avoid duplicate notifications
                $successCount = 0;
                foreach ($post->results as $p => $d) {
                    if (is_array($d) && !in_array($p, ['errors', 'job_error', 'failed_at']))
                        $successCount += count($d);
                }

                if ($successCount === 1) {
                    try {
                        if ($post->user)
                            $post->user->notify(new PostPublished($post));
                    } catch (\Exception $e) {
                        Log::error("Failed to send PostPublished notification: " . $e->getMessage());
                    }
                }
            }

        } catch (\Exception $e) {
            \Log::error('PublishPostJob exception', array_merge($context, [
                'error' => $e->getMessage(),
            ]));

            \Illuminate\Support\Facades\DB::transaction(function () use ($post, $account, $e, $context) {
                $lockedPost = Post::where('id', $post->id)->lockForUpdate()->first();
                $currResults = $lockedPost->results ?? [];
                $errorMsg = "{$account->provider} ({$account->name}): System Job Error: " . $e->getMessage();
                $currResults['errors'] = array_unique(array_merge($currResults['errors'] ?? [], [$errorMsg]));
                $lockedPost->results = $currResults;
                $lockedPost->status = 'failed';
                $lockedPost->save();
            });

            throw $e; // Rethrow for queue retry
        }
    }
    public function failed(\Throwable $exception): void
    {
        Log::error('PublishPostJob permanently failed', ObservabilityContext::context([
            'post_id' => $this->post->id,
            'account_id' => $this->account->id ?? null,
            'provider' => $this->account->provider ?? null,
            'job_id' => $this->job?->getJobId(),
            'attempt' => $this->attempts(),
            'error' => $exception->getMessage(),
        ]));

        $post = Post::find($this->post->id);
        if ($post) {
            $post->status = 'failed';
            $post->results = array_merge($post->results ?? [], [
                'job_error' => $exception->getMessage(),
                'failed_at' => now()->toDateTimeString()
            ]);
            $post->save();

            try {
                if ($post->user)
                    $post->user->notify(new PostFailed($post, "System Error: " . $exception->getMessage()));
            } catch (\Exception $e) {
                Log::error("Failed to send JobFailed notification: " . $e->getMessage());
            }
        }
    }
}
