<?php

namespace App\Http\Requests;

use App\Services\Compliance\RetentionService;
use Illuminate\Foundation\Http\FormRequest;

class StoreChannelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'retention_days' => ['nullable', 'integer'],
            'retention_indefinite' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $days = $this->input('retention_days');
            if ($days !== null && ! app(RetentionService::class)->isAllowedDays((int) $days)) {
                $allowed = implode(', ', config('vaultchat.retention.allowed_days'));
                $validator->errors()->add('retention_days', "Retention must be one of: {$allowed} days, or indefinite.");
            }
        });
    }
}
