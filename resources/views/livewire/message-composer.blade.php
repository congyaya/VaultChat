<div class="border-t border-slate-200 bg-white px-4 py-3">
    @error('attachment') <p class="mb-2 text-sm text-red-600">{{ $message }}</p> @enderror

    <!-- Template drawer -->
    @if ($showTemplates)
        <div class="mb-3 max-h-40 overflow-y-auto rounded-lg border border-slate-200 bg-slate-50 p-2" x-cloak>
            @forelse ($templates as $template)
                <button
                    wire:key="tpl-{{ $template->id }}"
                    wire:click="applyTemplate({{ $template->id }})"
                    class="block w-full rounded-md px-2 py-1.5 text-left text-sm hover:bg-white"
                >
                    <span class="font-medium text-slate-700">{{ $template->title }}</span>
                    <span class="block truncate text-xs text-slate-400">{{ $template->body }}</span>
                </button>
            @empty
                <p class="px-2 py-1 text-xs text-slate-400">No templates available.</p>
            @endforelse
        </div>
    @endif

    <form wire:submit="send" class="flex items-end gap-2">
        <button
            type="button"
            wire:click="$toggle('showTemplates')"
            class="rounded-lg border border-slate-200 px-2.5 py-2 text-slate-500 hover:bg-slate-50"
            title="Quick templates"
        >&#9776;</button>

        <label class="cursor-pointer rounded-lg border border-slate-200 px-2.5 py-2 text-slate-500 hover:bg-slate-50" title="Attach a file">
            &#128206;
            <input type="file" wire:model="attachment" class="hidden">
        </label>

        {{-- Voice memo: records locally via the browser MediaRecorder API (no
             external dependency) and submits through the existing attachment
             pipeline as a first-class voice memo. --}}
        <div
            x-data="{
                recording: false,
                recorder: null,
                chunks: [],
                async toggle() {
                    if (this.recording) { this.recorder && this.recorder.stop(); return; }
                    if (!navigator.mediaDevices || !window.MediaRecorder) {
                        alert('Voice recording is not supported in this browser.');
                        return;
                    }
                    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                    this.recorder = new MediaRecorder(stream);
                    this.chunks = [];
                    this.recorder.ondataavailable = (e) => { if (e.data.size > 0) this.chunks.push(e.data); };
                    this.recorder.onstop = () => {
                        const blob = new Blob(this.chunks, { type: 'audio/webm' });
                        const file = new File([blob], 'voice-memo.webm', { type: 'audio/webm' });
                        this.$wire.upload('attachment', file, () => { this.$wire.set('isVoice', true); });
                        stream.getTracks().forEach((t) => t.stop());
                    };
                    this.recorder.start();
                    this.recording = true;
                },
            }"
        >
            <button
                type="button"
                @click="toggle()"
                :class="recording ? 'border-red-300 bg-red-50 text-red-600 animate-pulse' : 'border-slate-200 text-slate-500 hover:bg-slate-50'"
                class="rounded-lg border px-2.5 py-2"
                title="Record a voice memo"
                x-text="recording ? '⏹' : '🎤'"
            ></button>
        </div>

        <div class="flex-1">
            @if ($attachment)
                <p class="mb-1 text-xs text-slate-500">{{ $isVoice ? 'Voice memo ready' : 'Attached: '.$attachment->getClientOriginalName() }}</p>
            @endif
            <textarea
                wire:model="body"
                wire:keydown.debounce.1000ms="notifyTyping"
                rows="1"
                placeholder="Write a message&hellip;"
                class="block w-full resize-none rounded-lg border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
            ></textarea>
            @error('body') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>

        <button
            type="submit"
            class="rounded-lg bg-brand-600 px-4 py-2 font-medium text-white hover:bg-brand-700 disabled:opacity-50"
            wire:loading.attr="disabled"
            wire:target="send,attachment"
        >
            <span wire:loading.remove wire:target="send">Send</span>
            <span wire:loading wire:target="send">&hellip;</span>
        </button>
    </form>
</div>
