<?php

namespace App\Policies;

use App\Models\Post;
use App\Models\User;

class PostPolicy
{
    public function view(User $user, Post $post): bool
    {
        return $this->canAccess($user, $post);
    }

    public function update(User $user, Post $post): bool
    {
        return $this->canAccess($user, $post);
    }

    public function delete(User $user, Post $post): bool
    {
        return $this->canAccess($user, $post);
    }

    public function retry(User $user, Post $post): bool
    {
        return $this->canAccess($user, $post);
    }

    private function canAccess(User $user, Post $post): bool
    {
        $role = strtolower((string) $user->role);
        if (in_array($role, ['admin', 'super admin'], true)) {
            return true;
        }

        return $user->hasAccessToPost($post);
    }
}

