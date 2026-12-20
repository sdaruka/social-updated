<?php

namespace App\Http\Requests\SocialAccounts;

use Illuminate\Foundation\Http\FormRequest;

class GetSocialPagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'key' => 'required|string',
        ];
    }
}
