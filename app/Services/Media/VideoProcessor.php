<?php

namespace App\Services\Media;

use App\Services\Media\DTOs\ProcessedMediaResult;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class VideoProcessor
{
    private const MAX_DURATION = 1800; // 30 minutes
    private const MAX_SIZE_BYTES = 524288000;
    private const VIDEO_BITRATE = '3500k';
    private const AUDIO_BITRATE = '192k';
    private const THUMB_TIME = 1;

    public function process(string $disk, string $path, int $mediaId): ProcessedMediaResult
    {
        $absolute = Storage::disk($disk)->path($path);

        if (Storage::disk($disk)->size($path) > self::MAX_SIZE_BYTES) {
            throw new RuntimeException('Video file too large.');
        }

        $probe = $this->probe($absolute);
        $duration = (float) ($probe['format']['duration'] ?? 0);

        if ($duration === 0 || $duration > self::MAX_DURATION) {
            throw new RuntimeException('Video duration exceeds limit.');
        }

        $optimizedPath = "media/videos/{$mediaId}.mp4";
        $thumbnailPath = "media/thumbnails/{$mediaId}.jpg";

        $optimizedAbsolute = Storage::disk($disk)->path($optimizedPath);
        $thumbAbsolute = Storage::disk($disk)->path($thumbnailPath);

        // Ensure directories exist
        Storage::disk($disk)->makeDirectory(dirname($optimizedPath));
        Storage::disk($disk)->makeDirectory(dirname($thumbnailPath));

        // Resource Optimization: Skip transcoding, use original file
        // $this->transcode($absolute, $optimizedAbsolute); 

        $this->generateThumbnail($absolute, $thumbAbsolute);

        // Copy original to optimized path if needed, OR just use original path
        // For simplicity and to avoid storage duplication, we'll just return the original path structure
        // But ProcessMedia expects optimized_path to be in media/videos/ usually

        // Let's just create a symlink or copy if we really need it to be in media/videos
        // OR better: just don't create optimized_path file and return the current path

        // HOWEVER, ProcessMedia updates 'optimized_path' column. 
        // If we set optimized_path = $path, it points to the original.

        $videoCodec = 'h264';
        $audioCodec = 'aac';

        foreach ($probe['streams'] as $stream) {
            if (($stream['codec_type'] ?? '') === 'video') {
                $videoCodec = $stream['codec_name'] ?? 'h264';
            } elseif (($stream['codec_type'] ?? '') === 'audio') {
                $audioCodec = $stream['codec_name'] ?? 'aac';
            }
        }

        return new ProcessedMediaResult(
            optimizedPath: $path, // Use original path
            thumbnailPath: $thumbnailPath,
            metadata: [
                'duration' => $duration,
                'mime' => 'video/mp4',
                'codec' => ['video' => $videoCodec, 'audio' => $audioCodec],
                'width' => $probe['streams'][0]['width'] ?? null,
                'height' => $probe['streams'][0]['height'] ?? null,
                'size_bytes' => Storage::disk($disk)->size($path),
            ]
        );
    }

    private function probe(string $path): array
    {
        $process = new Process([
            'ffprobe',
            '-v',
            'quiet',
            '-print_format',
            'json',
            '-show_format',
            '-show_streams',
            $path,
        ]);

        $process->run();

        if (!$process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }

        return json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function transcode(string $input, string $output): void
    {
        $process = new Process([
            'nice',
            '-n',
            '10',
            'ffmpeg',
            '-y',
            '-threads',
            '1',
            '-i',
            $input,
            '-c:v',
            'libx264',
            '-b:v',
            '2500k', // Lower bitrate for safer encoding
            '-preset',
            'veryfast', // Faster encoding
            '-pix_fmt',
            'yuv420p',
            '-c:a',
            'aac',
            '-b:a',
            '128k',
            '-movflags',
            '+faststart',
            $output,
        ]);

        $process->run();

        if (!$process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }
    }

    private function generateThumbnail(string $input, string $output): void
    {
        $process = new Process([
            'nice',
            '-n',
            '10',
            'ffmpeg',
            '-y',
            '-threads',
            '1',
            '-i',
            $input,
            '-ss',
            (string) self::THUMB_TIME,
            '-vframes',
            '1',
            '-vf',
            'scale=640:-1',
            $output,
        ]);

        $process->run();

        if (!$process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }
    }
}
