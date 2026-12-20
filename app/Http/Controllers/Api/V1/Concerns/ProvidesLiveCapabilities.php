<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\SocialAccount;

trait ProvidesLiveCapabilities
{
    private function providerCapability(string $provider, ?SocialAccount $account): array
    {
        $meta = is_array($account?->metadata) ? $account->metadata : [];
        $hasManualRtmp = !empty($meta['live_stream_url']) || (!empty($meta['live_server_url']) && !empty($meta['live_stream_key']));

        if ($provider === 'youtube') {
            return [
                'supported' => true,
                'chat_supported' => true,
                'ready' => $account ? (!empty($account->token) && !empty($account->provider_account_id)) : true,
                'mode' => 'api',
                'requirements' => ['valid oauth token', 'youtube account connection'],
                'webcam_publish_modes' => $this->webcamPublishModes(),
            ];
        }

        if ($provider === 'facebook') {
            $scopeCheck = $this->metaScopeReadiness($account, ['pages_manage_posts', 'pages_show_list'], 'facebook_live_create');
            return [
                'supported' => true,
                'chat_supported' => true,
                'ready' => $account
                    ? (!empty($account->token) && !empty($account->provider_account_id) && $scopeCheck['ready'])
                    : true,
                'mode' => 'api',
                'requirements' => array_values(array_unique(array_merge(
                    ['valid page token', 'pages_manage_posts', 'pages_show_list'],
                    $scopeCheck['requirements']
                ))),
                'webcam_publish_modes' => $this->webcamPublishModes(),
            ];
        }

        if ($provider === 'instagram') {
            $scopeCheck = $this->metaScopeReadiness($account, ['instagram_basic', 'pages_show_list'], 'instagram_live_create');
            return [
                'supported' => true,
                'chat_supported' => false,
                'ready' => $account
                    ? ((!empty($account->token) && $scopeCheck['ready']) || $hasManualRtmp)
                    : true,
                'mode' => $hasManualRtmp ? 'manual_rtmp' : 'api_or_manual_rtmp',
                'requirements' => array_values(array_unique(array_merge(
                    ['instagram graph permissions or manual rtmp credentials'],
                    $scopeCheck['requirements']
                ))),
                'webcam_publish_modes' => $this->webcamPublishModes(),
            ];
        }

        if ($provider === 'tiktok') {
            $start = (string) config('live.tiktok.start_endpoint', '');
            $end = (string) config('live.tiktok.end_endpoint', '');
            $apiConfigured = $start !== '' && $end !== '';

            return [
                'supported' => true,
                'chat_supported' => false,
                'ready' => $account ? ($apiConfigured || $hasManualRtmp) : $apiConfigured,
                'mode' => $apiConfigured ? 'api' : ($hasManualRtmp ? 'manual_rtmp' : 'not_configured'),
                'requirements' => ['tiktok live api endpoints or manual rtmp credentials'],
                'api_configured' => $apiConfigured,
                'webcam_publish_modes' => $this->webcamPublishModes(),
                'manual_rtmp' => [
                    'has_credentials' => $hasManualRtmp,
                    'live_server_url' => (string) ($meta['live_server_url'] ?? ''),
                    'live_share_url' => (string) ($meta['live_share_url'] ?? ''),
                ],
            ];
        }

        return [
            'supported' => false,
            'chat_supported' => false,
            'ready' => false,
            'mode' => 'unsupported',
            'requirements' => ['unsupported provider'],
        ];
    }

    /**
     * @param array<int,string> $requiredScopes
     * @return array{ready:bool,requirements:array<int,string>}
     */
    private function metaScopeReadiness(?SocialAccount $account, array $requiredScopes, string $context): array
    {
        if (!$account || !in_array($account->provider, ['facebook', 'instagram'], true)) {
            return ['ready' => true, 'requirements' => []];
        }

        try {
            $this->facebookService->ensureScopes($account, $requiredScopes, $context);
            return ['ready' => true, 'requirements' => []];
        } catch (\Throwable $e) {
            return [
                'ready' => false,
                'requirements' => [trim($e->getMessage())],
            ];
        }
    }

    private function maskStreamKey(string $streamKey): string
    {
        $len = strlen($streamKey);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        return substr($streamKey, 0, 3) . str_repeat('*', max(0, $len - 6)) . substr($streamKey, -3);
    }

    private function webcamPublishModes(): array
    {
        return [
            'external_encoder' => true,
            'browser_whip' => (bool) config('live.webcam.whip.enabled', false)
                && (string) config('live.webcam.whip.endpoint', '') !== '',
        ];
    }
}
