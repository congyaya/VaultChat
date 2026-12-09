<?php

namespace App\Services\Messaging;

use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Global search across conversations the authenticated user may access.
// Uses the PostgreSQL tsvector/GIN index for full-text matching plus optional
// sender, date-range, and department filters.
class SearchService
{
    /**
     * @param  array<string, mixed>  $filters  keyword, sender_id, department_id, date_from, date_to
     * @return Collection<int, Message>
     */
    public function search(User $user, array $filters): Collection
    {
        $accessibleChannelIds = $this->accessibleChannelIds($user);

        if ($accessibleChannelIds->isEmpty()) {
            return collect();
        }

        $limit = (int) config('vaultchat.limits.search_result_limit');

        $query = Message::query()
            ->with(['sender:id,display_name,username,department_id', 'channel:id,name,department_id'])
            ->whereIn('channel_id', $accessibleChannelIds)
            ->whereNull('deleted_at');

        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            // Parameterized full-text match against the maintained tsvector.
            $query->whereRaw(
                "search_vector @@ plainto_tsquery('english', ?)",
                [$keyword]
            );
        }

        if (! empty($filters['sender_id'])) {
            $query->where('sender_id', (int) $filters['sender_id']);
        }

        if (! empty($filters['department_id'])) {
            $departmentId = (int) $filters['department_id'];
            $query->whereHas('channel', function ($q) use ($departmentId) {
                $q->where('department_id', $departmentId);
            });
        }

        if (! empty($filters['date_from'])) {
            $query->where('created_at', '>=', $this->parseDate($filters['date_from'])->startOfDay());
        }

        if (! empty($filters['date_to'])) {
            $query->where('created_at', '<=', $this->parseDate($filters['date_to'])->endOfDay());
        }

        return $query->orderByDesc('sequence')->limit($limit)->get();
    }

    /**
     * Channels the user may search: their memberships (Super Admin sees all).
     *
     * @return Collection<int, int>
     */
    private function accessibleChannelIds(User $user): Collection
    {
        if ($user->isSuperAdmin()) {
            return DB::table('channels')->pluck('id');
        }

        return DB::table('channel_user')
            ->where('user_id', $user->id)
            ->pluck('channel_id');
    }

    /**
     * Accepts MM/DD/YYYY (display format) or ISO dates.
     */
    private function parseDate(string $value): Carbon
    {
        $value = trim($value);

        if (preg_match('#^\d{2}/\d{2}/\d{4}$#', $value)) {
            return Carbon::createFromFormat('m/d/Y', $value);
        }

        return Carbon::parse($value);
    }
}
