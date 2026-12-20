<?php

namespace App\Services\Products;

use App\Services\WooCommerce\WooCommerceClient;
use Illuminate\Support\Arr;

class VariableProductBuilderService
{
    public function __construct(
        private readonly WooCommerceClient $client,
        private readonly AttributeSyncService $attributeSync,
        private readonly VariationCombinationGenerator $combinationGenerator
    ) {
    }

    public function build(array $payload): array
    {
        $productData = $payload['product'] ?? [];
        $attributeDefinitions = $payload['attributes'] ?? [];
        $variationOverrides = $payload['variations'] ?? [];
        $productId = $payload['product_id'] ?? null;

        $syncedAttributes = $this->attributeSync->sync($attributeDefinitions);
        $productPayload = array_merge($productData, [
            'attributes' => $syncedAttributes,
        ]);

        $product = $this->client->createOrUpdateVariableProduct($productPayload, $productId);
        $productId = $product['id'];

        $combinations = $this->combinationGenerator->generate($syncedAttributes);
        $existingVariations = $this->client->listVariations($productId);
        $existingMap = $this->mapExistingVariations($existingVariations);
        $overrideMap = $this->mapOverrides($variationOverrides);

        $defaults = [
            'regular_price' => $productData['regular_price'] ?? null,
            'sale_price' => $productData['sale_price'] ?? null,
            'manage_stock' => $productData['manage_stock'] ?? false,
            'stock_quantity' => $productData['stock_quantity'] ?? null,
            'stock_status' => $productData['stock_status'] ?? 'instock',
        ];

        $baseSku = $productData['sku'] ?? $product['sku'] ?? 'VAR';

        $createPayloads = [];
        $updatePayloads = [];
        $processedKeys = [];

        foreach ($combinations as $combo) {
            $key = VariationPayloadFactory::key($combo);

            if (isset($processedKeys[$key])) {
                continue;
            }

            $processedKeys[$key] = true;
            $override = $overrideMap[$key] ?? [];
            $existingId = $existingMap[$key]['id'] ?? null;

            $payload = VariationPayloadFactory::build(
                combo: $combo,
                override: $override,
                defaults: $defaults,
                baseSku: $baseSku,
                existingId: $existingId
            );

            if ($existingId) {
                $updatePayloads[] = $payload;
            } else {
                $createPayloads[] = $payload;
            }
        }

        $this->dispatchBatches($productId, $createPayloads, $updatePayloads);

        return [
            'product' => $product,
            'variations_created' => count($createPayloads),
            'variations_updated' => count($updatePayloads),
        ];
    }

    private function dispatchBatches(int $productId, array $create, array $update): void
    {
        $batchSize = 50;
        $maxBatches = max(
            (int) ceil(count($create) / $batchSize),
            (int) ceil(count($update) / $batchSize)
        );

        for ($batch = 0; $batch < $maxBatches; $batch++) {
            $createChunk = array_slice($create, $batch * $batchSize, $batchSize);
            $updateChunk = array_slice($update, $batch * $batchSize, $batchSize);

            if (empty($createChunk) && empty($updateChunk)) {
                continue;
            }

            $this->client->batchVariations($productId, $createChunk, $updateChunk);
        }
    }

    private function mapExistingVariations(array $variations): array
    {
        $map = [];

        foreach ($variations as $variation) {
            $combo = [];

            foreach ($variation['attributes'] ?? [] as $attribute) {
                $combo[$attribute['name']] = $attribute['option'];
            }

            if (empty($combo)) {
                continue;
            }

            $map[VariationPayloadFactory::key($combo)] = [
                'id' => $variation['id'],
                'sku' => $variation['sku'],
            ];
        }

        return $map;
    }

    private function mapOverrides(array $overrides): array
    {
        $map = [];

        foreach ($overrides as $override) {
            if (empty($override['attributes']) || ! is_array($override['attributes'])) {
                continue;
            }

            $combo = [];
            foreach ($override['attributes'] as $name => $value) {
                $combo[$name] = $value;
            }

            $key = VariationPayloadFactory::key($combo);
            $map[$key] = Arr::except($override, ['attributes']);
        }

        return $map;
    }
}
