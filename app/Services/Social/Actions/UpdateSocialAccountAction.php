<?php

namespace App\Services\Social\Actions;

use App\Models\SocialAccount;
use App\Traits\SanitizesUtf8;

class UpdateSocialAccountAction
{
    use SanitizesUtf8;

    public function handle(SocialAccount $socialAccount, string $name): void
    {
        $socialAccount->update([
            'name' => $this->scrubUtf8($name),
        ]);
    }
}
