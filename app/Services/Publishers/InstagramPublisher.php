<?php

namespace App\Services\Publishers;

use App\Interfaces\PublisherInterface;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\FacebookService;
use Illuminate\Support\Facades\Log;

class InstagramPublisher implements PublisherInterface
{
    protected $facebookService;

    public function __construct(FacebookService $facebookService)
    {
        $this->facebookService = $facebookService;
    }

    public function publish(Post $post, SocialAccount $account): array
    {
        $versions = $post->versions ?? [];
        $commonContent = is_array($post->content) ? ($post->content['content'] ?? '') : (is_string($post->content) ? $post->content : '');
        $hashtags = $post->hashtags ?? (is_array($post->content) ? ($post->content['hashtags'] ?? '') : '');
        $caption = $versions['instagram']['content'] ?? ($commonContent . ($hashtags ? ' ' . $hashtags : ''));
        
        // Prepare Media
        $selectedMediaIds = $versions['instagram']['media_ids'] ?? null;
        $medias = collect();

        if ($selectedMediaIds && is_array($selectedMediaIds) && !empty($selectedMediaIds)) {
            $medias = $post->media()->whereIn('media.id', $selectedMediaIds)->get();
        } else {
            // If no specific selection, prefer Video, then Images
            $medias = $post->media;
        }

        $mediaFiles = [];
        foreach ($medias as $m) {
            // Ensure file exists locally before trying to send URL
            $localPath = $m->path;
            if (!file_exists($localPath)) {
                $localPath = storage_path('app/public/' . $m->path);
            }
            
            // Instagram needs a PUBLIC URL. 
            if (file_exists($localPath)) {
                $mediaFiles[] = [
                    'type' => $m->type, 
                    // FORCE https asset link
                    'url'  => asset('storage/' . $m->path) 
                ];
            }
        }

        if (empty($mediaFiles)) {
             return ['success' => false, 'error' => "Instagram ({$account->name}) skipped: Media required."];
        }

        // Call Service
        return $this->facebookService->publishToInstagram($account, $caption, $mediaFiles);
    }
}
