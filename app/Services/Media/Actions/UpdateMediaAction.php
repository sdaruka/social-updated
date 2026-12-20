<?php

namespace App\Services\Media\Actions;

use App\Models\Media;
use App\Models\User;

class UpdateMediaAction
{
    public function handle(User $user, Media $media, array $data): ?Media
    {
        $payload = [];
        if (array_key_exists('filename', $data)) {
            $payload['filename'] = $data['filename'];
        }
        if (array_key_exists('watermark_text', $data)) {
            $payload['watermark_text'] = $data['watermark_text'];
        }

        if (!empty($payload)) {
            $media->update($payload);
        }

        return $media->fresh();
    }
}
