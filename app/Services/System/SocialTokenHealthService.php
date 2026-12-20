<?php

namespace App\Services\System;

use App\Models\SocialAccount;
use App\Models\SocialApp;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

class SocialTokenHealthService
{
    public function list(int $perPage = 25, array $filters = []): LengthAwarePaginator
    {
        $query = SocialAccount::query()
            ->with([
                'user:id,name,email',
                'socialApp:id,name,provider,is_active,client_id,client_secret',
            ])
            ->orderByRaw('token_expires_at IS NULL')
            ->orderBy('token_expires_at');

        if (!empty($filters['provider'])) {
            $query->where('provider', (string) $filters['provider']);
        }
        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        $paginator = $query->paginate(max(1, min(100, $perPage)));
        $paginator->setCollection(
            $paginator->getCollection()->map(fn (SocialAccount $account) => $this->toHealthRow($account))
        );

        return $paginator;
    }

    public function widgetMetrics(): array
    {
        $now = now();
        $all = SocialAccount::query()->get(['id', 'provider', 'is_active', 'token_expires_at', 'refresh_token', 'metadata']);

        $expiring24h = 0;
        $reconnectRequired = 0;
        $reconnectDueToDecrypt = 0;
        $refreshFailures24h = 0;

        foreach ($all as $account) {
            $expiresAt = $account->token_expires_at ? Carbon::parse($account->token_expires_at) : null;
            if ($expiresAt && $expiresAt->isFuture() && $expiresAt->lte($now->copy()->addHours(24))) {
                $expiring24h++;
            }

            $hasRefresh = !empty($account->refresh_token);
            $meta = is_array($account->metadata) ? $account->metadata : [];
            $explicitReconnect = (bool) ($meta['reconnect_required'] ?? false);
            $requiresReconnect = $explicitReconnect || !$account->is_active || ($expiresAt && $expiresAt->isPast() && !$hasRefresh);
            if ($requiresReconnect) {
                $reconnectRequired++;
            }

            if (($meta['reconnect_reason'] ?? null) === 'token_decrypt_failed') {
                $reconnectDueToDecrypt++;
            }

            $refresh = is_array($meta['token_refresh'] ?? null) ? $meta['token_refresh'] : [];
            $status = (string) ($refresh['last_status'] ?? '');
            $attemptAt = isset($refresh['last_attempt_at']) ? Carbon::parse($refresh['last_attempt_at']) : null;
            if ($status === 'failed' && $attemptAt && $attemptAt->gte($now->copy()->subDay())) {
                $refreshFailures24h++;
            }
        }

        $stale = $this->staleCredentialSummary();

        return [
            'expiring_24h' => $expiring24h,
            'refresh_failures_24h' => $refreshFailures24h,
            'reconnect_required' => $reconnectRequired,
            'reconnect_due_to_decrypt' => $reconnectDueToDecrypt,
            'stale_credential_bindings' => $stale['total_stale'],
        ];
    }

    public function staleCredentialSummary(): array
    {
        $accounts = SocialAccount::query()->with('socialApp:id,provider,is_active,client_id,client_secret')->get();
        $missingBinding = 0;
        $inactiveBinding = 0;
        $missingCredentials = 0;

        foreach ($accounts as $account) {
            if (!$account->social_app_id) {
                $missingBinding++;
                continue;
            }

            $app = $account->socialApp;
            if (!$app || !$app->is_active) {
                $inactiveBinding++;
                continue;
            }

            if (empty($app->client_id) || empty($app->client_secret)) {
                $missingCredentials++;
            }
        }

        return [
            'missing_binding' => $missingBinding,
            'inactive_binding' => $inactiveBinding,
            'missing_credentials' => $missingCredentials,
            'total_stale' => $missingBinding + $inactiveBinding + $missingCredentials,
        ];
    }

    private function toHealthRow(SocialAccount $account): array
    {
        $now = now();
        $expiresAt = $account->token_expires_at ? Carbon::parse($account->token_expires_at) : null;
        $minutesToExpiry = $expiresAt ? $now->diffInMinutes($expiresAt, false) : null;
        $hasRefreshToken = !empty($account->refresh_token);
        $meta = is_array($account->metadata) ? $account->metadata : [];
        $refresh = is_array($meta['token_refresh'] ?? null) ? $meta['token_refresh'] : [];
        $stale = $this->accountStaleReason($account);

        return [
            'id' => $account->id,
            'provider' => $account->provider,
            'name' => $account->name,
            'is_active' => (bool) $account->is_active,
            'user' => [
                'id' => $account->user?->id,
                'name' => $account->user?->name,
                'email' => $account->user?->email,
            ],
            'social_app' => [
                'id' => $account->socialApp?->id,
                'name' => $account->socialApp?->name,
                'provider' => $account->socialApp?->provider,
                'is_active' => $account->socialApp?->is_active,
            ],
            'expires_at' => $expiresAt?->toIso8601String(),
            'minutes_to_expiry' => $minutesToExpiry,
            'has_refresh_token' => $hasRefreshToken,
            'last_refresh_status' => $refresh['last_status'] ?? null,
            'last_refresh_attempt_at' => $refresh['last_attempt_at'] ?? null,
            'last_refresh_success_at' => $refresh['last_success_at'] ?? null,
            'last_refresh_error' => $refresh['last_error'] ?? null,
            'reconnect_required' => (bool) ($meta['reconnect_required'] ?? false),
            'reconnect_reason' => $meta['reconnect_reason'] ?? null,
            'stale_credentials' => $stale !== null,
            'stale_reason' => $stale,
        ];
    }

    private function accountStaleReason(SocialAccount $account): ?string
    {
        if (!$account->social_app_id) {
            return 'missing_social_app_binding';
        }
        if (!$account->socialApp) {
            return 'missing_social_app_record';
        }
        if (!$account->socialApp->is_active) {
            return 'inactive_social_app';
        }
        if (empty($account->socialApp->client_id) || empty($account->socialApp->client_secret)) {
            return 'social_app_missing_credentials';
        }
        return null;
    }
}
