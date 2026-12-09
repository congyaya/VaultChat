<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\RetentionPolicy;
use App\Services\Compliance\RetentionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Administer organization-wide and per-channel retention windows, and trigger
// an on-demand purge of expired messages.
class RetentionAdminController extends Controller
{
    public function __construct(private readonly RetentionService $retention) {}

    public function show(Request $request): JsonResponse
    {
        // allowed_days / default_days are non-sensitive configuration shared by
        // every admin so they can set per-channel windows. The organization-wide
        // value, however, is Super-Admin-only information: org-wide retention is
        // mutated under super.admin, and reading it must be scoped the same way.
        // A Department Admin sees null here rather than the real org window.
        $isSuperAdmin = $request->user()->isSuperAdmin();
        $org = $isSuperAdmin
            ? RetentionPolicy::query()->where('scope', 'organization')->first()
            : null;

        return $this->ok([
            'allowed_days' => array_values((array) config('vaultchat.retention.allowed_days')),
            'default_days' => (int) config('vaultchat.retention.default_days'),
            'organization_days' => $isSuperAdmin ? $org?->retention_days : null,
        ]);
    }

    public function updateOrganization(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'retention_days' => ['nullable', 'integer'],
        ]);

        $policy = $this->retention->setOrganizationDays(
            $validated['retention_days'] ?? null,
            $request->user()->id,
        );

        return $this->ok([
            'organization_days' => $policy->retention_days,
        ], 'Organization retention updated.');
    }

    public function updateChannel(Request $request, Channel $channel): JsonResponse
    {
        // Tenant isolation: a Department Admin may only set retention on channels
        // in their own department. Super Admins bypass via Gate::before.
        if ($request->user()->cannot('administer', $channel)) {
            abort(403, 'You cannot administer this channel.');
        }

        $validated = $request->validate([
            'retention_days' => ['nullable', 'integer'],
            'indefinite' => ['sometimes', 'boolean'],
        ]);

        $indefinite = (bool) ($validated['indefinite'] ?? false);

        $channel = $this->retention->setChannelRetention(
            $channel,
            $validated['retention_days'] ?? null,
            $indefinite,
            $request->user()->id,
        );

        return $this->ok([
            'channel_id' => $channel->id,
            'retention_days' => $channel->retention_days,
            'retention_indefinite' => $channel->retention_indefinite,
            'effective_days' => $this->retention->effectiveDays($channel),
        ], 'Channel retention updated.');
    }

    public function purge(Request $request): JsonResponse
    {
        $purged = $this->retention->purge($request->user()->id);

        return $this->ok(['purged' => $purged], "Retention purge complete: {$purged} message(s) removed.");
    }
}
