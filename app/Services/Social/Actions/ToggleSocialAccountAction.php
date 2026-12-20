<?php

namespace App\Services\Social\Actions;

use App\Models\SocialAccount;

class ToggleSocialAccountAction
{
    public function handle(SocialAccount $socialAccount): bool
    {
        $socialAccount->update([
            'is_active' => !$socialAccount->is_active,
        ]);

        return (bool) $socialAccount->is_active;
    }
}
