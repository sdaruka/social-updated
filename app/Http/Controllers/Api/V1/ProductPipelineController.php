<?php

namespace App\Http\Controllers\Api\V1;

use App\DataTransferObjects\AIProductData;
use App\DataTransferObjects\ProductOverrideData;
use App\Http\Controllers\Controller;
use App\Services\Products\ProductCreationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request; // Added
use App\Models\AIProductGeneration; // Added
use App\Models\UserCommerceSetting; // Added

class ProductPipelineController extends Controller
{
    public function __construct(private readonly ProductCreationService $productService) // Changed $service to $productService
    {
    }

    public function store(Request $request) // Changed type hint from StoreAIProductRequest to Request, removed JsonResponse return type hint
    {
        $data = $request->validate([
            'ai_output' => 'required|array',
            'overrides' => 'nullable|array',
            'store_id' => 'nullable|exists:user_commerce_settings,id',
        ]);

        $userId = auth()->id();
        $storeId = $data['store_id'] ?? null;

        // If no store_id provided, try to find the first active store for the user
        if (!$storeId) {
            $storeId = UserCommerceSetting::where('user_id', $userId) // Changed \App\Models\UserCommerceSetting to UserCommerceSetting
                ->where('is_active', true)
                ->value('id');
        }

        // Initialize DTOs
        $productData = AIProductData::fromArray($data['ai_output']);
        $overrides = ProductOverrideData::fromArray($data['overrides'] ?? []);

        // Step 1: Log the generation attempt
        $generation = AIProductGeneration::create([
            'user_id' => $userId,
            'store_id' => $storeId,
            'status' => 'processing',
            'ai_payload' => $data['ai_output'],
            'source_meta' => $data['overrides'] ?? [],
        ]);

        try {
            // Step 2: Use the service to create the product in WooCommerce
            // Note: productService returns ProductPreviewData object
            $preview = $this->productService->createDraftProduct($productData, $overrides, $storeId);

            // Step 3: Update generation log with success
            $generation->update([
                'status' => 'created',
                'product_id' => $preview->productId,
                'source_meta' => [
                    'product_url' => $preview->permalink,
                    'store_id' => $storeId,
                    'overrides' => $data['overrides'] ?? []
                ],
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Product draft created successfully.',
                'product_id' => $preview->productId,
                'url' => $preview->permalink,
                'generation_id' => $generation->id
            ]);

        } catch (\Exception $e) {
            $generation->update([
                'status' => 'failed',
                'warnings' => ['error' => $e->getMessage()]
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create product: ' . $e->getMessage(),
            ], 500);
        }
    }
}
