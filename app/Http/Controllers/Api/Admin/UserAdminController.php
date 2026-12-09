<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CsvImportRequest;
use App\Http\Requests\StoreUserRequest;
use App\Models\User;
use App\Services\Admin\CsvImportService;
use App\Services\Auth\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Super Admin user management: create, deactivate/reactivate, CSV batch import.
class UserAdminController extends Controller
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly CsvImportService $csv,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();

        $users = User::query()
            ->with('department:id,name')
            // Tenant isolation: a Department Admin only sees users in their own
            // department; a Super Admin sees the entire organization.
            ->when(! $actor->isSuperAdmin(), fn ($q) => $q->where('department_id', $actor->department_id))
            ->orderBy('display_name')
            ->limit(1000)
            ->get();

        return $this->ok($users->map(fn (User $u) => [
            'id' => $u->id,
            'username' => $u->username,
            'display_name' => $u->display_name,
            'role' => $u->role,
            'status' => $u->status,
            'department' => $u->department?->name,
        ]));
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = $this->accounts->create($request->validated(), $request->user());

        return $this->ok(['id' => $user->id, 'username' => $user->username], 'User created.', 201);
    }

    public function deactivate(Request $request, User $user): JsonResponse
    {
        if ($user->id === $request->user()->id) {
            return response()->json(['code' => 422, 'msg' => 'You cannot deactivate your own account.'], 422);
        }

        $this->accounts->deactivate($user, $request->user());

        return $this->ok(['status' => 'deactivated'], 'Account deactivated; sessions invalidated.');
    }

    public function reactivate(Request $request, User $user): JsonResponse
    {
        $this->accounts->reactivate($user, $request->user());

        return $this->ok(['status' => 'active'], 'Account reactivated.');
    }

    public function import(CsvImportRequest $request): JsonResponse
    {
        $result = $this->csv->import($request->file('file')->getRealPath());

        return $this->ok($result, 'CSV import processed.');
    }
}
