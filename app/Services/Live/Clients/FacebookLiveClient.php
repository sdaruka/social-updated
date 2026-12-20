<?php

namespace App\Services\Live\Clients;

use App\Models\SocialAccount;
use App\Services\Social\FacebookService;
use App\Services\Live\Concerns\ParsesRtmpUrl;
use Illuminate\Support\Facades\Http;

class FacebookLiveClient
{
    use ParsesRtmpUrl;

    public function __construct(private readonly FacebookService $facebookService)
    {
    }

    public function createBroadcast(SocialAccount $account, string $title, ?string $description = null): array
    {
        $this->facebookService->ensureValidToken($account);
        $this->facebookService->ensureScopes($account, [
            'pages_manage_posts',
            'pages_show_list',
        ], 'facebook_live_create');

        $result = $this->facebookService->createLiveVideo($account, $title, $description ?? '');
        if (!($result['success'] ?? false)) {
            throw new \RuntimeException((string) ($result['error'] ?? 'Failed to create Facebook broadcast'));
        }

        $liveData = $result['data'] ?? [];
        $streamUrl = (string) ($liveData['stream_url'] ?? $liveData['secure_stream_url'] ?? '');
        if ($streamUrl === '') {
            throw new \RuntimeException('Facebook response missing stream URL');
        }

        return [
            'broadcast_id' => $liveData['id'] ?? null,
            'server_url' => $this->extractServerUrl($streamUrl),
            'stream_key' => $this->extractStreamKey($streamUrl),
            'rtmp_url' => $streamUrl,
            'share_url' => $liveData['permalink_url'] ?? (isset($liveData['id']) ? "https://www.facebook.com/{$liveData['id']}" : null),
            'live_chat_id' => null,
        ];
    }

    public function endBroadcast(SocialAccount $account, string $broadcastId): void
    {
        $response = Http::timeout(30)->post("https://graph.facebook.com/v24.0/{$broadcastId}", [
            'access_token' => $account->token,
            'end_live_video' => true,
        ]);

        if (!$response->successful()) {
            throw new \RuntimeException('Failed to end Facebook live video: ' . $response->body());
        }
    }
}
