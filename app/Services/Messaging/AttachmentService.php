<?php

namespace App\Services\Messaging;

use App\Models\Attachment;
use App\Models\Message;
use App\Support\DomainException;
use Illuminate\Http\UploadedFile;

// Persists uploaded attachments (images, voice memos, files) to the host
// filesystem, enforcing the 25 MB size cap.
class AttachmentService
{
    public function store(Message $message, UploadedFile $file): Attachment
    {
        $max = (int) config('vaultchat.limits.attachment_bytes');

        if ($file->getSize() > $max) {
            $mb = intdiv($max, 1024 * 1024);
            throw DomainException::unprocessable("Attachment exceeds the {$mb} MB limit.");
        }

        $kind = $this->detectKind($file->getMimeType() ?? '');
        $path = $file->store('messages/'.$message->channel_id, 'attachments');

        if ($path === false) {
            throw DomainException::unprocessable('Failed to store attachment.');
        }

        return Attachment::create([
            'message_id' => $message->id,
            'disk' => 'attachments',
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'kind' => $kind,
            'size_bytes' => $file->getSize(),
        ]);
    }

    private function detectKind(string $mime): string
    {
        if (str_starts_with($mime, 'image/')) {
            return 'image';
        }
        if (str_starts_with($mime, 'audio/')) {
            return 'voice';
        }

        return 'file';
    }
}
