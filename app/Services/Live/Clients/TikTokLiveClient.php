<?php

namespace App\Services\Live\Clients;

use App\Models\SocialAccount;
use App\Services\Live\Concerns\ParsesRtmpUrl;
use Illuminate\Support\Facades\Http;

class TikTokLiveClient
{
    use ParsesRtmpUrl;

    public function createBroadcast(SocialAccount $account, string $title, ?string $description = null): array
    {
        $api = $this->createViaApi($account, $title, $description);
        if ($api !== null) {
            return $api;
        }

        $manual = $this->createFromManualCredentials($account);
        if ($manual !== null) {
            return $manual;
        }

        throw new \RuntimeException('TikTok live is unavailable. Configure TikTok Live API endpoints or store live RTMP credentials in account metadata.', 501);
    }

    public function endBroadcast(SocialAccount $account, string $broadcastId): void
    {
        if (str_starts_with($broadcastId, 'tiktok_manual_')) {
            return;
        }

        $endpoint = (string) config('live.tiktok.end_endpoint', '');
        if ($endpoint === '') {
            throw new \RuntimeException('TikTok live termination endpoint is not configured.', 501);
        }

        $payload = [
            'broadcast_id' => $broadcastId,
            'open_id' => (string) (($account->metadata ?? [])['open_id'] ?? $account->provider_account_id),
        ];

        $response = Http::timeout(30)->withToken($account->token)->post($endpoint, $payload);
        if (!$response->successful()) {
            throw new \RuntimeException('Failed to end TikTok live: ' . $response->body());
        }
    }

    public function fetchChat(SocialAccount $account, string $liveChatId, ?string $pageToken = null): array
    {
        throw new \RuntimeException('Live chat is only available for YouTube broadcasts.', 400);
    }

    public function sendChat(SocialAccount $account, string $liveChatId, string $message): void
    {
        throw new \RuntimeException('Live chat is only available for YouTube broadcasts.', 400);
    }

    private function createViaApi(SocialAccount $account, string $title, ?string $description): ?array
    {
        $endpoint = (string) config('live.tiktok.start_endpoint', '');
        if ($endpoint === '') {
            return null;
        }

        $payload = [
            'title' => $title,
            'description' => (string) ($description ?? ''),
            'open_id' => (string) (($account->metadata ?? [])['open_id'] ?? $account->provider_account_id),
        ];

        $response = Http::timeout(30)->withToken($account->token)->post($endpoint, $payload);
        if (!$response->successful()) {
            return null;
        }

        $body = $response->json();
        $data = $body['data'] ?? $body;
        $streamUrl = (string) ($data['stream_url'] ?? $data['rtmp_url'] ?? $data['push_url'] ?? '');
        if ($streamUrl === '') {
            $server = (string) ($data['server_url'] ?? '');
            $key = (string) ($data['stream_key'] ?? '');
            if ($server !== '' && $key !== '') {
                $streamUrl = rtrim($server, '/') . '/' . ltrim($key, '/');
            }
        }

        if ($streamUrl === '') {
            return null;
        }

        return [
            'broadcast_id' => (string) ($data['broadcast_id'] ?? $data['id'] ?? ('tiktok_' . uniqid())),
            'server_url' => $this->extractServerUrl($streamUrl),
            'stream_key' => $this->extractStreamKey($streamUrl),
            'rtmp_url' => $streamUrl,
            'share_url' => $data['share_url'] ?? null,
            'live_chat_id' => null,
        ];
    }

    private function createFromManualCredentials(SocialAccount $account): ?array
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
            'broadcast_id' => (string) ($meta['live_id'] ?? ('tiktok_manual_' . uniqid())),
            'server_url' => $this->extractServerUrl($full),
            'stream_key' => $this->extractStreamKey($full),
            'rtmp_url' => $full,
            'share_url' => $meta['live_share_url'] ?? null,
            'live_chat_id' => null,
        ];
    }
}
