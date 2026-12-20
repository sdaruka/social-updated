<?php

namespace App\Services\Media\Actions;

use App\Http\Controllers\Api\AttachmentProxyController;
use App\Models\User;
use App\Services\Social\FacebookService;
use App\Services\Social\TikTokService;
use App\Services\Social\YouTubeService;

class ListSocialImportMediaAction
{
    public function __construct(
        private readonly FacebookService $facebookService,
        private readonly YouTubeService $youtubeService,
        private readonly TikTokService $tiktokService,
    ) {
    }

    public function handle(User $user, int $accountId, int $limit = 90): array
    {
        $limit = max(1, min($limit, 90));
        $account = $user->allAccessibleSocialAccounts()->where('id', $accountId)->first();
        if (!$account) {
            return [
                'success' => false,
                'status' => 404,
                'body' => ['error' => 'Social account not found or unauthorized.'],
            ];
        }

        if ($account->provider === 'facebook' || $account->provider === 'instagram') {
            $result = $account->provider === 'facebook'
                ? $this->facebookService->getFacebookPageMedia($account, $limit)
                : $this->facebookService->getInstagramMedia($account, $limit);

            if ($result['success']) {
                $data = array_map(function ($item) {
                    if (isset($item['thumbnail_url'])) {
                        $item['thumbnail_url'] = AttachmentProxyController::proxify($item['thumbnail_url']);
                    }
                    if (isset($item['media_url'])) {
                        $item['media_url'] = AttachmentProxyController::proxify($item['media_url']);
                    }

                    return $item;
                }, $result['data']);

                return [
                    'success' => true,
                    'status' => 200,
                    'body' => $data,
                ];
            }

            return [
                'success' => false,
                'status' => 502,
                'provider' => (string) $account->provider,
                'error' => $result['error'] ?? 'Provider error',
            ];
        }

        if ($account->provider === 'youtube' || ($account->provider === 'google' && ($account->metadata['type'] ?? '') === 'youtube_channel')) {
            if (!$user->can_import_youtube) {
                return [
                    'success' => false,
                    'status' => 403,
                    'body' => ['error' => 'YouTube import is not enabled for your account. Please contact admin.'],
                ];
            }

            $result = $this->youtubeService->listVideos($account, $limit);
            if ($result['success']) {
                $mapped = array_map(function ($video) {
                    return [
                        'id' => $video['id'],
                        'caption' => $video['title'],
                        'media_type' => 'VIDEO',
                        'thumbnail_url' => $video['thumbnail_url'],
                        'permalink' => $video['permalink'],
                        'timestamp' => $video['published_at'],
                        'media_product_type' => 'VIDEO',
                    ];
                }, $result['data']);

                return [
                    'success' => true,
                    'status' => 200,
                    'body' => $mapped,
                ];
            }

            return [
                'success' => false,
                'status' => 502,
                'provider' => 'youtube',
                'error' => $result['error'] ?? 'Provider error',
            ];
        }

        if ($account->provider === 'tiktok') {
            $result = $this->tiktokService->listVideos($account, $limit);
            if ($result['success']) {
                $mapped = array_map(function ($video) {
                    return [
                        'id' => $video['id'],
                        'caption' => $video['title'],
                        'media_type' => 'VIDEO',
                        'thumbnail_url' => $video['cover_image_url'] ?? '',
                        'permalink' => $video['permalink'] ?? ($video['share_url'] ?? ''),
                        'timestamp' => $video['create_time'],
                        'media_product_type' => 'VIDEO',
                    ];
                }, $result['data'] ?? []);

                return [
                    'success' => true,
                    'status' => 200,
                    'body' => $mapped,
                ];
            }

            return [
                'success' => false,
                'status' => 502,
                'provider' => 'tiktok',
                'error' => $result['error'] ?? 'Provider error',
            ];
        }

        return [
            'success' => false,
            'status' => 400,
            'provider' => (string) $account->provider,
            'error_code' => 'THIRD_PARTY_UNSUPPORTED',
            'error' => 'Provider not supported for import yet.',
        ];
    }
}
