<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EditMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $maxChars = (int) config('vaultchat.limits.message_chars');

        return [
            'body' => ['required', 'string', 'max:'.$maxChars],
        ];
    }
}
