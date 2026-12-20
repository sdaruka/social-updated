<?php

namespace App\Services\Publishers;

use App\Interfaces\PublisherInterface;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\FacebookService;

class FacebookPublisher implements PublisherInterface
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
        $msg = $versions['facebook']['content'] ?? ($commonContent . ($hashtags ? ' ' . $hashtags : ''));
        
        // Check if both video and images exist
        $videoMedia = $post->media()->where('type', 'video')->first();
        $imageMedia = $post->media()->where('type', 'image')->get();
        
        $hasBoth = $videoMedia && $imageMedia->count() > 0;
        
        if ($hasBoth) {
            $data = [];
            // Post video first
            $p = $videoMedia->path;
            if (!file_exists($p)) $p = storage_path('app/public/' . $videoMedia->path);
            $videoFiles = [['path' => $p, 'type' => 'video', 'url' => asset('storage/' . $videoMedia->path)]];
            
            $fbRes1 = $this->facebookService->publishToFacebookPage($account, $msg, $videoFiles);
            if ($fbRes1['success']) {
                $data['video'] = $fbRes1['data'];
            } else {
                return ['success' => false, 'error' => 'Facebook (' . $account->name . ' - Video): ' . ($fbRes1['error'] ?? 'Unknown error')];
            }
            
            // Then post images
            $imageFiles = [];
            foreach ($imageMedia as $m) {
                $p = $m->path;
                if (!file_exists($p)) $p = storage_path('app/public/' . $m->path);
                $imageFiles[] = ['path' => $p, 'type' => 'image', 'url' => asset('storage/' . $m->path)];
            }
            
            $fbRes2 = $this->facebookService->publishToFacebookPage($account, $msg, $imageFiles);
            if ($fbRes2['success']) {
                $data['images'] = $fbRes2['data'];
            } else {
                return ['success' => false, 'error' => 'Facebook (' . $account->name . ' - Images): ' . ($fbRes2['error'] ?? 'Unknown error')];
            }

            return ['success' => true, 'data' => $data];
        } else {
            // Single media type - post once
            $mediaFiles = [];
            if ($videoMedia) {
                 $p = $videoMedia->path;
                 if (!file_exists($p)) $p = storage_path('app/public/' . $videoMedia->path);
                 $mediaFiles[] = ['path' => $p, 'type' => 'video', 'url' => asset('storage/' . $videoMedia->path)];
            } else {
                 foreach ($imageMedia as $m) {
                     $p = $m->path;
                     if (!file_exists($p)) $p = storage_path('app/public/' . $m->path);
                     $mediaFiles[] = ['path' => $p, 'type' => 'image', 'url' => asset('storage/' . $m->path)];
                 }
            }
            
            // NEW: Facebook Reels Support
            $isReel = !empty($versions['facebook']['is_reel']) || ($videoMedia && !$imageMedia->count());

            if ($isReel && $videoMedia) {
                $p = $videoMedia->path;
                if (!file_exists($p)) $p = storage_path('app/public/' . $videoMedia->path);
                return $this->facebookService->publishReelToFacebookPage($account, $msg, $p);
            }

            return $this->facebookService->publishToFacebookPage($account, $msg, $mediaFiles);
        }
    }
}
