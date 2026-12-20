<?php

namespace App\Services\Products;

use App\DataTransferObjects\AIProductData;
use App\DataTransferObjects\ProductMediaData;
use App\DataTransferObjects\ProductOverrideData;
use Illuminate\Support\Str;

class ProductDataNormalizer
{
    public function normalize(AIProductData $aiData, ?ProductOverrideData $overrides = null): array
    {
        $title = $overrides?->title ?: Str::limit($aiData->title, 150, '');
        $description = $this->sanitizeDescription($overrides?->description ?? $aiData->description);
        $highlights = $this->normalizeHighlights($overrides?->highlights ?? $aiData->highlights);
        $pricing = $this->normalizePriceRange($aiData, $overrides);
        $sku = $overrides?->sku ?: $this->generateSku($title);
        $attributes = $this->normalizeAttributes($overrides?->attributes ?? $aiData->attributes);
        [$images, $videos] = $this->splitMedia($aiData->media);
        $categories = $this->resolveTaxonomy($aiData->categories, $overrides?->categories);
        $tags = $this->resolveTaxonomy($aiData->tags, $overrides?->tags);

        return [
            'title' => $title,
            'description' => $description,
            'short_description' => $this->highlightsToHtml($highlights),
            'highlights' => $highlights,
            'pricing' => $pricing,
            'currency' => $aiData->priceRange['currency'] ?? 'USD',
            'sku' => $sku,
            'attributes' => $attributes,
            'images' => $images,
            'videos' => $videos,
            'categories' => $categories,
            'tags' => $tags,
            'meta' => [
                'confidence' => $aiData->confidence,
                'source_meta' => $aiData->sourceMeta,
            ],
        ];
    }

    private function sanitizeDescription(string $description): string
    {
        $clean = strip_tags($description, '<p><ul><ol><li><strong><em><br>');

        return trim($clean);
    }

    private function normalizeHighlights(array $highlights): array
    {
        return collect($highlights)
            ->filter(fn ($line) => filled($line))
            ->map(fn ($line) => Str::limit(trim(strip_tags($line)), 140, ''))
            ->unique()
            ->values()
            ->take(6)
            ->all();
    }

    private function highlightsToHtml(array $highlights): string
    {
        if (empty($highlights)) {
            return '';
        }

        $items = collect($highlights)->map(fn ($line) => '<li>' . e($line) . '</li>')->implode('');

        return '<ul>' . $items . '</ul>';
    }

    private function normalizePriceRange(AIProductData $aiData, ?ProductOverrideData $overrides): array
    {
        $min = $overrides?->priceMin ?? $aiData->priceRange['min'] ?? 0;
        $max = $overrides?->priceMax ?? $aiData->priceRange['max'] ?? 0;

        if ($min <= 0 && $max > 0) {
            $min = $max * 0.8;
        }

        if ($max <= 0 && $min > 0) {
            $max = $min * 1.2;
        }

        if ($min > $max) {
            [$min, $max] = [$max, $min];
        }

        return [
            'regular' => number_format($max, 2, '.', ''),
            'sale' => $min > 0 ? number_format($min, 2, '.', '') : null,
        ];
    }

    private function generateSku(string $title): string
    {
        $prefix = Str::upper(Str::slug(Str::limit($title, 16, ''), '-'));

        return trim($prefix, '-') . '-' . Str::upper(Str::random(6));
    }

    private function normalizeAttributes(array $attributes): array
    {
        return collect($attributes)
            ->mapWithKeys(function ($value, $key) {
                $label = Str::title(str_replace('_', ' ', (string) $key));
                $options = is_array($value) ? array_filter($value) : [$value];
                $options = array_map('trim', $options);

                return [
                    $label => array_values(array_unique(array_filter($options))),
                ];
            })
            ->filter()
            ->map(function ($options, $label) {
                return [
                    'name' => $label,
                    'visible' => true,
                    'variation' => false,
                    'options' => $options,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  ProductMediaData[]  $media
     */
    private function splitMedia(array $media): array
    {
        $images = [];
        $videos = [];

        foreach ($media as $item) {
            if (! $item instanceof ProductMediaData) {
                continue;
            }

            if ($item->isImage()) {
                $images[] = $item->toWooCommerceImagePayload();
            }

            if ($item->isVideo()) {
                $videos[] = $item->toVideoMeta();
            }
        }

        return [array_slice($images, 0, 10), array_slice($videos, 0, 4)];
    }

    private function resolveTaxonomy(array $baseTerms, ?array $overrideTerms): array
    {
        return collect($overrideTerms ?? [])
            ->merge($baseTerms)
            ->map(fn ($term) => Str::title(trim($term)))
            ->filter()
            ->unique()
            ->take(10)
            ->values()
            ->all();
    }
}
