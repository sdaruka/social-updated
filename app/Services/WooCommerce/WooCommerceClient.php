<?php

namespace App\Services\WooCommerce;

use App\Exceptions\ProductPipelineException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class WooCommerceClient
{
    private ?string $baseUrl = null;
    private ?string $consumerKey = null;
    private ?string $consumerSecret = null;
    private ?string $apiVersion = 'wc/v3';
    private int $timeout = 15;

    public function __construct(
        ?string $baseUrl = null,
        ?string $consumerKey = null,
        ?string $consumerSecret = null,
        ?string $apiVersion = null,
        ?int $timeout = null
    ) {
        $this->baseUrl = $baseUrl ? rtrim($baseUrl, '/') : config('woocommerce.url');
        $this->consumerKey = $consumerKey ?? config('woocommerce.consumer_key');
        $this->consumerSecret = $consumerSecret ?? config('woocommerce.consumer_secret');
        $this->apiVersion = $apiVersion ? trim($apiVersion, '/') : config('woocommerce.version', 'wc/v3');
        $this->timeout = $timeout ?? (int) config('woocommerce.timeout', 15);
    }

    public function forUser(\App\Models\User $user): self
    {
        $settings = \App\Models\UserCommerceSetting::where('user_id', $user->id)->first();

        if ($settings && $settings->store_url && $settings->consumer_key) {
            $this->baseUrl = rtrim($settings->store_url, '/');
            $this->consumerKey = $settings->consumer_key;
            $this->consumerSecret = $settings->consumer_secret;
        }

        return $this;
    }

    public function createProductDraft(array $payload): array
    {
        return $this->post('products', $payload + ['status' => 'draft']);
    }

    public function updateProduct(int $productId, array $payload): array
    {
        return $this->put("products/{$productId}", $payload);
    }

    public function createOrUpdateVariableProduct(array $payload, ?int $productId = null): array
    {
        $payload['type'] = 'variable';

        return $productId
            ? $this->updateProduct($productId, $payload)
            : $this->createProductDraft($payload);
    }

    public function syncTaxonomy(string $type, array $terms): array
    {
        if (empty($terms)) {
            return [];
        }

        $endpoint = $type === 'categories' ? 'products/categories' : 'products/tags';
        $mapped = [];

        foreach ($terms as $term) {
            $slug = Str::slug($term);
            $existing = $this->get($endpoint, ['slug' => $slug]);

            if (!empty($existing)) {
                $mapped[] = ['id' => $existing[0]['id']];
                continue;
            }

            $created = $this->post($endpoint, ['name' => $term, 'slug' => $slug]);
            $mapped[] = ['id' => $created['id']];
        }

        return $mapped;
    }

    public function handleMedia(int $productId, array $images, array $videos): array
    {
        $warnings = [];

        if (!empty($images)) {
            try {
                $this->updateProduct($productId, ['images' => $images]);
            } catch (ProductPipelineException $exception) {
                $warnings[] = 'Failed to attach images.';
            }
        }

        if (!empty($videos)) {
            try {
                $this->updateProduct($productId, [
                    'meta_data' => [
                        [
                            'key' => '_ai_product_videos',
                            'value' => $videos,
                        ],
                    ],
                ]);
            } catch (ProductPipelineException $exception) {
                $warnings[] = 'Failed to attach videos.';
            }
        }

        return $warnings;
    }

    public function batchVariations(int $productId, array $create, array $update): array
    {
        return $this->post("products/{$productId}/variations/batch", [
            'create' => array_values($create),
            'update' => array_values($update),
        ]);
    }

    public function listVariations(int $productId, array $params = []): array
    {
        $page = 1;
        $results = [];

        do {
            $response = $this->get("products/{$productId}/variations", $params + [
                'page' => $page,
                'per_page' => 100,
            ]);
            $results = array_merge($results, $response);
            $page++;
        } while (count($response) === 100);

        return $results;
    }

    public function findAttributeBySlug(string $slug): ?array
    {
        $slug = Str::start(Str::slug($slug), 'pa_');
        $response = $this->get('products/attributes', ['slug' => $slug]);

        return $response[0] ?? null;
    }

    public function createAttribute(array $payload): array
    {
        return $this->post('products/attributes', $payload);
    }

    public function ensureAttributeTerm(int $attributeId, string $name): array
    {
        $existing = $this->get("products/attributes/{$attributeId}/terms", [
            'search' => $name,
            'per_page' => 100,
        ]);

        foreach ($existing as $term) {
            if (strcasecmp($term['name'], $name) === 0) {
                return $term;
            }
        }

        try {
            $created = $this->post("products/attributes/{$attributeId}/terms", [
                'name' => $name,
            ]);
        } catch (ProductPipelineException $exception) {
            $retry = $this->get("products/attributes/{$attributeId}/terms", [
                'search' => $name,
                'per_page' => 100,
            ]);

            foreach ($retry as $term) {
                if (strcasecmp($term['name'], $name) === 0) {
                    return $term;
                }
            }

            throw $exception;
        }

        return $created;
    }

    public function get(string $endpoint, array $params = []): array
    {
        return $this->request()->get($endpoint, $params)->throw()->json();
    }

    public function post(string $endpoint, array $payload): array
    {
        try {
            return $this->request()->post($endpoint, $payload)->throw()->json();
        } catch (RequestException $exception) {
            throw new ProductPipelineException(
                $exception->response?->json('message') ?? 'WooCommerce POST request failed.',
                previous: $exception
            );
        }
    }

    public function put(string $endpoint, array $payload): array
    {
        try {
            return $this->request()->put($endpoint, $payload)->throw()->json();
        } catch (RequestException $exception) {
            throw new ProductPipelineException(
                $exception->response?->json('message') ?? 'WooCommerce PUT request failed.',
                previous: $exception
            );
        }
    }

    private function request(): PendingRequest
    {
        if (!$this->baseUrl || !$this->consumerKey || !$this->consumerSecret) {
            throw new ProductPipelineException('WooCommerce API credentials are not configured for this user/store.');
        }

        $base = "{$this->baseUrl}/wp-json/{$this->apiVersion}/";

        return Http::retry(3, 200)
            ->timeout($this->timeout)
            ->asJson()
            ->withBasicAuth($this->consumerKey, $this->consumerSecret)
            ->baseUrl($base);
    }
}
