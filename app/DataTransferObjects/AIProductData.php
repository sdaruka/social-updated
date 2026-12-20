<?php

namespace App\DataTransferObjects;

class AIProductData
{
    /**
     * @param  ProductMediaData[]  $media
     * @param  array<int, string>  $highlights
     * @param  array<int, string>  $categories
     * @param  array<int, string>  $tags
     */
    public function __construct(
        public readonly string $title,
        public readonly string $description,
        public readonly array $highlights,
        public readonly array $priceRange,
        public readonly array $attributes,
        public readonly array $categories,
        public readonly array $tags,
        public readonly array $media,
        public readonly float $confidence,
        public readonly array $sourceMeta
    ) {
    }

    public static function fromArray(array $payload): self
    {
        return new self(
            title: trim($payload['title'] ?? ''),
            description: trim($payload['description'] ?? ''),
            highlights: array_values($payload['highlights'] ?? []),
            priceRange: [
                'min' => isset($payload['price_range']['min']) ? (float) $payload['price_range']['min'] : 0.0,
                'max' => isset($payload['price_range']['max']) ? (float) $payload['price_range']['max'] : 0.0,
                'currency' => $payload['price_range']['currency'] ?? 'USD',
            ],
            attributes: $payload['attributes'] ?? [],
            categories: array_values($payload['categories'] ?? []),
            tags: array_values($payload['tags'] ?? []),
            media: array_map(
                static fn (array $item) => ProductMediaData::fromArray($item),
                $payload['media'] ?? []
            ),
            confidence: (float) ($payload['confidence'] ?? 0.0),
            sourceMeta: $payload['source_meta'] ?? []
        );
    }
}
