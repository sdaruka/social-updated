<?php

namespace App\Services\Social\Actions;

use App\Models\SocialAccount;
use App\Models\User;

class DeleteSocialAccountAction
{
    /**
     * @return array{success: bool, message: string, status: int}
     */
    public function handle(User $user, SocialAccount $socialAccount): array
    {
        $isOwner = (int) $socialAccount->user_id === (int) $user->id;
        $isAdmin = in_array($user->role, ['admin', 'super admin']);

        if (!$isOwner && !$isAdmin) {
            if ($user->sharedAccounts()->where('social_account_id', $socialAccount->id)->exists()) {
                $user->sharedAccounts()->detach($socialAccount->id);
                return [
                    'success' => true,
                    'message' => 'Shared account removed from your profile',
                    'status' => 200,
                ];
            }

            return [
                'success' => false,
                'message' => 'Unauthorized',
                'status' => 403,
            ];
        }

        $socialAccount->delete();

        return [
            'success' => true,
            'message' => 'Account disconnected',
            'status' => 200,
        ];
    }
}
