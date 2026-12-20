<?php

namespace App\Services\Media\Actions;

use App\Models\Media;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;
use RuntimeException;

class ApplyWatermarkAction
{
    /**
     * Apply a watermark image to a video.
     */
    public function execute(Media $media, User $user, string $position = 'bottom_right'): string
    {
        // In a real app, this might come from User settings or a Brand model
        // For now, we'll look for a specific file or use a placeholder
        $watermarkPath = "watermarks/user_{$user->id}.png";
        $disk = config('filesystems.default');

        if (!Storage::disk($disk)->exists($watermarkPath)) {
            throw new RuntimeException('Watermark file not found. Please upload a brand logo first.');
        }

        $inputPath = $media->optimized_path ?? $media->path;
        $inputAbsolute = Storage::disk($disk)->path($inputPath);
        $watermarkAbsolute = Storage::disk($disk)->path($watermarkPath);

        $outputPath = "media/watermarked/{$media->id}.mp4";
        $outputAbsolute = Storage::disk($disk)->path($outputPath);

        Storage::disk($disk)->makeDirectory(dirname($outputPath));

        $overlayFilter = $this->getOverlayFilter($position);

        $process = new Process([
            'nice',
            '-n',
            '10',
            'ffmpeg',
            '-y',
            '-i',
            $inputAbsolute,
            '-i',
            $watermarkAbsolute,
            '-filter_complex',
            "[1:v]scale=200:-1[wm];[0:v][wm]{$overlayFilter}",
            '-c:v',
            'libx264',
            '-preset',
            'veryfast',
            '-c:a',
            'copy',
            $outputAbsolute
        ]);

        $process->setTimeout(600);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }

        return $outputPath;
    }

    private function getOverlayFilter(string $position): string
    {
        return match ($position) {
            'top_left' => 'overlay=20:20',
            'top_right' => 'overlay=main_w-overlay_w-20:20',
            'bottom_left' => 'overlay=20:main_h-overlay_h-20',
            'bottom_right' => 'overlay=main_w-overlay_w-20:main_h-overlay_h-20',
            default => 'overlay=main_w-overlay_w-20:main_h-overlay_h-20',
        };
    }
}
