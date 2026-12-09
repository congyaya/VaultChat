<?php

namespace App\Livewire;

use App\Models\Channel;
use App\Models\Template;
use App\Services\Messaging\AttachmentService;
use App\Services\Messaging\MessageService;
use App\Support\DomainException;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithFileUploads;

// Composes and sends messages into the active channel. Supports a single
// attachment per message and a quick-template drawer. Sending runs through the
// MessageService so risk scanning, encryption, and dedup all apply.
class MessageComposer extends Component
{
    use WithFileUploads;

    public int $channelId;

    public string $body = '';

    public $attachment = null;

    public bool $showTemplates = false;

    // Set by the browser MediaRecorder flow so a recorded clip is stored as a
    // first-class voice memo regardless of the uploaded blob's reported MIME.
    public bool $isVoice = false;

    public function rules(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:'.config('vaultchat.limits.message_chars')],
            'attachment' => ['nullable', 'file', 'max:'.intdiv((int) config('vaultchat.limits.attachment_bytes'), 1024)],
        ];
    }

    public function send(MessageService $messages, AttachmentService $attachments): void
    {
        $this->validate();

        $channel = Channel::findOrFail($this->channelId);

        if (Auth::user()->cannot('post', $channel)) {
            $this->addError('body', 'You cannot post in this conversation.');

            return;
        }

        $hasAttachment = $this->attachment !== null;
        $body = trim($this->body);

        if ($body === '' && ! $hasAttachment) {
            $this->addError('body', 'Type a message or attach a file.');

            return;
        }

        try {
            $type = $hasAttachment ? ($this->isVoice ? 'voice' : $this->detectType()) : 'text';

            // When only an attachment is sent, store a short placeholder body so
            // the encrypted-body invariant holds.
            $placeholder = $this->isVoice ? '[voice memo]' : '[attachment]';
            $message = $messages->send(Auth::user(), $channel, $body !== '' ? $body : $placeholder, [
                'type' => $type,
            ]);

            if ($hasAttachment) {
                // The Livewire temporary upload is an UploadedFile instance.
                $attachments->store($message, $this->attachment);
            }
        } catch (DomainException $e) {
            $this->addError('body', $e->getMessage());

            return;
        }

        $this->reset(['body', 'attachment', 'showTemplates', 'isVoice']);
        $this->dispatch('messageSent', channelId: $channel->id);
    }

    public function applyTemplate(int $templateId): void
    {
        $template = Template::find($templateId);
        if ($template !== null) {
            $this->body = trim($this->body === '' ? $template->body : $this->body."\n".$template->body);
        }
        $this->showTemplates = false;
    }

    public function notifyTyping(): void
    {
        $ttl = (int) config('vaultchat.presence.typing_ttl_seconds');
        cache()->put("typing:{$this->channelId}:".Auth::id(), Auth::user()->display_name, now()->addSeconds($ttl));
    }

    private function detectType(): string
    {
        $mime = $this->attachment->getMimeType() ?? '';
        if (str_starts_with($mime, 'image/')) {
            return 'image';
        }
        if (str_starts_with($mime, 'audio/')) {
            return 'voice';
        }

        return 'file';
    }

    public function render()
    {
        $user = Auth::user();

        $templates = Template::query()
            ->where(function ($q) use ($user) {
                $q->whereNull('department_id');
                if ($user->department_id !== null) {
                    $q->orWhere('department_id', $user->department_id);
                }
            })
            ->orderBy('title')
            ->get(['id', 'title', 'body']);

        return view('livewire.message-composer', ['templates' => $templates]);
    }
}
