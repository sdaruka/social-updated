<?php

namespace App\Services\Media\Actions;

use App\Models\User;

class GetMediaStatusAction
{
    public function handle(User $user, array $ids): array
    {
        return $user->media()
            ->whereIn('id', $ids)
            ->get()
            ->mapWithKeys(function ($media) {
                return [
                    (string) $media->id => [
                        'status' => $media->status,
                        'url' => $media->url,
                        'thumbnail_url' => $media->thumbnail_url,
                        'error_message' => $media->error_message,
                    ],
                ];
            })
            ->toArray();
    }
}
