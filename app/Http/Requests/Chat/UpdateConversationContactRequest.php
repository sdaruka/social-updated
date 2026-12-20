<?php

namespace App\Http\Requests\Chat;

use Illuminate\Foundation\Http\FormRequest;

class UpdateConversationContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'notes' => 'nullable|string|max:1000',
            'participant_email' => 'nullable|email|max:255',
            'participant_phone' => 'nullable|string|max:20',
            'participant_location' => 'nullable|string|max:255',
            'tags' => 'nullable|array',
        ];
    }
}

