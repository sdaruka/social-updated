<?php

namespace App\Services\Products;

use App\DataTransferObjects\AIProductData;
use App\DataTransferObjects\ProductOverrideData;
use App\DataTransferObjects\ProductPreviewData;
use App\Exceptions\ProductPipelineException;
use App\Models\AIProductGeneration;
use App\Services\WooCommerce\WooCommerceClient;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProductCreationService
{
    public function __construct(
        private readonly ProductDataNormalizer $normalizer,
        private readonly WooCommerceClient $client,
        private readonly VariableProductBuilderService $variableService
    ) {
    }

    public function createDraftProduct(AIProductData $data, ?ProductOverrideData $overrides, $storeId = null): ProductPreviewData
    {
        // Switch client to specific store/user context
        if ($storeId) {
            $store = \App\Models\UserCommerceSetting::findOrFail($storeId);
            $user = $store->user; // Get the User model
            $this->client->forUser($user);
        } else {
            $user = auth()->user();
            $this->client->forUser($user);
        }
        $userId = $storeId ? \App\Models\UserCommerceSetting::find($storeId)->user_id : auth()->id();

        $log = AIProductGeneration::create([
            'user_id' => $userId,
            'store_id' => $storeId,
            'status' => 'pending',
            'confidence' => $data->confidence,
            'source_meta' => $data->sourceMeta,
            'ai_payload' => [
                'title' => $data->title,
                'description' => $data->description,
                'highlights' => $data->highlights,
                'price_range' => $data->priceRange,
                'attributes' => $data->attributes,
                'categories' => $data->categories,
                'tags' => $data->tags,
            ],
        ]);

        try {
            $normalized = $this->normalizer->normalize($data, $overrides);
            $log->update(['normalized_payload' => $normalized]);

            // Determine if it should be a variable product
            $isVariable = collect($normalized['attributes'])->contains(fn($attr) => count($attr['options'] ?? []) > 1 && ($attr['variation'] ?? true));

            if ($isVariable) {
                return $this->handleVariableProduct($normalized, $userId, $log);
            }

            $categoryIds = $this->client->syncTaxonomy('categories', $normalized['categories']);
            $tagIds = $this->client->syncTaxonomy('tags', $normalized['tags']);

            $product = $this->client->createProductDraft([
                'name' => $normalized['title'],
                'type' => 'simple',
                'description' => $normalized['description'],
                'short_description' => $normalized['short_description'],
                'sku' => $normalized['sku'],
                'regular_price' => $normalized['pricing']['regular'],
                'sale_price' => $normalized['pricing']['sale'],
                'categories' => $categoryIds,
                'tags' => $tagIds,
                'attributes' => $normalized['attributes'],
                'meta_data' => [
                    [
                        'key' => '_ai_generated_highlights',
                        'value' => $normalized['highlights'],
                    ],
                    [
                        'key' => '_ai_confidence_score',
                        'value' => $normalized['meta']['confidence'] ?? 0,
                    ],
                    [
                        'key' => '_ai_source_meta',
                        'value' => $normalized['meta']['source_meta'] ?? [],
                    ],
                ],
            ]);

            $warnings = $this->client->handleMedia(
                $product['id'],
                $normalized['images'],
                $normalized['videos']
            );

            $log->update([
                'status' => 'created',
                'product_id' => $product['id'],
                'warnings' => $warnings,
            ]);

            return ProductPreviewData::fromWooCommerce(
                $product,
                [
                    'images' => $normalized['images'],
                    'videos' => $normalized['videos'],
                ],
                $warnings,
                [
                    'highlights' => $normalized['highlights'],
                    'currency' => $normalized['currency'],
                ]
            );
        } catch (Throwable $exception) {
            $log->update([
                'status' => 'failed',
                'warnings' => array_filter([$exception->getMessage()]),
            ]);

            Log::error('Failed to create WooCommerce product draft', [
                'error' => $exception->getMessage(),
                'user_id' => $userId,
            ]);

            throw new ProductPipelineException('Unable to create WooCommerce draft product.', previous: $exception);
        }
    }

    protected function handleVariableProduct(array $normalized, $userId, AIProductGeneration $log): ProductPreviewData
    {
        $payload = [
            'name' => $normalized['title'],
            'description' => $normalized['description'],
            'short_description' => $normalized['short_description'],
            'sku' => $normalized['sku'],
            'categories' => $normalized['categories'],
            'tags' => $normalized['tags'],
            'attributes' => $normalized['attributes'],
            'defaults' => [
                'regular_price' => $normalized['pricing']['regular'],
                'sale_price' => $normalized['pricing']['sale'],
            ],
            'meta_data' => [
                ['key' => '_ai_generated_highlights', 'value' => $normalized['highlights']],
            ],
        ];

        $result = $this->variableService->build($payload);

        $log->update([
            'status' => 'created',
            'product_id' => $result['product']['id'],
            'warnings' => $result['warnings'] ?? [],
        ]);

        return ProductPreviewData::fromWooCommerce(
            $result['product'],
            [
                'images' => $normalized['images'],
                'videos' => $normalized['videos'],
            ],
            $result['warnings'] ?? [],
            [
                'highlights' => $normalized['highlights'],
                'currency' => $normalized['currency'],
            ]
        );
    }
}
