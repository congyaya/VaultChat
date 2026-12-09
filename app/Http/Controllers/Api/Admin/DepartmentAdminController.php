<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreChannelRequest;
use App\Models\Channel;
use App\Models\Department;
use App\Models\User;
use App\Services\Messaging\ChannelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Department and channel administration (create departments/channels, members).
class DepartmentAdminController extends Controller
{
    public function __construct(private readonly ChannelService $channels) {}

    public function storeDepartment(Request $request): JsonResponse
    {
        if (! $request->user()->isSuperAdmin()) {
            abort(403, 'Only a Super Admin can create departments.');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:departments,name'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $department = Department::create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        return $this->ok(['id' => $department->id], 'Department created.', 201);
    }

    public function storeChannel(StoreChannelRequest $request): JsonResponse
    {
        $actor = $request->user();
        $departmentId = $request->input('department_id');

        // Tenant isolation: a Department Admin may only create channels inside
        // their own department; a Super Admin may target any department.
        if (! $actor->isSuperAdmin()) {
            if ($actor->department_id === null
                || $departmentId === null
                || (int) $departmentId !== (int) $actor->department_id) {
                abort(403, 'You can only create channels in your own department.');
            }
        }

        $channel = Channel::create([
            'name' => $request->string('name'),
            'type' => 'department',
            'department_id' => $departmentId,
            'description' => $request->input('description'),
            'retention_days' => $request->input('retention_days'),
            'retention_indefinite' => $request->boolean('retention_indefinite'),
            'created_by' => $request->user()->id,
        ]);

        // The creator joins as a channel admin.
        $this->channels->addMember($channel, $request->user(), 'admin');

        return $this->ok(['id' => $channel->id], 'Channel created.', 201);
    }

    public function addMember(Request $request, Channel $channel): JsonResponse
    {
        $this->authorizeAdminister($request, $channel);

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'channel_role' => ['nullable', 'in:member,admin'],
        ]);

        $this->channels->addMember($channel, User::findOrFail($data['user_id']), $data['channel_role'] ?? 'member');

        return $this->ok(null, 'Member added.', 201);
    }

    public function removeMember(Request $request, Channel $channel, User $user): JsonResponse
    {
        $this->authorizeAdminister($request, $channel);

        $this->channels->removeMember($channel, $user);

        return $this->ok(null, 'Member removed.');
    }

    private function authorizeAdminister(Request $request, Channel $channel): void
    {
        if ($request->user()->cannot('administer', $channel)) {
            abort(403, 'You cannot administer this channel.');
        }
    }
}
