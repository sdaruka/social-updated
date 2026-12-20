<?php

namespace App\Services\Publishers;

use App\Interfaces\PublisherInterface;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Media;
use App\Services\TikTokService;
use Illuminate\Support\Facades\Storage;

class TikTokPublisher implements PublisherInterface
{
    protected $tikTokService;

    public function __construct(TikTokService $tikTokService)
    {
        $this->tikTokService = $tikTokService;
    }

    public function publish(Post $post, SocialAccount $account): array
    {
        $versions = $post->versions ?? [];
        $commonContent = is_array($post->content) ? ($post->content['content'] ?? '') : (is_string($post->content) ? $post->content : '');
        $hashtags = $post->hashtags ?? (is_array($post->content) ? ($post->content['hashtags'] ?? '') : '');

        $selectedMediaIds = $versions['tiktok']['media_ids'] ?? null;
        $videoMedia = null;

        if ($selectedMediaIds && is_array($selectedMediaIds) && !empty($selectedMediaIds)) {
            $videoMedia = $post->media()->whereIn('media.id', $selectedMediaIds)->where('media.type', 'video')->first();
            if (!$videoMedia) {
                return ['success' => false, 'error' => "TikTok ({$account->name}) skipped: Selected media must be a video."];
            }
        } else {
            $videoMedia = $post->media()->where('type', 'video')->first();
        }

        if (!$videoMedia) {
            if (!isset($selectedMediaIds)) {
                return ['success' => false, 'error' => "TikTok ({$account->name}) skipped: Video required."];
            }
        } else {
            $videoPath = $videoMedia->path;
            if (!file_exists($videoPath))
                $videoPath = storage_path('app/public/' . $videoMedia->path);

            $caption = $versions['tiktok']['content'] ?? ($commonContent . ($hashtags ? ' ' . $hashtags : ''));
            $tiktokOptions = [
                // Default to SELF_ONLY for unaudited clients (required by TikTok)
                'privacy_level' => $versions['tiktok']['privacy_level'] ?? 'SELF_ONLY',
                // Interactions: Use boolean directly if available in versions, fallback to default allowed (false means disabled)
                'disable_comment' => isset($versions['tiktok']['disable_comment']) ? (bool) $versions['tiktok']['disable_comment'] : false,
                'disable_duet' => isset($versions['tiktok']['disable_duet']) ? (bool) $versions['tiktok']['disable_duet'] : false,
                'disable_stitch' => isset($versions['tiktok']['disable_stitch']) ? (bool) $versions['tiktok']['disable_stitch'] : false,
                // AI Generated flag
                'ai_generated' => (bool) ($versions['tiktok']['ai_generated_content'] ?? false),
                // Commercial disclosure (TikTok audit requirement)
                'brand_content_toggle' => isset($versions['tiktok']['brand_content_toggle']) ? (bool) $versions['tiktok']['brand_content_toggle'] : false,
                'brand_organic_toggle' => isset($versions['tiktok']['brand_organic_toggle']) ? (bool) $versions['tiktok']['brand_organic_toggle'] : false,
            ];

            $videoUrl = url(Storage::url($videoMedia->path));

            // Use FILE_UPLOAD method instead of PULL_FROM_URL to avoid timeouts
            // FILE_UPLOAD directly uploads video chunks, while PULL_FROM_URL requires TikTok
            // servers to download from our server which can timeout after 10 minutes
            return $this->tikTokService->publishVideo($account, $videoPath, $caption, $tiktokOptions);
        }

        return ['success' => false, 'error' => 'Unknown TikTok publishing error'];
    }
}
