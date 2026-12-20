<?php

namespace App\Services\Live;

use App\Models\LiveBroadcast;
use App\Models\SocialAccount;

class BroadcastHistoryService
{
    public function create(
        int $userId,
        SocialAccount $account,
        array $input,
        array $result,
        string $mode,
        ?array $mediaIds = null,
        ?array $extraMeta = null
    ): LiveBroadcast {
        $baseMeta = [
            'source' => 'api_v1_live_controller',
        ];
        if (is_array($extraMeta) && $extraMeta !== []) {
            $baseMeta = array_merge($baseMeta, $extraMeta);
        }

        return LiveBroadcast::query()->create([
            'user_id' => $userId,
            'social_account_id' => $account->id,
            'provider' => $account->provider,
            'mode' => $mode,
            'title' => $input['title'],
            'description' => $input['description'] ?? null,
            'broadcast_id' => $result['broadcast_id'] ?? null,
            'live_chat_id' => $result['live_chat_id'] ?? null,
            'server_url' => $result['server_url'] ?? null,
            'stream_key' => $result['stream_key'] ?? null,
            'share_url' => $result['share_url'] ?? null,
            'status' => 'live',
            'started_at' => now(),
            'should_loop' => (bool) ($input['should_loop'] ?? false),
            'media_ids' => $mediaIds,
            'meta' => $baseMeta,
        ]);
    }

    public function markEnded(int $socialAccountId, string $broadcastId, ?int $duration): void
    {
        $broadcast = LiveBroadcast::query()
            ->where('social_account_id', $socialAccountId)
            ->where('broadcast_id', $broadcastId)
            ->whereIn('status', ['live', 'starting'])
            ->latest('started_at')
            ->first();

        if (!$broadcast) {
            return;
        }

        $endedAt = now();
        $fallbackDuration = max(0, (int) $broadcast->started_at?->diffInSeconds($endedAt));

        $broadcast->update([
            'status' => 'ended',
            'ended_at' => $endedAt,
            'duration_seconds' => $duration ?? $fallbackDuration,
        ]);
    }
}
