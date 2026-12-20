<?php

namespace App\Services\WooCommerce;

use App\Models\UserCommerceSetting;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

class WooCommerceService
{
    public function __construct(private readonly WooCommerceClient $client)
    {
    }

    /**
     * Fetch products from a specific store.
     */
    public function fetchProducts(int $storeId, array $params = []): array
    {
        $store = UserCommerceSetting::findOrFail($storeId);
        $this->switchToStore($store);

        return $this->client->get('products', [
            'per_page' => $params['per_page'] ?? 10,
            'page' => $params['page'] ?? 1,
            'search' => $params['search'] ?? null,
            'status' => $params['status'] ?? 'publish',
        ]);
    }

    /**
     * Fetch categories from a specific store.
     */
    public function fetchCategories(int $storeId): array
    {
        $store = UserCommerceSetting::findOrFail($storeId);
        $this->switchToStore($store);

        return $this->client->get('products/categories', [
            'per_page' => 100,
            'hide_empty' => false,
        ]);
    }

    /**
     * Fetch tags from a specific store.
     */
    public function fetchTags(int $storeId): array
    {
        $store = UserCommerceSetting::findOrFail($storeId);
        $this->switchToStore($store);

        return $this->client->get('products/tags', [
            'per_page' => 100,
            'hide_empty' => false,
        ]);
    }

    /**
     * Fetch tax classes from a specific store.
     */
    public function fetchTaxClasses(int $storeId): array
    {
        $store = UserCommerceSetting::findOrFail($storeId);
        $this->switchToStore($store);

        return $this->client->get('taxes/classes');
    }

    /**
     * Validate store connection.
     */
    public function validateConnection(int $storeId): bool
    {
        try {
            $store = UserCommerceSetting::findOrFail($storeId);
            $this->switchToStore($store);
            $this->client->get('system_status', ['fields' => 'id']);
            return true;
        } catch (Throwable $e) {
            Log::warning("WooCommerce connection validation failed for store {$storeId}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Sync a product to multiple target stores.
     */
    public function syncProductToStores(array $productData, array $storeIds, string $status = 'draft'): array
    {
        $results = [];

        foreach ($storeIds as $storeId) {
            if (is_array($storeId)) {
                Log::critical("CRITICAL: syncProductToStores received an array as storeId instead of an integer. Data: " . json_encode($storeId));
                continue;
            }

            $key = (string) $storeId;

            try {
                $store = UserCommerceSetting::findOrFail($storeId);
                $this->switchToStore($store);

                $payload = [
                    'name' => $productData['name'],
                    'type' => $productData['type'] ?? 'simple',
                    'status' => $status,
                    'description' => $productData['description'] ?? '',
                    'short_description' => $productData['short_description'] ?? '',
                    'sku' => $productData['sku'] ?? '',
                    'regular_price' => $productData['regular_price'] ?? '',
                    'sale_price' => $productData['sale_price'] ?? '',
                    'categories' => $this->syncTaxonomies($store, 'categories', $productData['categories'] ?? []),
                    'tags' => $this->syncTaxonomies($store, 'tags', $productData['tags'] ?? []),
                    'images' => $productData['images'] ?? [],
                    'weight' => $productData['weight'] ?? '',
                    'dimensions' => [
                        'length' => $productData['dimensions']['length'] ?? '',
                        'width' => $productData['dimensions']['width'] ?? '',
                        'height' => $productData['dimensions']['height'] ?? '',
                    ],
                    'manage_stock' => (bool) ($productData['manage_stock'] ?? false),
                    'stock_quantity' => (bool) ($productData['manage_stock'] ?? false)
                        ? (int) ($productData['stock_quantity'] !== '' && $productData['stock_quantity'] !== null ? $productData['stock_quantity'] : 0)
                        : null,
                    'stock_status' => $productData['stock_status'] ?? 'instock',
                    'tax_status' => $productData['tax_status'] ?? 'taxable',
                    'tax_class' => $productData['tax_class'] ?? '',
                    'attributes' => $productData['attributes'] ?? [],
                    'meta_data' => [
                        [
                            'key' => '_video_url',
                            'value' => $productData['video_url'] ?? ''
                        ]
                    ],
                ];

                $response = $this->client->post('products', $payload);

                $results[$key] = [
                    'success' => true,
                    'product_id' => $response['id'],
                    'url' => $response['permalink'] ?? null,
                ];

            } catch (Throwable $e) {
                $storeIdStr = is_array($storeId) ? json_encode($storeId) : (string) $storeId;
                Log::error("Failed to sync product to store {$storeIdStr}: " . $e->getMessage());
                $results[$key] = [
                    'success' => false,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $results;
    }

    /**
     * Helper to switch client context.
     */
    private function switchToStore(UserCommerceSetting $store): void
    {
        $user = $store->user;
        $this->client->forUser($user);

        // Explicitly set credentials in case forUser logic is internal to the client instance
        // WooCommerceClient uses Http::withBasicAuth using private properties
        // We might need to ensure WooCommerceClient instance is properly configured
    }

    /**
     * Sync taxonomies for a specific store.
     */
    private function syncTaxonomies(UserCommerceSetting $store, string $type, array $sourceTerms): array
    {
        if (empty($sourceTerms))
            return [];

        $mapped = [];
        $namesToSync = [];

        foreach ($sourceTerms as $term) {
            // If it's a numeric ID (as string or int), use it directly
            if (is_numeric($term)) {
                $mapped[] = ['id' => (int) $term];
                continue;
            }

            // If it's an array with ID, use it
            if (is_array($term) && isset($term['id'])) {
                $mapped[] = ['id' => $term['id']];
                continue;
            }

            // If it's a name/slug (old behavior or fallback), collect for syncing
            $name = is_array($term) ? ($term['name'] ?? null) : $term;
            if ($name) {
                $namesToSync[] = $name;
            }
        }

        // Sync any string-based terms (legacy or new tags created by name)
        if (!empty($namesToSync)) {
            $synced = $this->client->syncTaxonomy($type, $namesToSync);
            $mapped = array_merge($mapped, $synced);
        }

        return $mapped;
    }
}
