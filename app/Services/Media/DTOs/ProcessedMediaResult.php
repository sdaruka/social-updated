<?php

namespace App\Services\Media\DTOs;

class ProcessedMediaResult
{
    public function __construct(
        public readonly string $optimizedPath,
        public readonly ?string $thumbnailPath,
        public readonly array $metadata
    ) {
    }
}
