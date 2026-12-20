<?php

namespace App\Policies;

use App\Models\Media;
use App\Models\User;

class MediaPolicy
{
    public function view(User $user, Media $media): bool
    {
        return $this->canAccess($user, $media);
    }

    public function update(User $user, Media $media): bool
    {
        return $this->canAccess($user, $media);
    }

    public function delete(User $user, Media $media): bool
    {
        return $this->canAccess($user, $media);
    }

    public function reformat(User $user, Media $media): bool
    {
        return $this->canAccess($user, $media);
    }

    public function extractFrames(User $user, Media $media): bool
    {
        return $this->canAccess($user, $media);
    }

    public function applyWatermark(User $user, Media $media): bool
    {
        return $this->canAccess($user, $media);
    }

    public function stream(User $user, Media $media): bool
    {
        return $this->canAccess($user, $media);
    }

    private function canAccess(User $user, Media $media): bool
    {
        $role = strtolower((string) $user->role);
        if (in_array($role, ['admin', 'super admin'], true)) {
            return true;
        }

        return (int) $media->user_id === (int) $user->id;
    }
}

