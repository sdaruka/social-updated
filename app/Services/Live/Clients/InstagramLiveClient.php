<?php

namespace App\Services\Live\Clients;

use App\Models\SocialAccount;
use App\Services\Social\FacebookService;
use App\Services\Live\Concerns\ParsesRtmpUrl;
use Illuminate\Support\Facades\Http;

class InstagramLiveClient
{
    use ParsesRtmpUrl;

    public function __construct(private readonly FacebookService $facebookService)
    {
    }

    public function createBroadcast(SocialAccount $account, string $title, ?string $description = null): array
    {
        try {
            $graph = $this->createViaGraphApi($account, $title, $description);
            if ($graph !== null) {
                return $graph;
            }
        } catch (\RuntimeException $e) {
            $manual = $this->createFromManualCredentials($account, 'instagram');
            if ($manual !== null) {
                return $manual;
            }
            throw $e;
        }

        $manual = $this->createFromManualCredentials($account, 'instagram');
        if ($manual !== null) {
            return $manual;
        }

        throw new \RuntimeException('Instagram live is unavailable. Configure Graph API permissions or store live RTMP credentials in account metadata.', 501);
    }

    public function endBroadcast(SocialAccount $account, string $broadcastId): void
    {
        if (str_starts_with($broadcastId, 'instagram_manual_')) {
            return;
        }

        $response = Http::timeout(30)->post("https://graph.facebook.com/v24.0/{$broadcastId}", [
            'access_token' => $account->token,
            'end_live_video' => true,
        ]);

        if ($response->successful()) {
            return;
        }

        throw new \RuntimeException('Failed to end Instagram live video: ' . $response->body());
    }

    private function createViaGraphApi(SocialAccount $account, string $title, ?string $description): ?array
    {
        $this->facebookService->ensureScopes($account, [
            'instagram_basic',
            'pages_show_list',
        ], 'instagram_live_create');

        $response = Http::timeout(30)->post("https://graph.facebook.com/v24.0/{$account->provider_account_id}/live_media", [
            'access_token' => $account->token,
            'title' => $title,
            'description' => (string) ($description ?? ''),
            'status' => 'LIVE_NOW',
        ]);

        if (!$response->successful()) {
            return null;
        }

        $data = $response->json();
        $streamUrl = (string) ($data['stream_url'] ?? $data['secure_stream_url'] ?? '');
        if ($streamUrl === '') {
            return null;
        }

        $id = (string) ($data['id'] ?? $data['broadcast_id'] ?? '');

        return [
            'broadcast_id' => $id !== '' ? $id : 'instagram_' . uniqid(),
            'server_url' => $this->extractServerUrl($streamUrl),
            'stream_key' => $this->extractStreamKey($streamUrl),
            'rtmp_url' => $streamUrl,
            'share_url' => $data['permalink_url'] ?? null,
            'live_chat_id' => null,
        ];
    }

    private function createFromManualCredentials(SocialAccount $account, string $prefix): ?array
    {
        $meta = $account->metadata ?? [];
        $full = (string) ($meta['live_stream_url'] ?? $meta['rtmp_url'] ?? '');
        $server = (string) ($meta['live_server_url'] ?? '');
        $key = (string) ($meta['live_stream_key'] ?? '');

        if ($full === '' && ($server === '' || $key === '')) {
            return null;
        }

        if ($full === '') {
            $full = rtrim($server, '/') . '/' . ltrim($key, '/');
        }

        return [
            'broadcast_id' => (string) ($meta['live_id'] ?? ($prefix . '_manual_' . uniqid())),
            'server_url' => $this->extractServerUrl($full),
            'stream_key' => $this->extractStreamKey($full),
            'rtmp_url' => $full,
            'share_url' => $meta['live_share_url'] ?? null,
            'live_chat_id' => null,
        ];
    }
}
