<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use App\Models\AIProductGeneration;
use Illuminate\Support\Facades\Log;

class SyncProductToWooCommerce implements ShouldQueue
{
    use Queueable, \App\Traits\HasStructuredLogs;

    public $productData;
    public $storeId;
    public $status;
    public $userId;

    /**
     * Create a new job instance.
     */
    public function __construct(array $productData, int $storeId, string $status, int $userId)
    {
        $this->productData = $productData;
        $this->storeId = $storeId;
        $this->status = $status;
        $this->userId = $userId;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $wooService = app(\App\Services\WooCommerce\WooCommerceService::class);

        $user = \App\Models\User::find($this->userId);
        if (!$user)
            return;

        // Set the user context if needed (multi-tenancy or user-based settings)
        // \Auth::login($user); 

        $settings = \App\Models\UserCommerceSetting::where('user_id', $user->id)
            ->where('id', $this->storeId)
            ->first();

        if (!$settings)
            return;

        $results = $wooService->syncProductToStores($this->productData, [$this->storeId], $this->status);

        // Save history for successful syncs
        foreach ($results as $storeId => $result) {
            if ($result['success'] ?? false) {
                try {
                    AIProductGeneration::create([
                        'user_id' => $this->userId,
                        'store_id' => $storeId,
                        'product_id' => $result['product_id'] ?? null,
                        'status' => 'created',
                        'confidence' => 1.0, // Manual/Direct sync implies 100% confidence
                        'ai_payload' => [
                            'title' => $this->productData['name'] ?? 'Untitled Product',
                            'description' => $this->productData['short_description'] ?? '',
                            'tags' => $this->productData['tags'] ?? [],
                            'highlights' => [], // Optional, can be extracted if available
                        ],
                        'source_meta' => [
                            'source' => 'manual_sync',
                            'original_product_data' => $this->productData,
                            'product_url' => $result['url'] ?? null,
                        ]
                    ]);
                } catch (\Exception $e) {
                    Log::error("Failed to save AIProductGeneration history", $this->getLogContext([
                        'error' => $e->getMessage(),
                        'store_id' => $storeId,
                        'user_id' => $this->userId
                    ]));
                }
            }
        }
    }
}
