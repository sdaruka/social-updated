<?php

namespace App\Services\Repurpose;

use App\Models\Media;
use App\Services\Media\Actions\ReformatVideoAction;

class VideoTransformService
{
    public function __construct(private readonly ReformatVideoAction $reformat)
    {
    }

    /**
     * @param array<int,string> $platforms
     * @return array<string,string> platform => output path
     */
    public function transform(Media $media, array $platforms, string $method = 'pad'): array
    {
        $outputs = [];

        foreach ($platforms as $platform) {
            $ratio = $this->ratioForPlatform($platform);
            $outputs[$platform] = $this->reformat->execute($media, $ratio, $method);
        }

        return $outputs;
    }

    private function ratioForPlatform(string $platform): string
    {
        return match (strtolower($platform)) {
            'youtube' => ReformatVideoAction::RATIO_16_9,
            'tiktok', 'instagram_reel', 'instagram_reels', 'facebook_reel', 'youtube_short', 'shorts' => ReformatVideoAction::RATIO_9_16,
            default => ReformatVideoAction::RATIO_9_16,
        };
    }
}
