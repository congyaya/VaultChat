<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'channel_id' => ['nullable', 'integer', 'exists:channels,id'],
            'keyword' => ['nullable', 'string', 'max:255'],
            'date_from' => ['nullable', 'string', 'max:32'],
            'date_to' => ['nullable', 'string', 'max:32'],
        ];
    }
}
