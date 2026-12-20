<?php

namespace App\Http\Requests\SocialAccounts;

use Illuminate\Foundation\Http\FormRequest;

class InitSocialAuthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'provider' => 'required|string|in:facebook,instagram,tiktok,google,youtube,linkedin',
        ];
    }
}
