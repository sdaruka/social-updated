<?php

namespace App\DataTransferObjects;

class ProductPreviewData
{
    public function __construct(
        public readonly int $productId,
        public readonly string $status,
        public readonly string $title,
        public readonly string $sku,
        public readonly string $permalink, // Added
        public readonly array $pricing,
        public readonly array $highlights,
        public readonly array $media,
        public readonly array $categories,
        public readonly array $tags,
        public readonly array $warnings,
        public readonly array $meta
    ) {
    }

    public static function fromWooCommerce(array $product, array $media, array $warnings = [], array $meta = []): self
    {
        return new self(
            productId: (int) $product['id'],
            status: $product['status'],
            title: $product['name'],
            sku: $product['sku'] ?? '',
            permalink: $product['permalink'] ?? '', // Added
            pricing: [
                'regular' => $product['regular_price'] ?? null,
                'sale' => $product['sale_price'] ?? null,
                'currency' => $meta['currency'] ?? 'USD',
            ],
            highlights: $meta['highlights'] ?? [],
            media: $media,
            categories: $product['categories'] ?? [],
            tags: $product['tags'] ?? [],
            warnings: $warnings,
            meta: $meta
        );
    }

    public function toArray(): array
    {
        return [
            'product_id' => $this->productId,
            'status' => $this->status,
            'title' => $this->title,
            'sku' => $this->sku,
            'permalink' => $this->permalink,
            'pricing' => $this->pricing,
            'highlights' => $this->highlights,
            'media' => $this->media,
            'categories' => $this->categories,
            'tags' => $this->tags,
            'warnings' => $this->warnings,
            'meta' => $this->meta,
        ];
    }
}
