<?php

namespace App\Http\Requests\Chat;

use Illuminate\Foundation\Http\FormRequest;

class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'content' => 'nullable|string|max:5000',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,gif,pdf,doc,docx,mp4,mp3,wav|max:10240',
            'attachment_url' => 'nullable|url',
            'attachment_type' => 'nullable|string|in:image,video,audio,file',
            'reply_to_id' => 'nullable|integer|exists:messages,id',
        ];
    }
}
