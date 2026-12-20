<?php

namespace App\DataTransferObjects;

class ProductOverrideData
{
    public function __construct(
        public readonly ?string $title,
        public readonly ?string $description,
        public readonly ?array $highlights,
        public readonly ?float $priceMin,
        public readonly ?float $priceMax,
        public readonly ?array $attributes,
        public readonly ?array $categories,
        public readonly ?array $tags,
        public readonly ?string $sku
    ) {
    }

    public static function fromArray(?array $payload): ?self
    {
        if (empty($payload)) {
            return null;
        }

        return new self(
            title: isset($payload['title']) ? trim($payload['title']) : null,
            description: isset($payload['description']) ? trim($payload['description']) : null,
            highlights: isset($payload['highlights']) ? array_values($payload['highlights']) : null,
            priceMin: isset($payload['price_range']['min']) ? (float) $payload['price_range']['min'] : null,
            priceMax: isset($payload['price_range']['max']) ? (float) $payload['price_range']['max'] : null,
            attributes: $payload['attributes'] ?? null,
            categories: isset($payload['categories']) ? array_values($payload['categories']) : null,
            tags: isset($payload['tags']) ? array_values($payload['tags']) : null,
            sku: isset($payload['sku']) ? trim($payload['sku']) : null
        );
    }
}
