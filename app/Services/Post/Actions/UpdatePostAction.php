<?php

namespace App\Services\Post\Actions;

use App\Models\Post;
use App\Models\SocialAccount;

class UpdatePostAction
{
    public function handle($user, Post $post, array $payload): array
    {
        $isDraft = ($payload['status'] ?? null) === 'draft';
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        foreach (($payload['platform_accounts'] ?? []) as $accountId) {
            if (!in_array($accountId, $accessibleAccountIds)) {
                return [
                    'success' => false,
                    'status' => 403,
                    'message' => "Account ID $accountId is not accessible.",
                ];
            }
        }

        $selectedAccounts = !empty($payload['platform_accounts'])
            ? SocialAccount::whereIn('id', $payload['platform_accounts'])->get()
            : collect();
        $platforms = $selectedAccounts->pluck('provider')->unique()->values()->toArray();

        $scheduledAt = null;
        if (!empty($payload['scheduled_at'])) {
            $scheduledAt = \Carbon\Carbon::parse($payload['scheduled_at']);
            if ($scheduledAt->isPast() && $post->status === 'scheduled' && !$isDraft) {
                return [
                    'success' => false,
                    'status' => 422,
                    'message' => 'Scheduled time must be in the future.',
                ];
            }
        }

        $finalStatus = $isDraft ? 'draft' : ($scheduledAt ? 'scheduled' : 'processing');

        $post->update([
            'status' => $finalStatus,
            'scheduled_at' => $scheduledAt,
            'platforms' => $platforms,
            'platform_accounts' => $payload['platform_accounts'] ?? $post->platform_accounts,
            'title' => $payload['title'] ?? null,
            'content' => $payload['content'] ?? null,
            'hashtags' => $payload['hashtags'] ?? null,
            'versions' => $payload['versions'] ?? [],
        ]);

        if (array_key_exists('media', $payload)) {
            $post->media()->sync($payload['media'] ?? []);
        }

        if ($finalStatus === 'processing') {
            foreach ($selectedAccounts as $account) {
                \App\Jobs\PublishPostJob::dispatch($post, $account);
            }
        }

        return [
            'success' => true,
            'status' => 200,
            'message' => $isDraft ? 'Draft updated successfully' : 'Post updated successfully',
            'post' => $post->load('media'),
        ];
    }
}
