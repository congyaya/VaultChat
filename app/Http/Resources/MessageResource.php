<?php

namespace App\Http\Resources;

use App\Services\Compliance\ContactMaskingService;
use App\Services\Messaging\MessageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property \App\Models\Message $resource
 */
class MessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $message = $this->resource;
        $viewer = $request->user();

        $body = app(MessageService::class)->decryptBody($message);

        // Cross-department contact masking on display.
        if ($viewer !== null && $message->type === 'text' && ! $message->isDeleted()) {
            $masking = app(ContactMaskingService::class);
            if ($masking->shouldMask($viewer->department_id, $message->sender?->department_id)) {
                $body = $masking->mask($body);
            }
        }

        return [
            'id' => $message->id,
            'sequence' => $message->sequence,
            'channel_id' => $message->channel_id,
            'type' => $message->type,
            'body' => $body,
            'deleted' => $message->isDeleted(),
            'edited' => $message->edited_at !== null,
            'editable' => $message->isEditable() && $viewer?->id === $message->sender_id,
            'risk_flagged' => (bool) $message->risk_flagged,
            'meta' => $message->meta,
            'sender' => [
                'id' => $message->sender?->id,
                'display_name' => $message->sender?->display_name,
                'username' => $message->sender?->username,
            ],
            'attachments' => AttachmentResource::collection($this->whenLoaded('attachments')),
            'sent_at' => $message->created_at?->toIso8601String(),
            'sent_at_display' => $message->created_at?->format('m/d/Y H:i'),
        ];
    }
}
