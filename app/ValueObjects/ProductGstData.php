<?php

namespace App\ValueObjects;

class ProductGstData
{
    public function __construct(
        public readonly bool $enabled,
        public readonly ?string $hsnSacCode,
        public readonly ?float $gstRate,
        public readonly string $taxCategory,
        public readonly bool $inputTaxCredit,
        public readonly ?string $wooTaxClass,
        public readonly ?int $slabId,
        public readonly array $meta = []
    ) {
    }

    public function applySlab(?float $slabRate): self
    {
        if (! $this->enabled || $slabRate === null) {
            return $this;
        }

        return new self(
            enabled: $this->enabled,
            hsnSacCode: $this->hsnSacCode,
            gstRate: $slabRate,
            taxCategory: $this->taxCategory,
            inputTaxCredit: $this->inputTaxCredit,
            wooTaxClass: $this->wooTaxClass,
            slabId: $this->slabId,
            meta: $this->meta
        );
    }
}
