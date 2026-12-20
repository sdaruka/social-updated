<?php

namespace App\Models;

use App\ValueObjects\ProductGstData;
use Illuminate\Database\Eloquent\Model;

class ProductGstProfile extends Model
{
    protected $fillable = [
        'product_id',
        'gst_slab_definition_id',
        'hsn_sac_code',
        'gst_rate',
        'tax_category',
        'input_tax_credit',
        'gst_enabled',
        'woo_tax_class',
        'meta',
    ];

    protected $casts = [
        'gst_rate' => 'float',
        'input_tax_credit' => 'boolean',
        'gst_enabled' => 'boolean',
        'meta' => 'array',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function slab()
    {
        return $this->belongsTo(GstSlabDefinition::class, 'gst_slab_definition_id');
    }

    public function toValueObject(): ProductGstData
    {
        return new ProductGstData(
            enabled: $this->gst_enabled,
            hsnSacCode: $this->hsn_sac_code,
            gstRate: $this->gst_rate,
            taxCategory: $this->tax_category,
            inputTaxCredit: $this->input_tax_credit,
            wooTaxClass: $this->woo_tax_class,
            slabId: $this->gst_slab_definition_id,
            meta: $this->meta ?? []
        );
    }
}
