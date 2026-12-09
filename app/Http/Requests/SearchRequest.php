<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'keyword' => ['nullable', 'string', 'max:255'],
            'sender_id' => ['nullable', 'integer', 'exists:users,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            // MM/DD/YYYY display format or ISO date.
            'date_from' => ['nullable', 'string', 'max:32'],
            'date_to' => ['nullable', 'string', 'max:32'],
        ];
    }
}
