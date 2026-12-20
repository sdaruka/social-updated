<?php

namespace App\Services\Media;

use App\Services\Media\DTOs\ProcessedMediaResult;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use RuntimeException;

class ImageProcessor
{
    private const MAX_WIDTH = 2048;
    private const MAX_HEIGHT = 2048;
    private const THUMB_SIZE = 400;
    private const QUALITY = 85;

    private ImageManager $manager;

    public function __construct()
    {
        $this->manager = new ImageManager(new Driver());
    }

    public function process(string $disk, string $path, int $mediaId): ProcessedMediaResult
    {
        $stream = Storage::disk($disk)->readStream($path);

        if (!$stream) {
            throw new RuntimeException('Unable to read image stream.');
        }

        // Shared Hosting Optimization: Prevent OOM on large images
        ini_set('memory_limit', '256M');

        $image = $this->manager->read($stream);

        $this->validateMime($image->origin()->mediaType());
        $this->validateDimensions($image->width(), $image->height());

        $resized = clone $image;
        $resized->scaleDown(width: self::MAX_WIDTH, height: self::MAX_HEIGHT);

        $optimizedPath = "media/optimized/{$mediaId}.jpg";
        Storage::disk($disk)->put($optimizedPath, (string) $resized->encodeByExtension('jpg', quality: self::QUALITY));

        $webpPath = "media/optimized/{$mediaId}.webp";
        Storage::disk($disk)->put($webpPath, (string) $resized->encodeByExtension('webp', quality: self::QUALITY));

        $thumbnail = clone $resized;
        $thumbnail->cover(self::THUMB_SIZE, self::THUMB_SIZE);
        $thumbnailPath = "media/thumbnails/{$mediaId}.jpg";
        Storage::disk($disk)->put($thumbnailPath, (string) $thumbnail->encodeByExtension('jpg', quality: 80));

        return new ProcessedMediaResult(
            optimizedPath: $webpPath,
            thumbnailPath: $thumbnailPath,
            metadata: [
                'width' => $resized->width(),
                'height' => $resized->height(),
                'mime' => 'image/webp',
                'format' => 'webp',
                'size_bytes' => Storage::disk($disk)->size($webpPath),
            ]
        );
    }

    private function validateMime(string $mime): void
    {
        $allowed = ['image/jpeg', 'image/png', 'image/webp'];

        if (!in_array($mime, $allowed, true)) {
            throw new RuntimeException("Unsupported image mime type {$mime}.");
        }
    }

    private function validateDimensions(int $width, int $height): void
    {
        if ($width < 200 || $height < 200) {
            throw new RuntimeException('Image dimensions too small.');
        }
    }
}
