<?php

namespace App\Services\Tax;

use App\Models\GstSlabDefinition;
use App\Models\Product;
use App\Models\ProductGstProfile;
use App\ValueObjects\ProductGstData;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProductGstProfileService
{
    public function __construct(private readonly GstTaxClassResolver $resolver)
    {
    }

    public function upsert(Product $product, ProductGstData $data): ProductGstProfile
    {
        return DB::transaction(function () use ($product, $data) {
            $slab = $data->slabId ? GstSlabDefinition::find($data->slabId) : null;
            $effectiveRate = $slab ? $slab->rate : $data->gstRate;

            if ($data->enabled && $effectiveRate === null) {
                throw new InvalidArgumentException('GST rate required when GST is enabled.');
            }

            return ProductGstProfile::updateOrCreate(
                ['product_id' => $product->id],
                [
                    'gst_slab_definition_id' => $slab?->id,
                    'hsn_sac_code' => $data->hsnSacCode,
                    'gst_rate' => $effectiveRate,
                    'tax_category' => $data->taxCategory,
                    'input_tax_credit' => $data->inputTaxCredit,
                    'gst_enabled' => $data->enabled,
                    'woo_tax_class' => $this->resolver->resolve(
                        $data->applySlab($effectiveRate)
                    ),
                    'meta' => $data->meta,
                ]
            );
        });
    }

    public function disable(Product $product): void
    {
        ProductGstProfile::where('product_id', $product->id)->update([
            'gst_enabled' => false,
        ]);
    }

    public function toWooPayload(Product $product): array
    {
        $profile = $product->gstProfile;

        if (! $profile || ! $profile->gst_enabled) {
            return [];
        }

        return [
            'meta_data' => [
                [
                    'key' => '_gst_hsn_sac_code',
                    'value' => $profile->hsn_sac_code,
                ],
                [
                    'key' => '_gst_rate',
                    'value' => $profile->gst_rate,
                ],
                [
                    'key' => '_gst_tax_category',
                    'value' => $profile->tax_category,
                ],
                [
                    'key' => '_gst_input_tax_credit',
                    'value' => $profile->input_tax_credit ? 'yes' : 'no',
                ],
            ],
            'tax_class' => $profile->woo_tax_class,
        ];
    }
}
