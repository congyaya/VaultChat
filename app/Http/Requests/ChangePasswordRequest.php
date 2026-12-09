<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            // Complexity / reuse rules are enforced in the service layer so the
            // error messages stay consistent across all entry points.
            'new_password' => ['required', 'string', 'min:12', 'max:255', 'different:current_password'],
        ];
    }
}
