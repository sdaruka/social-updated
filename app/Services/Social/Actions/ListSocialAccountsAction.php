<?php

namespace App\Services\Social\Actions;

use App\Http\Controllers\Api\AttachmentProxyController;
use App\Models\User;

class ListSocialAccountsAction
{
    use \App\Traits\SanitizesUtf8;

    public function handle(User $user): array
    {
        $accounts = $user->allAccessibleSocialAccounts();

        $enhancedAccounts = $accounts->map(function ($account) use ($user) {
            $metadata = $account->metadata ?? [];
            $stats = $metadata['stats'] ?? [];
            $isExpired = $account->token_expires_at && $account->token_expires_at->isPast();

            $health = 100;
            $healthReason = 'Good';

            if ($isExpired) {
                $health = 0;
                $healthReason = 'Re-login required';
            }

            return [
                'id' => $account->id,
                'provider' => $account->provider,
                'name' => $account->name,
                'avatar' => AttachmentProxyController::proxify($account->avatar),
                'is_active' => $account->is_active,
                'is_expired' => $isExpired,
                'follower_count' => $stats['follower_count'] ?? 0,
                'follower_delta' => $stats['follower_delta'] ?? 0,
                'can_edit' => $user->hasAccessToAccount($account->id) || in_array($user->role, ['admin', 'super admin']),
                'sync_health' => $health,
                'health_reason' => $healthReason,
                'last_sync_human' => $account->updated_at ? $account->updated_at->diffForHumans() : 'Never',
                'needs_reconnect' => $isExpired,
            ];
        });

        $limit = $user->plan ? ($user->plan->limits['social_accounts'] ?? 0) : 0;
        if ($limit == -1) {
            $limit = 999;
        }

        $providerConfig = [
            'facebook' => ['label' => 'Facebook', 'icon' => 'mdi-facebook', 'color' => '#1877F2'],
            'instagram' => ['label' => 'Instagram', 'icon' => 'mdi-instagram', 'color' => '#E4405F'],
            'google' => ['label' => 'YouTube', 'icon' => 'mdi-youtube', 'color' => '#FF0000'],
            'youtube' => ['label' => 'YouTube', 'icon' => 'mdi-youtube', 'color' => '#FF0000'],
            'linkedin' => ['label' => 'LinkedIn', 'icon' => 'mdi-linkedin', 'color' => '#0A66C2'],
            'twitter' => ['label' => 'X', 'icon' => 'mdi-twitter', 'color' => '#000000'],
            'tiktok' => ['label' => 'TikTok', 'icon' => 'mdi-music-note', 'color' => '#000000'],
        ];

        return $this->sanitizeDataUtf8([
            'accounts' => $enhancedAccounts,
            'provider_config' => $providerConfig,
            'limits' => [
                'current' => $user->getFeatureUsage('social_accounts'),
                'limit' => (int) $limit,
            ],
        ]);
    }
}
