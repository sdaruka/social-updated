<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Middleware handles this
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'string', 'exists:roles,name'],
            'plan_id' => ['nullable', 'exists:plans,id'],
            'plan_purchased_at' => ['nullable', 'date'],
            'plan_expires_at' => ['nullable', 'date'],
            'manager_id' => ['nullable', 'exists:users,id'],
            'can_import_youtube' => ['nullable', 'boolean'],
            'shared_accounts' => ['nullable', 'array'],
        ];
    }
}
