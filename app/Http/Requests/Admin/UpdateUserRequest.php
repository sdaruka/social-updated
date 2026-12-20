<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Middleware handles this
    }

    public function rules(): array
    {
        $user = $this->route('user');
        
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . ($user->id ?? $user),
            'role' => 'required|string|exists:roles,name',
            'plan_id' => 'nullable|exists:plans,id',
            'manager_id' => 'nullable|exists:users,id',
            'plan_purchased_at' => 'nullable|date',
            'plan_expires_at' => 'nullable|date',
            'plan_payment_details' => 'nullable|string',
            'can_import_youtube' => 'nullable|boolean',
            'shared_accounts' => 'nullable|array',
        ];
    }
}
