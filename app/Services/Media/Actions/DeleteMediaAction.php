<?php

namespace App\Services\Media\Actions;

use App\Models\Media;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

class DeleteMediaAction
{
    /**
     * @return array{success: bool, message: string, status: int}
     */
    public function handle(User $user, Media $media): array
    {
        if ($media->path && Storage::disk('public')->exists($media->path)) {
            Storage::disk('public')->delete($media->path);
        }
        if ($media->thumbnail_path && Storage::disk('public')->exists($media->thumbnail_path)) {
            Storage::disk('public')->delete($media->thumbnail_path);
        }
        if ($media->optimized_path && Storage::disk('public')->exists($media->optimized_path)) {
            Storage::disk('public')->delete($media->optimized_path);
        }

        $media->delete();

        return [
            'success' => true,
            'message' => 'Media deleted successfully.',
            'status' => 200,
        ];
    }
}
