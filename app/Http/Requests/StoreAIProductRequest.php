<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAIProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user();
    }

    public function rules(): array
    {
        return [
            'ai_output' => ['required', 'array'],
            'ai_output.title' => ['required', 'string', 'max:150'],
            'ai_output.description' => ['required', 'string'],
            'ai_output.highlights' => ['nullable', 'array'],
            'ai_output.highlights.*' => ['string', 'max:200'],
            'ai_output.price_range' => ['required', 'array'],
            'ai_output.price_range.min' => ['nullable', 'numeric', 'min:0'],
            'ai_output.price_range.max' => ['nullable', 'numeric', 'min:0'],
            'ai_output.price_range.currency' => ['nullable', 'string', 'size:3'],
            'ai_output.attributes' => ['nullable', 'array'],
            'ai_output.media' => ['nullable', 'array'],
            'ai_output.media.*.url' => ['required_with:ai_output.media', 'url'],
            'ai_output.media.*.type' => ['nullable', 'in:image,video'],
            'ai_output.media.*.alt' => ['nullable', 'string', 'max:255'],
            'ai_output.media.*.position' => ['nullable', 'integer', 'min:0'],
            'ai_output.categories' => ['nullable', 'array'],
            'ai_output.categories.*' => ['string', 'max:120'],
            'ai_output.tags' => ['nullable', 'array'],
            'ai_output.tags.*' => ['string', 'max:120'],
            'ai_output.confidence' => ['required', 'numeric', 'min:0', 'max:100'],
            'ai_output.source_meta' => ['nullable', 'array'],

            'overrides' => ['nullable', 'array'],
            'overrides.title' => ['nullable', 'string', 'max:150'],
            'overrides.description' => ['nullable', 'string'],
            'overrides.highlights' => ['nullable', 'array'],
            'overrides.highlights.*' => ['string', 'max:200'],
            'overrides.price_range' => ['nullable', 'array'],
            'overrides.price_range.min' => ['nullable', 'numeric', 'min:0'],
            'overrides.price_range.max' => ['nullable', 'numeric', 'min:0'],
            'overrides.attributes' => ['nullable', 'array'],
            'overrides.categories' => ['nullable', 'array'],
            'overrides.categories.*' => ['string', 'max:120'],
            'overrides.tags' => ['nullable', 'array'],
            'overrides.tags.*' => ['string', 'max:120'],
            'overrides.sku' => ['nullable', 'string', 'max:80'],
        ];
    }
}
