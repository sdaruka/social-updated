<?php

namespace App\Services\Publishers;

use App\Interfaces\PublisherInterface;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Media;
use App\Services\YouTubeService;

class YouTubePublisher implements PublisherInterface
{
    protected $youTubeService;

    public function __construct(YouTubeService $youTubeService)
    {
        $this->youTubeService = $youTubeService;
    }

    public function publish(Post $post, SocialAccount $account): array
    {
        $versions = $post->versions ?? [];
        $commonTitle = $post->title;
        $commonContent = is_array($post->content) ? ($post->content['content'] ?? '') : (is_string($post->content) ? $post->content : '');
        $hashtags = $post->hashtags ?? (is_array($post->content) ? ($post->content['hashtags'] ?? '') : '');

        // ... (rest of logic uses $commonContent fallback for $desc)

        // Check explicit media selection first
        $selectedMediaIds = $versions['youtube']['media_ids'] ?? null;
        $videoMedia = null;

        if ($selectedMediaIds && is_array($selectedMediaIds) && !empty($selectedMediaIds)) {
            $videoMedia = $post->media()->whereIn('media.id', $selectedMediaIds)->where('media.type', 'video')->first();
            if (!$videoMedia) {
                return ['success' => false, 'error' => "YouTube ({$account->name}) skipped: Selected media must be a video."];
            }
        } else {
            $videoMedia = $post->media()->where('type', 'video')->first();
        }

        if (!$videoMedia) {
            if (!isset($selectedMediaIds)) {
                return ['success' => false, 'error' => "YouTube ({$account->name}) skipped: Video required."];
            }
        } else {
            $videoPath = $videoMedia->path;
            if (!file_exists($videoPath))
                $videoPath = storage_path('app/public/' . $videoMedia->path);

            $title = $versions['youtube']['title'] ?? $commonTitle;
            $desc = $versions['youtube']['description'] ?? ($commonContent . ($hashtags ? ' ' . $hashtags : ''));
            $vis = $versions['youtube']['visibility'] ?? 'public';
            $mfk = (bool) ($versions['youtube']['made_for_kids'] ?? false);
            $catId = $versions['youtube']['category_id'] ?? '22';

            // Check for thumbnail
            $thumbPath = null;
            if (isset($versions['youtube']['thumbnail_id'])) {
                $thumbMedia = Media::find($versions['youtube']['thumbnail_id']);
                if ($thumbMedia) {
                    $thumbPath = $thumbMedia->path;
                    if (!file_exists($thumbPath))
                        $thumbPath = storage_path('app/public/' . $thumbPath);
                }
            }

            return $this->youTubeService->publishVideo($account, $videoPath, $title, $desc, $vis, $thumbPath, $mfk, $catId);
        }

        return ['success' => false, 'error' => 'Unknown YouTube publishing error'];
    }
}
