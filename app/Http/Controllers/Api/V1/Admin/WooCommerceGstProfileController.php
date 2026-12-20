<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Tax\ProductGstProfileService;
use App\ValueObjects\ProductGstData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WooCommerceGstProfileController extends Controller
{
    public function __construct(private readonly ProductGstProfileService $service)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['nullable', 'integer', 'min:1'],
            'external_id' => ['nullable', 'integer', 'min:1'],
            'name' => ['nullable', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:80'],
            'hsn_sac_code' => ['nullable', 'string', 'max:20'],
            'gst_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'gst_slab_definition_id' => ['nullable', 'integer', 'min:1'],
            'tax_category' => ['required', 'in:cgst_sgst,igst,none'],
            'input_tax_credit' => ['required', 'boolean'],
            'gst_enabled' => ['required', 'boolean'],
        ]);

        $product = null;
        if (! empty($validated['product_id'])) {
            $product = Product::find($validated['product_id']);
        }

        if (! $product && ! empty($validated['external_id'])) {
            $product = Product::firstOrCreate(
                ['external_id' => $validated['external_id']],
                [
                    'name' => $validated['name'] ?? 'WooCommerce Product',
                    'sku' => $validated['sku'] ?? null,
                    'status' => 'draft',
                ]
            );
        }

        if (! $product) {
            return response()->json([
                'success' => false,
                'error' => ['message' => 'Product not found or missing identifiers.'],
            ], 422);
        }

        $data = new ProductGstData(
            enabled: (bool) $validated['gst_enabled'],
            hsnSacCode: $validated['hsn_sac_code'] ?? null,
            gstRate: isset($validated['gst_rate']) ? (float) $validated['gst_rate'] : null,
            taxCategory: $validated['tax_category'],
            inputTaxCredit: (bool) $validated['input_tax_credit'],
            wooTaxClass: null,
            slabId: $validated['gst_slab_definition_id'] ?? null,
            meta: []
        );

        $profile = $this->service->upsert($product, $data);

        return response()->json([
            'success' => true,
            'data' => $profile->fresh(),
        ]);
    }
}
