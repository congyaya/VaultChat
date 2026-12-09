<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CsvImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->isSuperAdmin();
    }

    public function rules(): array
    {
        return [
            // Accept CSV files; size guard well above a 1000-row text file.
            'file' => ['required', 'file', 'max:10240'],
        ];
    }
}
