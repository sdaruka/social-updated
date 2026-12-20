<?php

namespace App\Interfaces;

use App\Models\Post;
use App\Models\SocialAccount;

interface PublisherInterface
{
    /**
     * Publish a post to a specific social account.
     *
     * @param Post $post
     * @param SocialAccount $account
     * @return array Result ['success' => bool, 'data' => mixed, 'error' => ?string]
     */
    public function publish(Post $post, SocialAccount $account): array;
}
