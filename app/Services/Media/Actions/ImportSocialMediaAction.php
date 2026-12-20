<?php

namespace App\Services\Media\Actions;

use App\Jobs\ImportMediaJob;
use App\Models\Media;
use App\Models\User;
use App\Services\Social\FacebookService;
use App\Services\Social\TikTokService;
use App\Services\Social\YouTubeService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImportSocialMediaAction
{
    public function __construct(
        private readonly FacebookService $facebookService,
        private readonly YouTubeService $youtubeService,
        private readonly TikTokService $tiktokService,
    ) {
    }

    public function handle(User $user, int $accountId, string $mediaId): array
    {
        // Prevent timeout for large remote downloads/import bootstrap.
        set_time_limit(0);

        $account = $user->allAccessibleSocialAccounts()->where('id', $accountId)->first();
        if (!$account) {
            return [
                'success' => false,
                'status' => 404,
                'body' => ['error' => 'Social account not found or unauthorized.'],
            ];
        }

        $details = $this->fetchSocialMediaDetails($account, $mediaId);
        if (!$details['success']) {
            return [
                'success' => false,
                'status' => 502,
                'provider' => (string) $account->provider,
                'error' => 'API Error: ' . ($details['error'] ?? 'Unknown error'),
            ];
        }

        $mediaData = $details['data'] ?? [];
        $remoteUrl = $mediaData['media_url'] ?? null;
        $mediaType = $mediaData['media_type'] ?? 'VIDEO';
        $isImage = ($mediaType === 'IMAGE' || $mediaType === 'CAROUSEL_ALBUM');

        $originalTitle = $mediaData['caption'] ?? $mediaData['title'] ?? 'Untitled Import';
        $thumbnailUrl = $mediaData['thumbnail_url'] ?? null;

        if (!$isImage) {
            $media = Media::create([
                'user_id' => (int) $user->id,
                'filename' => 'importing_' . $mediaId,
                'path' => '',
                'url' => '',
                'mime_type' => 'video/mp4',
                'type' => 'video',
                'status' => 'pending',
                'metadata' => [
                    'original_title' => $originalTitle,
                    'social_media_id' => $mediaId,
                    'thumbnail_url' => $thumbnailUrl,
                    'source_provider' => $account->provider,
                ],
            ]);

            $jobSourceUrl = $mediaData['permalink'] ?? $mediaData['media_url'] ?? null;

            ImportMediaJob::dispatch($media, $account, $mediaId, [
                'title' => $originalTitle,
                'thumbnail_url' => $thumbnailUrl,
                'source_url' => $jobSourceUrl,
            ]);

            return [
                'success' => true,
                'status' => 200,
                'body' => [
                    'success' => true,
                    'message' => 'Video import started in background.',
                    'media' => [
                        'id' => $media->id,
                        'filename' => $originalTitle,
                        'thumbnail_url' => $thumbnailUrl,
                        'type' => 'video',
                        'status' => 'pending',
                        'is_processed' => false,
                    ],
                ],
            ];
        }

        if (!$remoteUrl) {
            return [
                'success' => false,
                'status' => 422,
                'body' => ['success' => false, 'message' => 'No direct download URL found.'],
            ];
        }

        $tempDir = storage_path('app/temp_imports');
        if (!file_exists($tempDir)) {
            @mkdir($tempDir, 0755, true);
        }

        $tempPath = $tempDir . DIRECTORY_SEPARATOR . 'social_' . uniqid('', true) . '.tmp';

        try {
            $response = Http::withOptions([
                'sink' => $tempPath,
                'timeout' => 60,
            ])->get($remoteUrl);

            if (!$response->successful()) {
                @unlink($tempPath);

                return [
                    'success' => false,
                    'status' => 422,
                    'body' => ['success' => false, 'message' => 'Failed to download image: ' . $response->status()],
                ];
            }
        } catch (\Throwable $e) {
            @unlink($tempPath);

            return [
                'success' => false,
                'status' => 422,
                'body' => ['success' => false, 'message' => 'Download exception: ' . $e->getMessage()],
            ];
        }

        if (!file_exists($tempPath) || filesize($tempPath) === 0) {
            @unlink($tempPath);

            return [
                'success' => false,
                'status' => 422,
                'body' => ['success' => false, 'message' => 'Downloaded file is empty.'],
            ];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $tempPath);
        finfo_close($finfo);

        $extension = 'jpg';
        if (str_contains((string) $mimeType, 'png')) {
            $extension = 'png';
        }
        if (str_contains((string) $mimeType, 'webp')) {
            $extension = 'webp';
        }

        $slug = Str::slug($originalTitle);
        if ($slug === '') {
            $slug = 'imported_' . $mediaId;
        }
        $slug = Str::limit($slug, 100, '');
        $filename = $slug . '_' . Str::random(5) . '.' . $extension;
        $path = 'media/' . $user->id . '/' . $filename;

        Storage::disk('public')->put($path, fopen($tempPath, 'r'));
        @unlink($tempPath);

        $media = Media::create([
            'user_id' => (int) $user->id,
            'filename' => $filename,
            'path' => $path,
            'url' => Storage::url($path),
            'mime_type' => $mimeType,
            'type' => 'image',
            'size' => Storage::disk('public')->size($path),
            'metadata' => [
                'original_title' => $originalTitle,
                'social_media_id' => $mediaId,
            ],
        ]);

        return [
            'success' => true,
            'status' => 200,
            'body' => [
                'success' => true,
                'media' => [
                    'id' => $media->id,
                    'filename' => $media->filename,
                    'url' => $media->url,
                    'type' => $media->type,
                ],
            ],
        ];
    }

    private function fetchSocialMediaDetails($account, string $mediaId): array
    {
        if ($account->provider === 'facebook' || $account->provider === 'instagram') {
            return $this->facebookService->getMediaDetails($account, $mediaId);
        }

        if ($account->provider === 'youtube' || ($account->provider === 'google' && ($account->metadata['type'] ?? '') === 'youtube_channel')) {
            return $this->youtubeService->getVideoDetails($account, $mediaId);
        }

        if ($account->provider === 'tiktok') {
            return $this->tiktokService->getVideoDetails($account, $mediaId);
        }

        return ['success' => false, 'error' => 'Provider not supported'];
    }
}
