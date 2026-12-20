<?php

namespace App\Policies;

use App\Models\SocialAccount;
use App\Models\User;

class SocialAccountPolicy
{
    public function view(User $user, SocialAccount $socialAccount): bool
    {
        return $this->canAccess($user, $socialAccount);
    }

    public function update(User $user, SocialAccount $socialAccount): bool
    {
        return $this->canAccess($user, $socialAccount);
    }

    public function delete(User $user, SocialAccount $socialAccount): bool
    {
        return $this->canAccess($user, $socialAccount);
    }

    public function toggle(User $user, SocialAccount $socialAccount): bool
    {
        return $this->canAccess($user, $socialAccount);
    }

    public function refresh(User $user, SocialAccount $socialAccount): bool
    {
        return $this->canAccess($user, $socialAccount);
    }

    private function canAccess(User $user, SocialAccount $socialAccount): bool
    {
        $role = strtolower((string) $user->role);
        if (in_array($role, ['admin', 'super admin'], true)) {
            return true;
        }

        return $user->hasAccessToAccount($socialAccount->id);
    }
}

