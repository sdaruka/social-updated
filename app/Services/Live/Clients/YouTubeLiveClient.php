<?php

namespace App\Services\Live\Clients;

use App\Models\SocialAccount;
use App\Services\Live\Concerns\ParsesRtmpUrl;
use App\Services\Social\YouTubeService;

class YouTubeLiveClient
{
    use ParsesRtmpUrl;

    public function createBroadcast(SocialAccount $account, string $title, ?string $description = null): array
    {
        $result = (new YouTubeService())->createLiveBroadcast($account, $title, $description ?? '', 'public');
        if (!($result['success'] ?? false)) {
            throw new \RuntimeException((string) ($result['error'] ?? 'Failed to create YouTube broadcast'));
        }

        $data = $result['data'] ?? [];
        $rtmpUrl = (string) ($data['stream_url'] ?? '');

        return [
            'broadcast_id' => $data['broadcast_id'] ?? null,
            'server_url' => $this->extractServerUrl($rtmpUrl),
            'stream_key' => $this->extractStreamKey($rtmpUrl),
            'rtmp_url' => $rtmpUrl,
            'share_url' => $data['share_url'] ?? null,
            'live_chat_id' => $data['live_chat_id'] ?? null,
        ];
    }

    public function endBroadcast(SocialAccount $account, string $broadcastId): void
    {
        $service = new YouTubeService($account->token);
        $service->ensureValidToken($account);
        $service->transitionBroadcast($broadcastId, 'complete');
    }

    public function fetchChat(SocialAccount $account, string $liveChatId, ?string $pageToken = null): array
    {
        $service = new YouTubeService($account->token);
        $service->ensureValidToken($account);
        $response = $service->getLiveChatMessages($liveChatId, $pageToken);

        return [
            'messages' => $response['items'] ?? [],
            'nextPageToken' => $response['nextPageToken'] ?? null,
        ];
    }

    public function sendChat(SocialAccount $account, string $liveChatId, string $message): void
    {
        $service = new YouTubeService($account->token);
        $service->ensureValidToken($account);
        $service->sendLiveChatMessage($liveChatId, $message);
    }
}

