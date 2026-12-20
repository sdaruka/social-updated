<?php

namespace App\Services\Post\Actions;

use App\Models\SocialAccount;
use App\Services\Social\TikTokService;
use App\Support\Observability\ObservabilityContext;
use Illuminate\Support\Facades\Log;

class CreatePostAction
{
    public function __construct(
        private readonly TikTokService $tikTokService,
    ) {
    }

    public function handle($user, array $payload): array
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

        if (!$isDraft && in_array('tiktok', $platforms, true)) {
            foreach ($selectedAccounts->where('provider', 'tiktok') as $account) {
                $creatorInfo = $this->tikTokService->getCreatorInfo($account);
                if ($creatorInfo['success'] && isset($creatorInfo['data']['can_post']) && !$creatorInfo['data']['can_post']) {
                    return [
                        'success' => false,
                        'status' => 422,
                        'message' => 'TikTok account (@' . ($account->name ?? 'Unknown') . '): ' . ($creatorInfo['data']['error_message'] ?? 'Unable to post at this moment.'),
                    ];
                }

                if ($creatorInfo['success'] && !empty($payload['media'])) {
                    $maxDuration = $creatorInfo['data']['max_video_post_duration_sec'] ?? 0;
                    if ($maxDuration > 0) {
                        $mediaItems = \App\Models\Media::whereIn('id', $payload['media'])->where('type', 'video')->get();
                        foreach ($mediaItems as $video) {
                            if ($video->duration > $maxDuration) {
                                return [
                                    'success' => false,
                                    'status' => 422,
                                    'message' => "Video '{$video->filename}' is too long for TikTok. Maximum allowed is {$maxDuration} seconds.",
                                ];
                            }
                        }
                    }
                }
            }
        }

        $scheduledAt = null;
        if (!empty($payload['scheduled_at'])) {
            $scheduledAt = \Carbon\Carbon::parse($payload['scheduled_at']);
            if ($scheduledAt->isPast() && !$isDraft) {
                return [
                    'success' => false,
                    'status' => 422,
                    'message' => 'Scheduled time must be in the future.',
                ];
            }
        }

        $versions = $payload['versions'] ?? [];
        $commonTitle = $payload['title'] ?? null;
        $commonContent = $payload['content'] ?? null;
        $hashtags = !empty($payload['hashtags']) ? ' ' . $payload['hashtags'] : '';

        if (!$isDraft) {
            if (in_array('youtube', $platforms, true)) {
                if (empty($versions['youtube']['title'])) {
                    if (!$commonTitle) {
                        return ['success' => false, 'status' => 422, 'message' => 'Title is required for YouTube.'];
                    }
                    $versions['youtube']['title'] = $commonTitle;
                }
                if (empty($versions['youtube']['visibility'])) {
                    $versions['youtube']['visibility'] = 'public';
                }
                if (!isset($versions['youtube']['made_for_kids'])) {
                    $versions['youtube']['made_for_kids'] = false;
                }
                if (empty($versions['youtube']['category_id'])) {
                    $versions['youtube']['category_id'] = '22';
                }
            }

            if (in_array('tiktok', $platforms, true) && !isset($versions['tiktok']['ai_generated_content'])) {
                $versions['tiktok']['ai_generated_content'] = false;
            }

            if (in_array('twitter', $platforms, true) && empty($versions['twitter']['content'])) {
                $versions['twitter']['content'] = substr((string) $commonContent . $hashtags, 0, 280);
            }
        }

        if (empty($commonTitle) && isset($versions['tiktok']['content'])) {
            $commonTitle = $versions['tiktok']['content'];
        }
        if (empty($commonContent) && isset($versions['tiktok']['content'])) {
            $commonContent = $versions['tiktok']['content'];
        }

        try {
            $finalStatus = $isDraft ? 'draft' : ($scheduledAt ? 'scheduled' : 'processing');

            $post = $user->posts()->create([
                'status' => $finalStatus,
                'scheduled_at' => $scheduledAt,
                'platforms' => $platforms,
                'platform_accounts' => $payload['platform_accounts'] ?? [],
                'title' => $commonTitle,
                'content' => $commonContent,
                'hashtags' => $payload['hashtags'] ?? null,
                'versions' => $versions,
            ]);

            if (!empty($payload['media'])) {
                $post->media()->attach($payload['media']);
            }

            if ($finalStatus === 'processing') {
                foreach ($selectedAccounts as $account) {
                    \App\Jobs\PublishPostJob::dispatch($post, $account);
                    Log::info('Post publish job dispatched', ObservabilityContext::context([
                        'post_id' => $post->id,
                        'account_id' => $account->id,
                        'provider' => $account->provider,
                    ]));
                }
            }

            return [
                'success' => true,
                'status' => 200,
                'message' => $isDraft ? 'Post saved as draft' : ($scheduledAt ? 'Post scheduled successfully' : 'Post is being published'),
                'post' => $post->load('media'),
            ];
        } catch (\Exception $e) {
            Log::error('Post creation failed', ObservabilityContext::context([
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]));

            return [
                'success' => false,
                'status' => 500,
                'message' => 'Failed to create post: ' . $e->getMessage(),
            ];
        }
    }
}
