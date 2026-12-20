<?php

namespace App\Services\Live\Actions;

use App\Jobs\LiveStreamJob;
use App\Models\SocialAccount;
use App\Services\Live\Clients\FacebookLiveClient;
use App\Services\Live\Clients\InstagramLiveClient;
use App\Services\Live\Clients\TikTokLiveClient;
use App\Services\Live\Clients\YouTubeLiveClient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class StartPlaylistStreamAction
{
    public function __construct(
        private readonly YouTubeLiveClient $youTubeClient,
        private readonly FacebookLiveClient $facebookClient,
        private readonly InstagramLiveClient $instagramClient,
        private readonly TikTokLiveClient $tikTokClient
    ) {
    }

    public function handle(SocialAccount $account, Collection $mediaFiles, array $data): array
    {
        return match ($account->provider) {
            'youtube' => $this->forYouTube($account, $mediaFiles, $data),
            'facebook' => $this->forFacebook($account, $mediaFiles, $data),
            'instagram' => $this->forInstagram($account, $mediaFiles, $data),
            'tiktok' => $this->forTikTok($account, $mediaFiles, $data),
            default => throw new \RuntimeException('Unsupported platform for playlist streaming: ' . $account->provider),
        };
    }

    private function forYouTube(SocialAccount $account, Collection $mediaFiles, array $data): array
    {
        $broadcast = $this->youTubeClient->createBroadcast($account, (string) $data['title'], $data['description'] ?? null);

        LiveStreamJob::dispatch(
            $mediaFiles,
            (string) ($broadcast['rtmp_url'] ?? ''),
            $data['should_loop'] ?? true,
            $account->id
        );

        Log::info('YouTube playlist stream job dispatched', [
            'account_id' => $account->id,
            'broadcast_id' => $broadcast['broadcast_id'] ?? null,
            'media_count' => $mediaFiles->count(),
        ]);

        return $broadcast;
    }

    private function forFacebook(SocialAccount $account, Collection $mediaFiles, array $data): array
    {
        $broadcast = $this->facebookClient->createBroadcast($account, (string) $data['title'], $data['description'] ?? null);

        LiveStreamJob::dispatch(
            $mediaFiles,
            (string) ($broadcast['rtmp_url'] ?? ''),
            $data['should_loop'] ?? true,
            $account->id
        );

        Log::info('Facebook playlist stream job dispatched', [
            'account_id' => $account->id,
            'broadcast_id' => $broadcast['broadcast_id'] ?? null,
            'media_count' => $mediaFiles->count(),
        ]);

        return $broadcast;
    }

    private function forTikTok(SocialAccount $account, Collection $mediaFiles, array $data): array
    {
        return $this->tikTokClient->createBroadcast($account, (string) $data['title'], $data['description'] ?? null);
    }

    private function forInstagram(SocialAccount $account, Collection $mediaFiles, array $data): array
    {
        $broadcast = $this->instagramClient->createBroadcast($account, (string) $data['title'], $data['description'] ?? null);

        LiveStreamJob::dispatch(
            $mediaFiles,
            (string) ($broadcast['rtmp_url'] ?? ''),
            $data['should_loop'] ?? true,
            $account->id
        );

        Log::info('Instagram playlist stream job dispatched', [
            'account_id' => $account->id,
            'broadcast_id' => $broadcast['broadcast_id'] ?? null,
            'media_count' => $mediaFiles->count(),
        ]);

        return $broadcast;
    }
}
