<?php

namespace App\Services\Tax;

use App\ValueObjects\ProductGstData;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class GstTaxClassResolver
{
    public function __construct(private readonly ?array $classMap = null)
    {
    }

    public function resolve(ProductGstData $gst): ?string
    {
        $map = $this->classMap ?? config('taxes.woo_gst_classes', []);

        if (! $gst->enabled || empty($gst->gstRate)) {
            return Arr::get($map, 'none');
        }

        $key = sprintf(
            '%s_%s',
            $gst->taxCategory ?: 'none',
            Str::replace('.', '_', (string) $gst->gstRate)
        );

        return $gst->wooTaxClass ?? $map[$key] ?? Arr::get($map, 'none');
    }
}
