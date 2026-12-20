<?php

namespace App\Services\Social\YouTube;

use App\Exceptions\Domain\ThirdPartyApiException;
use App\Models\SocialAccount;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class YouTubeLiveService
{
    public function __construct(private readonly YouTubeTokenService $tokenService)
    {
    }

    public function createLiveBroadcast(SocialAccount $account, $title, $description = '', $privacy = 'public'): array
    {
        set_time_limit(120);
        $this->tokenService->ensureValidToken($account);
        $token = $account->token;

        try {
            Log::info("YouTube: Starting live broadcast creation", ['title' => $title]);

            $broadcastResponse = Http::withToken($token)
                ->timeout(30)
                ->retry(2, 50)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->post('https://www.googleapis.com/youtube/v3/liveBroadcasts?part=snippet,status,contentDetails', [
                    'snippet' => [
                        'title' => substr($title, 0, 99),
                        'description' => substr($description, 0, 4900),
                        'scheduledStartTime' => now()->toIso8601String(),
                    ],
                    'status' => [
                        'privacyStatus' => $privacy,
                        'selfDeclaredMadeForKids' => false,
                    ],
                    'contentDetails' => [
                        'latencyPreference' => 'low',
                        'enableAutoStart' => true,
                        'enableAutoStop' => true,
                    ],
                ]);

            if (!$broadcastResponse->successful()) {
                throw ThirdPartyApiException::providerFailure(
                    'youtube',
                    $broadcastResponse->body(),
                    'BROADCAST_INIT_FAILED',
                    $broadcastResponse->status(),
                    $broadcastResponse->status() >= 500
                );
            }

            $broadcastId = $broadcastResponse['id'];
            Log::info("YouTube: Broadcast created", ['id' => $broadcastId]);

            $streamResponse = Http::withToken($token)
                ->timeout(30)
                ->retry(2, 50)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->post('https://www.googleapis.com/youtube/v3/liveStreams?part=snippet,cdn', [
                    'snippet' => [
                        'title' => "Stream for " . substr($title, 0, 50),
                    ],
                    'cdn' => [
                        'resolution' => '1080p',
                        'frameRate' => '30fps',
                        'ingestionType' => 'rtmp',
                    ],
                ]);

            if (!$streamResponse->successful()) {
                throw ThirdPartyApiException::providerFailure(
                    'youtube',
                    $streamResponse->body(),
                    'STREAM_INIT_FAILED',
                    $streamResponse->status(),
                    $streamResponse->status() >= 500
                );
            }

            $streamId = $streamResponse['id'];
            $rtmpUrl = $streamResponse['cdn']['ingestionInfo']['ingestionAddress'] . '/' . $streamResponse['cdn']['ingestionInfo']['streamName'];
            Log::info("YouTube: Stream created", ['id' => $streamId]);

            Log::info("YouTube: Binding broadcast to stream", ['broadcastId' => $broadcastId, 'streamId' => $streamId]);
            $bindResponse = Http::withToken($token)
                ->timeout(30)
                ->retry(2, 50)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->post("https://www.googleapis.com/youtube/v3/liveBroadcasts/bind?id={$broadcastId}&part=id,contentDetails&streamId={$streamId}");

            if (!$bindResponse->successful()) {
                throw ThirdPartyApiException::providerFailure(
                    'youtube',
                    $bindResponse->body(),
                    'BIND_FAILED',
                    $bindResponse->status(),
                    $bindResponse->status() >= 500
                );
            }

            Log::info("YouTube: Broadcast fully initialized", ['broadcastId' => $broadcastId]);

            return [
                'success' => true,
                'data' => [
                    'id' => $broadcastId,
                    'broadcast_id' => $broadcastId,
                    'live_chat_id' => $broadcastResponse['snippet']['liveChatId'] ?? null,
                    'stream_url' => $rtmpUrl,
                    'share_url' => "https://youtu.be/{$broadcastId}",
                ],
            ];
        } catch (Exception $e) {
            Log::error("YouTube Live Error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function transitionBroadcast(?string $accessToken, $broadcastId, $status): array
    {
        try {
            $url = "https://www.googleapis.com/youtube/v3/liveBroadcasts/transition?broadcastStatus={$status}&id={$broadcastId}&part=id,status";

            $response = Http::withToken($accessToken)
                ->timeout(30)
                ->post($url);

            if ($response->successful()) {
                return $response->json();
            }

            throw new Exception("Failed to transition: " . $response->body());
        } catch (Exception $e) {
            Log::error("YouTube transition failed: " . $e->getMessage());
            throw $e;
        }
    }

    public function getLiveChatMessages(?string $accessToken, $liveChatId, $pageToken = null): array
    {
        try {
            $params = [
                'liveChatId' => $liveChatId,
                'part' => 'id,snippet,authorDetails',
            ];

            if ($pageToken) {
                $params['pageToken'] = $pageToken;
            }

            $response = Http::withToken($accessToken)
                ->timeout(10)
                ->get('https://www.googleapis.com/youtube/v3/liveChat/messages', $params);

            if ($response->successful()) {
                return $response->json();
            }

            throw new Exception("Failed to fetch chat: " . $response->body());
        } catch (Exception $e) {
            Log::error("YouTube chat fetch failed: " . $e->getMessage());
            return ['items' => [], 'pollingIntervalMillis' => 5000];
        }
    }

    public function sendLiveChatMessage(?string $accessToken, $liveChatId, $message): array
    {
        try {
            $response = Http::withToken($accessToken)
                ->timeout(10)
                ->post('https://www.googleapis.com/youtube/v3/liveChat/messages?part=snippet', [
                    'snippet' => [
                        'liveChatId' => $liveChatId,
                        'type' => 'textMessageEvent',
                        'textMessageDetails' => [
                            'messageText' => $message,
                        ],
                    ],
                ]);

            if ($response->successful()) {
                return $response->json();
            }

            throw new Exception("Failed to send chat: " . $response->body());
        } catch (Exception $e) {
            Log::error("YouTube chat send failed: " . $e->getMessage());
            throw $e;
        }
    }
}

