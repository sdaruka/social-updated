<?php

namespace App\Http\Requests\SocialAccounts;

use Illuminate\Foundation\Http\FormRequest;

class StoreSocialPagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'key' => 'required|string',
            'pages' => 'required|array|min:1',
            'pages.*' => 'string',
        ];
    }
}
