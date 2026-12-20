<?php

namespace App\Services\Products;

class VariationCombinationGenerator
{
    public function generate(array $attributes): array
    {
        $attributeSets = [];

        foreach ($attributes as $attribute) {
            if (empty($attribute['variation']) || empty($attribute['options'])) {
                continue;
            }

            $attributeSets[$attribute['name'] ?? $attribute['slug']] = $attribute['options'];
        }

        if (empty($attributeSets)) {
            return [];
        }

        $combinations = [[]];

        foreach ($attributeSets as $name => $options) {
            $next = [];

            foreach ($combinations as $combo) {
                foreach ($options as $option) {
                    $next[] = $combo + [$name => $option];
                }
            }

            $combinations = $next;
        }

        return $combinations;
    }
}
