<?php

namespace App\Http\Requests\Repurpose;

use Illuminate\Foundation\Http\FormRequest;

class StartRepurposeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'media_id' => ['required', 'integer', 'exists:media,id'],
            'platforms' => ['required', 'array', 'min:1'],
            'platforms.*' => ['string', 'in:tiktok,instagram_reel,facebook_reel,youtube_short,youtube'],
        ];
    }
}
