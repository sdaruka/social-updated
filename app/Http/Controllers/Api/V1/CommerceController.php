<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AIProductGeneration;
use App\Models\UserCommerceSetting;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CommerceController extends Controller
{
    protected $wooService;

    public function __construct(\App\Services\WooCommerce\WooCommerceService $wooService)
    {
        $this->wooService = $wooService;
    }

    public function getSettings(Request $request)
    {
        $settings = UserCommerceSetting::where('user_id', auth()->id())->get();

        return response()->json([
            'success' => true,
            'settings' => $settings->map(fn ($setting) => $this->serializeSetting($setting)),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'id' => 'nullable|integer',
            'store_name' => 'required|string|max:255',
            'store_url' => 'required|url',
            'consumer_key' => 'nullable|string',
            'consumer_secret' => 'nullable|string',
            'currency' => 'nullable|string|size:3',
        ]);

        $userId = auth()->id();
        $id = $data['id'] ?? null;
        unset($data['id']);

        if ($id) {
            $setting = $this->resolveOwnedStore((int) $id);

            if ($this->isMaskedCredential($data['consumer_key'] ?? null) || empty($data['consumer_key'])) {
                unset($data['consumer_key']);
            }

            if ($this->isMaskedCredential($data['consumer_secret'] ?? null) || empty($data['consumer_secret'])) {
                unset($data['consumer_secret']);
            }

            $setting->update($data);
        } else {
            if (empty($data['consumer_key']) || empty($data['consumer_secret'])) {
                throw ValidationException::withMessages([
                    'consumer_key' => ['Consumer key is required for a new store connection.'],
                    'consumer_secret' => ['Consumer secret is required for a new store connection.'],
                ]);
            }

            $data['user_id'] = $userId;
            $data['is_active'] = true;
            UserCommerceSetting::create($data);
        }

        return response()->json([
            'success' => true,
            'message' => 'Commerce settings saved successfully.'
        ]);
    }

    public function deleteSettings(Request $request, $id)
    {
        $setting = $this->resolveOwnedStore((int) $id);
        $setting->delete();

        return response()->json([
            'success' => true,
            'message' => 'Store connection removed.'
        ]);
    }

    public function getGenerations(Request $request)
    {
        $generations = AIProductGeneration::where('user_id', auth()->id())
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'data' => $generations->items(),
            'meta' => [
                'current_page' => $generations->currentPage(),
                'last_page' => $generations->lastPage(),
                'total' => $generations->total(),
            ]
        ]);
    }

    public function getProducts(Request $request)
    {
        $request->validate([
            'store_id' => 'required|integer',
            'page' => 'nullable|integer',
            'per_page' => 'nullable|integer',
            'search' => 'nullable|string',
        ]);

        $store = $this->resolveOwnedStore((int) $request->store_id);

        try {
            $products = $this->wooService->fetchProducts($store->id, $request->all());
            return response()->json([
                'success' => true,
                'products' => $products
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch products.'
            ], 500);
        }
    }

    public function getCategories(Request $request)
    {
        $request->validate(['store_id' => 'required|integer']);
        $store = $this->resolveOwnedStore((int) $request->store_id);

        try {
            $categories = $this->wooService->fetchCategories($store->id);
            return response()->json(['success' => true, 'categories' => $categories]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to fetch categories.'], 500);
        }
    }

    public function getTags(Request $request)
    {
        $request->validate(['store_id' => 'required|integer']);
        $store = $this->resolveOwnedStore((int) $request->store_id);

        try {
            $tags = $this->wooService->fetchTags($store->id);
            return response()->json(['success' => true, 'tags' => $tags]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to fetch tags.'], 500);
        }
    }

    public function getTaxClasses(Request $request)
    {
        $request->validate(['store_id' => 'required|integer']);
        $store = $this->resolveOwnedStore((int) $request->store_id);

        try {
            $taxClasses = $this->wooService->fetchTaxClasses($store->id);
            return response()->json(['success' => true, 'tax_classes' => $taxClasses]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to fetch tax classes.'], 500);
        }
    }

    public function createProduct(Request $request)
    {
        $request->validate([
            'product' => 'required|array',
            'target_stores' => 'required|array|min:1',
            'target_stores.*' => 'integer',
            'status' => 'nullable|string|in:draft,publish',
            'images.*' => 'nullable|image|max:5120', // 5MB limit
            'product.remote_images' => 'nullable|array',
        ]);

        $stores = $this->resolveOwnedStores($request->input('target_stores', []));

        try {
            $productData = $request->input('product');
            $imageUrls = [];

            // Handle Remote Images (from Library)
            if ($request->filled('product.remote_images')) {
                foreach ($request->input('product.remote_images', []) as $url) {
                    if ($url)
                        $imageUrls[] = ['src' => $url];
                }
            }

            // Handle Image Uploads
            if ($request->hasFile('images')) {
                foreach ($request->file('images') as $file) {
                    $path = $file->store('commerce_temp', 'public');
                    $imageUrls[] = ['src' => asset(Storage::url($path))];
                }
            }
            $productData['images'] = $imageUrls;

            $status = $request->input('status', 'draft');
            $userId = auth()->id();

            foreach ($stores as $store) {
                \App\Jobs\SyncProductToWooCommerce::dispatch(
                    $productData,
                    (int) $store->id,
                    $status,
                    $userId
                );
            }

            return response()->json([
                'success' => true,
                'message' => 'Product publishing has been queued for ' . count($request->target_stores) . ' stores.'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Product creation failed: ' . $e->getMessage()
            ], 500);
        }
    }

    public function publishProduct(Request $request)
    {
        $request->validate([
            'product' => 'required|array',
            'target_stores' => 'required|array|min:1',
            'target_stores.*' => 'integer',
            'status' => 'nullable|string|in:draft,publish,future',
            'scheduled_at' => 'nullable|date',
        ]);

        $stores = $this->resolveOwnedStores($request->input('target_stores', []));

        try {
            $status = $request->input('status', 'draft') === 'publish' ? 'publish' : 'draft';
            $userId = auth()->id();

            foreach ($stores as $store) {
                \App\Jobs\SyncProductToWooCommerce::dispatch(
                    $request->product,
                    (int) $store->id,
                    $status,
                    $userId
                );
            }

            return response()->json([
                'success' => true,
                'message' => 'Product sync has been queued for ' . count($request->target_stores) . ' stores.'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Publishing failed: ' . $e->getMessage()
            ], 500);
        }
    }

    private function resolveOwnedStore(int $storeId): UserCommerceSetting
    {
        return UserCommerceSetting::query()
            ->where('user_id', auth()->id())
            ->whereKey($storeId)
            ->firstOrFail();
    }

    /**
     * @param  array<int,mixed>  $storeIds
     * @return Collection<int,UserCommerceSetting>
     */
    private function resolveOwnedStores(array $storeIds): Collection
    {
        $normalizedIds = collect($storeIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        $stores = UserCommerceSetting::query()
            ->where('user_id', auth()->id())
            ->whereIn('id', $normalizedIds)
            ->get();

        if ($stores->count() !== $normalizedIds->count()) {
            abort(404, 'Store not found.');
        }

        return $stores;
    }

    private function serializeSetting(UserCommerceSetting $setting): array
    {
        return [
            'id' => $setting->id,
            'store_name' => $setting->store_name,
            'store_url' => $setting->store_url,
            'consumer_key' => $this->maskCredential($setting->consumer_key),
            'consumer_secret' => $this->maskCredential($setting->consumer_secret),
            'has_consumer_key' => !empty($setting->consumer_key),
            'has_consumer_secret' => !empty($setting->consumer_secret),
            'currency' => $setting->currency,
            'is_active' => $setting->is_active,
        ];
    }

    private function maskCredential(?string $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        $length = strlen($value);
        if ($length <= 8) {
            return str_repeat('*', $length);
        }

        return substr($value, 0, 4) . str_repeat('*', max(4, $length - 8)) . substr($value, -4);
    }

    private function isMaskedCredential(?string $value): bool
    {
        return is_string($value) && str_contains($value, '*');
    }
}
