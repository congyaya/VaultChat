<?php

namespace App\Http\Requests;

use App\Enums\MessageType;
use Illuminate\Foundation\Http\FormRequest;

class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $maxChars = (int) config('vaultchat.limits.message_chars');

        return [
            'channel_id' => ['required', 'integer', 'exists:channels,id'],
            'body' => ['required_without:attachment', 'nullable', 'string', 'max:'.$maxChars],
            // Clients may only submit content types; privileged types
            // (system, notification, task_card) are server-generated.
            'type' => ['nullable', 'string', 'in:'.implode(',', MessageType::userAuthoredValues())],
            'dedup_key' => ['nullable', 'string', 'max:64'],
            'attachment' => ['nullable', 'file', 'max:25600'], // 25 MB in KB
        ];
    }
}
