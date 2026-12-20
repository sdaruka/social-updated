<?php

namespace Database\Factories;

use App\Models\Media;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class MediaFactory extends Factory
{
    protected $model = Media::class;

    public function definition()
    {
        return [
            'user_id' => User::factory(),
            'type' => 'video',
            'path' => 'videos/test.mp4',
            'filename' => 'test.mp4',
            'mime_type' => 'video/mp4',
            'size' => 1024,
            'status' => 'ready',
        ];
    }
}
