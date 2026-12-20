<?php

namespace App\Services\Products;

use Illuminate\Support\Str;

class VariationPayloadFactory
{
    public static function build(array $combo, array $override, array $defaults, string $baseSku, ?int $existingId = null): array
    {
        $regular = self::formatPrice($override['regular_price'] ?? $override['price'] ?? $defaults['regular_price']);
        $sale = self::formatPrice($override['sale_price'] ?? $defaults['sale_price']);
        $manageStock = $override['manage_stock'] ?? $defaults['manage_stock'] ?? false;
        $stockQty = $override['stock_quantity'] ?? $defaults['stock_quantity'];
        $stockStatus = $override['stock_status'] ?? ($manageStock ? null : ($defaults['stock_status'] ?? 'instock'));
        $sku = $override['sku'] ?? self::generateSku($baseSku, $combo);

        $payload = array_filter([
            'attributes' => self::formatAttributes($combo),
            'sku' => $sku,
            'regular_price' => $regular,
            'sale_price' => $sale,
            'manage_stock' => $manageStock,
            'stock_quantity' => $manageStock ? $stockQty : null,
            'stock_status' => $stockStatus,
            'image' => $override['image'] ?? null,
        ], static fn ($value) => $value !== null && $value !== []);

        if ($existingId) {
            $payload['id'] = $existingId;
        }

        if (! empty($override['meta_data'])) {
            $payload['meta_data'] = $override['meta_data'];
        }

        return $payload;
    }

    public static function key(array $combo): string
    {
        ksort($combo);

        return md5(json_encode($combo));
    }

    private static function formatAttributes(array $combo): array
    {
        $attributes = [];

        foreach ($combo as $name => $option) {
            $attributes[] = [
                'name' => $name,
                'option' => $option,
            ];
        }

        return $attributes;
    }

    private static function formatPrice(mixed $price): ?string
    {
        if ($price === null || $price === '') {
            return null;
        }

        return number_format((float) $price, 2, '.', '');
    }

    private static function generateSku(string $baseSku, array $combo): string
    {
        $parts = [];

        foreach ($combo as $value) {
            $parts[] = Str::upper(Str::slug($value, ''));
        }

        return trim($baseSku ?: 'VAR', '-') . '-' . substr(implode('-', $parts), 0, 24) . '-' . Str::upper(Str::random(4));
    }
}
