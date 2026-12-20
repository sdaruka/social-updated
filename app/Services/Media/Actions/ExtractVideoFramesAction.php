<?php

namespace App\Services\Media\Actions;

use App\Models\Media;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;
use RuntimeException;

class ExtractVideoFramesAction
{
    /**
     * Extract multiple frames from a video for thumbnail selection.
     */
    public function execute(Media $media, int $count = 5): array
    {
        if ($media->type !== 'video') {
            throw new RuntimeException('Media is not a video.');
        }

        $disk = $media->disk ?? config('filesystems.default');
        $inputPath = $media->optimized_path ?? $media->path;
        $inputAbsolute = Storage::disk($disk)->path($inputPath);

        // Get duration
        $duration = $media->metadata['duration'] ?? $this->getDuration($inputAbsolute);

        $frames = [];
        $interval = $duration / ($count + 1);

        for ($i = 1; $i <= $count; $i++) {
            $timestamp = round($interval * $i, 2);
            $outputPath = "media/temp_thumbs/{$media->id}_frame_{$i}.jpg";
            $outputAbsolute = Storage::disk($disk)->path($outputPath);

            Storage::disk($disk)->makeDirectory(dirname($outputPath));

            $this->extractFrame($inputAbsolute, $outputAbsolute, $timestamp);

            /** @var \Illuminate\Filesystem\FilesystemAdapter $adapter */
            $adapter = Storage::disk($disk);

            $frames[] = [
                'timestamp' => $timestamp,
                'url' => $adapter->url($outputPath),
                'path' => $outputPath
            ];
        }

        return $frames;
    }

    private function extractFrame(string $input, string $output, float $time): void
    {
        $process = new Process([
            'ffmpeg',
            '-y',
            '-ss',
            (string) $time,
            '-i',
            $input,
            '-vframes',
            '1',
            '-q:v',
            '2',
            '-vf',
            'scale=1280:-1',
            $output
        ]);

        $process->run();

        if (!$process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }
    }

    private function getDuration(string $path): float
    {
        $process = new Process([
            'ffprobe',
            '-v',
            'error',
            '-show_entries',
            'format=duration',
            '-of',
            'default=noprint_wrappers=1:nokey=1',
            $path
        ]);

        $process->run();
        return (float) $process->getOutput();
    }
}
