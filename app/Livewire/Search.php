<?php

namespace App\Livewire;

use App\Models\Channel;
use App\Models\Department;
use App\Models\User;
use App\Services\Compliance\ContactMaskingService;
use App\Services\Messaging\MessageService;
use App\Services\Messaging\SearchService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

// Global full-text search across the conversations the user may access. Backed
// by the PostgreSQL tsvector index via SearchService. Exposes keyword, sender,
// department, and date-range filters (all passed through to SearchService).
class Search extends Component
{
    public bool $open = false;

    public string $keyword = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public ?int $senderId = null;

    public ?int $departmentId = null;

    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    // Open the selected conversation and close the search popover. Both actions
    // run server-side: chaining $set after $dispatch inside a wire:click JS
    // expression fails in Livewire 3 ($set is not defined in that scope).
    public function select(int $channelId): void
    {
        $this->dispatch('channelSelected', channelId: $channelId);
        $this->open = false;
    }

    public function render(SearchService $search, MessageService $messages, ContactMaskingService $masking)
    {
        $results = [];
        $viewer = Auth::user();

        // Filter option lists scoped to the conversations the viewer may search:
        // a Super Admin sees all channels, everyone else only their memberships.
        $channelIds = $viewer->isSuperAdmin()
            ? Channel::query()->pluck('id')
            : DB::table('channel_user')->where('user_id', $viewer->id)->pluck('channel_id');

        $senders = User::query()
            ->whereIn('id', DB::table('channel_user')->whereIn('channel_id', $channelIds)->distinct()->pluck('user_id'))
            ->orderBy('display_name')
            ->get(['id', 'display_name']);

        $departments = Department::query()
            ->whereIn('id', Channel::query()->whereIn('id', $channelIds)->whereNotNull('department_id')->distinct()->pluck('department_id'))
            ->orderBy('name')
            ->get(['id', 'name']);

        if ($this->open && trim($this->keyword) !== '') {
            $found = $search->search($viewer, [
                'keyword' => $this->keyword,
                'sender_id' => $this->senderId ?: null,
                'department_id' => $this->departmentId ?: null,
                'date_from' => $this->dateFrom ?: null,
                'date_to' => $this->dateTo ?: null,
            ]);

            foreach ($found as $message) {
                $body = $messages->decryptBody($message);
                if ($masking->shouldMask($viewer->department_id, $message->sender?->department_id)) {
                    $body = $masking->mask($body);
                }

                $results[] = [
                    'id' => $message->id,
                    'channel_id' => $message->channel_id,
                    'channel' => $message->channel?->name,
                    'sender' => $message->sender?->display_name,
                    'body' => $body,
                    'at' => $message->created_at?->format('m/d/Y H:i'),
                ];
            }
        }

        return view('livewire.search', [
            'results' => $results,
            'senders' => $senders,
            'departments' => $departments,
        ]);
    }
}
