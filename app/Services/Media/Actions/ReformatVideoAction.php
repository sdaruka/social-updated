<?php

namespace App\Services\Media\Actions;

use App\Models\Media;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;
use RuntimeException;

class ReformatVideoAction
{
    /**
     * Supported Aspect Ratios
     */
    public const RATIO_9_16 = '9:16';  // TikTok, Reels, Shorts
    public const RATIO_16_9 = '16:9';  // YouTube, Facebook
    public const RATIO_1_1 = '1:1';    // Instagram Feed

    /**
     * Reformat a video to a target aspect ratio.
     */
    public function execute(Media $media, string $targetRatio, string $method = 'pad'): string
    {
        if ($media->type !== 'video') {
            throw new RuntimeException('Only videos can be reformatted.');
        }

        $disk = $media->disk ?? config('filesystems.default');
        $inputPath = $media->optimized_path ?? $media->path;
        $inputAbsolute = Storage::disk($disk)->path($inputPath);

        // Define output path
        $extension = pathinfo($inputPath, PATHINFO_EXTENSION);
        $safeRatio = str_replace(':', '_', $targetRatio);
        $outputPath = "media/reformatted/{$media->id}_{$safeRatio}_{$method}.{$extension}";
        $outputAbsolute = Storage::disk($disk)->path($outputPath);

        // Ensure directory exists
        Storage::disk($disk)->makeDirectory(dirname($outputPath));

        $filters = $this->getFfmpegFilters($targetRatio, $method);

        $process = new Process([
            'nice',
            '-n',
            '10',
            'ffmpeg',
            '-y',
            '-i',
            $inputAbsolute,
            '-vf',
            $filters,
            '-c:v',
            'libx264',
            '-preset',
            'veryfast',
            '-crf',
            '23',
            '-c:a',
            'copy', // Keep original audio
            $outputAbsolute
        ]);

        $process->setTimeout(600); // 10 minutes
        $process->run();

        if (!$process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }

        return $outputPath;
    }

    /**
     * Build FFmpeg filter string for target ratio and method.
     */
    private function getFfmpegFilters(string $ratio, string $method): string
    {
        // Target dimensions (standardizing on 1080p width/height depending on orientation)
        $targets = [
            self::RATIO_9_16 => [1080, 1920],
            self::RATIO_16_9 => [1920, 1080],
            self::RATIO_1_1 => [1080, 1080],
        ];

        [$tw, $th] = $targets[$ratio] ?? [1080, 1920];

        if ($method === 'pad') {
            // Scale to fit within target and pad with black bars
            return "scale=w={$tw}:h={$th}:force_original_aspect_ratio=decrease,pad={$tw}:{$th}:(ow-iw)/2:(oh-ih)/2";
        }

        if ($method === 'crop') {
            // Scale to fill target and crop excess
            return "scale=w={$tw}:h={$th}:force_original_aspect_ratio=increase,crop={$tw}:{$th}";
        }

        return "scale={$tw}:{$th}";
    }
}
