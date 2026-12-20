<?php

namespace App\Services\System;

use App\Models\SocialAccount;
use App\Services\Social\FacebookService;
use App\Services\Social\TikTokService;
use App\Services\Social\YouTubeService;
use App\Support\Observability\ObservabilityContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class SocialTokenRefreshService
{
    /**
     * @return Collection<int, SocialAccount>
     */
    public function eligibleAccounts(array $providers = [], int $windowHours = 48): Collection
    {
        return SocialAccount::query()
            ->whereNotNull('refresh_token')
            ->whereNotNull('social_app_id')
            ->where('is_active', true)
            ->where(function ($query) use ($windowHours) {
                $query->whereNull('token_expires_at')
                    ->orWhere('token_expires_at', '<=', now()->addHours($windowHours));
            })
            ->when($providers !== [], fn($query) => $query->whereIn('provider', $providers))
            ->get();
    }

    public function refreshAccount(SocialAccount $account, bool $dryRun = false, bool $force = true): array
    {
        Log::info('Social token refresh attempt started', [
            'account_id' => $account->id,
            'provider' => $account->provider,
            'dry_run' => $dryRun,
            'trace_id' => ObservabilityContext::resolveTraceId(),
        ]);

        if ($dryRun) {
            return [
                'status' => 'dry_run',
                'account_id' => $account->id,
                'provider' => $account->provider,
                'expires_at' => $account->token_expires_at?->toIso8601String(),
            ];
        }

        $service = $this->getServiceForAccount($account);
        if (!$service) {
            $this->markRefreshStatus($account, 'skipped', 'No service available', false);
            return [
                'status' => 'skipped',
                'account_id' => $account->id,
                'provider' => $account->provider,
                'message' => 'No service available',
            ];
        }

        try {
            $this->invokeEnsureValidToken($service, $account, $force);
            $this->markRefreshStatus($account, 'success', null, false);

            if (method_exists($service, 'refreshProfileData')) {
                $service->refreshProfileData($account);
            }

            // Log::info('Social token refresh succeeded', [
            //     'account_id' => $account->id,
            //     'provider' => $account->provider,
            //     'trace_id' => ObservabilityContext::resolveTraceId(),
            // ]);

            return [
                'status' => 'success',
                'account_id' => $account->id,
                'provider' => $account->provider,
            ];
        } catch (\Throwable $e) {
            $autoDisabled = $this->markRefreshStatus($account, 'failed', $e->getMessage(), true);
            Log::error('Social token refresh failed', [
                'account_id' => $account->id,
                'provider' => $account->provider,
                'error' => $e->getMessage(),
                'auto_disabled' => $autoDisabled,
                'trace_id' => ObservabilityContext::resolveTraceId(),
            ]);

            return [
                'status' => 'failed',
                'account_id' => $account->id,
                'provider' => $account->provider,
                'error' => $e->getMessage(),
                'auto_disabled' => $autoDisabled,
            ];
        }
    }

    /**
     * @return array{processed:int,success:int,failed:int,skipped:int,results:array<int,array<string,mixed>>}
     */
    public function refreshEligible(bool $dryRun = false, array $providers = []): array
    {
        $accounts = $this->eligibleAccounts($providers);
        $summary = [
            'processed' => 0,
            'success' => 0,
            'failed' => 0,
            'skipped' => 0,
            'results' => [],
        ];

        foreach ($accounts as $account) {
            $result = $this->refreshAccount($account, $dryRun, true);
            $summary['processed']++;
            $summary['results'][] = $result;
            $status = (string) ($result['status'] ?? 'skipped');
            if (isset($summary[$status])) {
                $summary[$status]++;
            }
        }

        return $summary;
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    public function retryByProvider(?string $provider = null, int $limit = 100): array
    {
        $query = SocialAccount::query()
            ->where('is_active', true)
            ->whereNotNull('refresh_token')
            ->whereNotNull('social_app_id')
            ->when($provider, fn($q) => $q->where('provider', $provider))
            ->orderByDesc('updated_at')
            ->limit(max(1, min(500, $limit)));

        $results = [];
        /** @var SocialAccount $account */
        foreach ($query->get() as $account) {
            $results[] = $this->refreshAccount($account, false, true);
        }

        return $results;
    }

    protected function getServiceForAccount(SocialAccount $account): mixed
    {
        return match ($account->provider) {
            'youtube', 'google' => app(YouTubeService::class),
            'tiktok' => app(TikTokService::class),
            'facebook', 'instagram' => app(FacebookService::class),
            default => null,
        };
    }

    protected function invokeEnsureValidToken(object $service, SocialAccount $account, bool $force = true): void
    {
        $method = new \ReflectionMethod($service, 'ensureValidToken');
        if ($method->getNumberOfParameters() >= 2) {
            $service->ensureValidToken($account, $force);
            return;
        }

        $service->ensureValidToken($account);
    }

    protected function markRefreshStatus(SocialAccount $account, string $status, ?string $error, bool $allowAutoDisable): bool
    {
        $meta = is_array($account->metadata) ? $account->metadata : [];
        $refresh = is_array($meta['token_refresh'] ?? null) ? $meta['token_refresh'] : [];

        $attemptCount = (int) ($refresh['attempt_count'] ?? 0) + 1;
        $previousConsecutive = (int) ($refresh['consecutive_failures'] ?? 0);
        $consecutive = $status === 'failed' ? ($previousConsecutive + 1) : 0;

        $refresh['last_status'] = $status;
        $refresh['last_attempt_at'] = now()->toIso8601String();
        $refresh['attempt_count'] = $attemptCount;
        $refresh['consecutive_failures'] = $consecutive;
        $refresh['last_error'] = $error;
        if ($status === 'success') {
            $refresh['last_success_at'] = now()->toIso8601String();
        }

        $autoDisabled = false;
        if ($allowAutoDisable && $status === 'failed' && $this->shouldAutoDisable($account, $error, $consecutive)) {
            $account->is_active = false;
            $refresh['auto_disabled_at'] = now()->toIso8601String();
            $refresh['auto_disabled_reason'] = 'consecutive_refresh_failures';
            $autoDisabled = true;
        }

        $meta['token_refresh'] = $refresh;
        $account->metadata = $meta;
        $account->save();

        return $autoDisabled;
    }

    protected function shouldAutoDisable(SocialAccount $account, ?string $error, int $consecutiveFailures): bool
    {
        $tokenOps = (array) config('observability.token_ops', []);
        $autoDisableEnabled = (bool) ($tokenOps['auto_disable_enabled'] ?? true);
        if (!$autoDisableEnabled) {
            return false;
        }
        if (empty($account->refresh_token)) {
            return false;
        }

        $threshold = (int) ($tokenOps['auto_disable_after_failures'] ?? 5);
        if ($consecutiveFailures < max(1, $threshold)) {
            return false;
        }

        return $this->isCredentialFailure($error);
    }

    protected function isCredentialFailure(?string $error): bool
    {
        if (!is_string($error) || trim($error) === '') {
            return false;
        }

        $needle = strtolower($error);
        foreach ([
            'invalid',
            'expired',
            'reconnect',
            'unauthorized',
            'authentication',
            'token',
            'invalid_grant',
            'access denied',
        ] as $marker) {
            if (str_contains($needle, $marker)) {
                return true;
            }
        }

        return false;
    }
}

