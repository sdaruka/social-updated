<?php

namespace App\DataTransferObjects;

class ProductMediaData
{
    public function __construct(
        public readonly string $type,
        public readonly string $url,
        public readonly ?string $alt,
        public readonly ?int $position
    ) {
    }

    public static function fromArray(array $payload): self
    {
        return new self(
            type: $payload['type'] ?? 'image',
            url: $payload['url'],
            alt: $payload['alt'] ?? null,
            position: isset($payload['position']) ? (int) $payload['position'] : null
        );
    }

    public function isImage(): bool
    {
        return $this->type === 'image';
    }

    public function isVideo(): bool
    {
        return $this->type === 'video';
    }

    public function toWooCommerceImagePayload(): array
    {
        return array_filter([
            'src' => $this->url,
            'name' => $this->alt,
            'alt' => $this->alt,
            'position' => $this->position ?? 0,
        ], static fn ($value) => $value !== null);
    }

    public function toVideoMeta(): array
    {
        return array_filter([
            'url' => $this->url,
            'alt' => $this->alt,
        ], static fn ($value) => $value !== null);
    }
}
