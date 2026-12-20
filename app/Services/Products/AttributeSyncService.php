<?php

namespace App\Services\Products;

use App\Services\WooCommerce\WooCommerceClient;
use Illuminate\Support\Str;

class AttributeSyncService
{
    public function __construct(private readonly WooCommerceClient $client)
    {
    }

    public function sync(array $attributes): array
    {
        $productAttributes = [];

        foreach ($attributes as $index => $attribute) {
            if (empty($attribute['name']) || empty($attribute['options'])) {
                continue;
            }

            $scope = $attribute['scope'] ?? 'global';
            $position = $attribute['position'] ?? $index;
            $visible = $attribute['visible'] ?? true;
            $variation = $attribute['variation'] ?? true;
            $options = array_values(array_unique(array_filter($attribute['options'])));

            if ($scope === 'custom') {
                $productAttributes[] = [
                    'name' => $attribute['name'],
                    'position' => $position,
                    'visible' => $visible,
                    'variation' => $variation,
                    'options' => $options,
                ];
                continue;
            }

            $slug = Str::start(Str::slug($attribute['slug'] ?? $attribute['name']), 'pa_');
            $remoteAttr = $this->client->findAttributeBySlug($slug);

            if (! $remoteAttr) {
                $remoteAttr = $this->client->createAttribute([
                    'name' => $attribute['name'],
                    'slug' => $slug,
                    'type' => $attribute['type'] ?? 'select',
                    'order_by' => $attribute['order_by'] ?? 'menu_order',
                    'has_archives' => $attribute['has_archives'] ?? false,
                ]);
            }

            $syncedOptions = [];
            foreach ($options as $option) {
                $term = $this->client->ensureAttributeTerm($remoteAttr['id'], $option);
                $syncedOptions[] = $term['name'];
            }

            $productAttributes[] = [
                'id' => $remoteAttr['id'],
                'name' => $remoteAttr['name'],
                'position' => $position,
                'visible' => $visible,
                'variation' => $variation,
                'options' => $syncedOptions,
            ];
        }

        return $productAttributes;
    }
}
