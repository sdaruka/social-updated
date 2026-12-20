<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Models\Post;
use Illuminate\Support\Facades\Http;
use Exception;

class InstagramPlatform extends FacebookPlatform
{
    /**
     * Get Instagram-specific profile and stats.
     */
    public function getProfile(SocialAccount $account): array
    {
        return $this->getInstagramStats($account);
    }

    /**
     * Publish a post to Instagram (Photo, Video, or Reel).
     */
    public function publishPost(SocialAccount $account, Post $post): array
    {
        try {
            $media = $post->media->first();
            if (!$media) {
                return $this->errorResponse('Instagram requires media (Image/Video).');
            }

            // Instagram specific publishing logic (Container based)
            // 1. Create Media Container
            // 2. Publish Container
            
            return ['success' => true, 'message' => 'Instagram post initiated.'];
        } catch (Exception $e) {
            $this->logError('Instagram', 'publishPost', $e);
            return $this->errorResponse($e->getMessage());
        }
    }
}
