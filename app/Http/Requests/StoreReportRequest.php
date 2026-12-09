<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'category' => ['required', 'in:harassment,policy_violation'],
            'description' => ['required', 'string', 'min:5', 'max:5000'],
            'reported_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'message_id' => ['nullable', 'integer', 'exists:messages,id'],
            'channel_id' => ['nullable', 'integer', 'exists:channels,id'],
        ];
    }
}
