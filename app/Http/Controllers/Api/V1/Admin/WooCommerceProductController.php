<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\DataTransferObjects\AIProductData;
use App\DataTransferObjects\ProductOverrideData;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAIProductRequest;
use App\Services\Products\ProductCreationService;
use App\Services\Products\VariableProductBuilderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WooCommerceProductController extends Controller
{
    public function __construct(
        private readonly ProductCreationService $creationService,
        private readonly VariableProductBuilderService $variableService
    ) {
    }

    public function createFromAI(StoreAIProductRequest $request): JsonResponse
    {
        $aiPayload = AIProductData::fromArray($request->input('ai_output'));
        $overridePayload = ProductOverrideData::fromArray($request->input('overrides'));

        $preview = $this->creationService->createDraftProduct($aiPayload, $overridePayload, $request->user());

        return response()->json([
            'success' => true,
            'data' => $preview->toArray(),
        ], 201);
    }

    public function buildVariable(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product' => ['required', 'array'],
            'product.name' => ['required', 'string', 'max:255'],
            'product.sku' => ['nullable', 'string', 'max:80'],
            'product.regular_price' => ['nullable', 'numeric', 'min:0'],
            'product.sale_price' => ['nullable', 'numeric', 'min:0'],
            'product.stock_status' => ['nullable', 'string', 'max:20'],
            'product.manage_stock' => ['nullable', 'boolean'],
            'product.stock_quantity' => ['nullable', 'integer', 'min:0'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'attributes' => ['required', 'array', 'min:1'],
            'attributes.*.name' => ['required', 'string', 'max:100'],
            'attributes.*.options' => ['required', 'array', 'min:1'],
            'variations' => ['nullable', 'array'],
        ]);

        $result = $this->variableService->build($validated);

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }
}
