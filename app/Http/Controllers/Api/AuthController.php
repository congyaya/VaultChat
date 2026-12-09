<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Services\Auth\AuthenticationService;
use App\Services\Auth\PasswordPolicyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

// Local credential auth: login (session + token), logout, change password, me.
class AuthController extends Controller
{
    public function __construct(
        private readonly AuthenticationService $auth,
        private readonly PasswordPolicyService $passwords,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->auth->attempt(
            $request->string('username'),
            $request->string('password'),
            $request->ip(),
        );

        // Establish a stateful session for the SPA. Token/API clients (no
        // stateful session on the request) skip session regeneration and rely
        // solely on the issued bearer token below.
        Auth::login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        // Issue a Sanctum token for API clients as well.
        $token = $user->createToken('vaultchat-spa')->plainTextToken;

        return $this->ok([
            'user' => $this->userPayload($user),
            'token' => $token,
            'password_expired' => $this->passwords->isExpired($user),
        ], 'Logged in.');
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user !== null) {
            $user->currentAccessToken()?->delete();
        }

        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $this->ok(null, 'Logged out.');
    }

    public function me(Request $request): JsonResponse
    {
        return $this->ok($this->userPayload($request->user()));
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->string('current_password'), $user->password)) {
            return $this->errorResponse();
        }

        $this->auth->setPassword($user, $request->string('new_password'));

        return $this->ok(null, 'Password updated.');
    }

    private function errorResponse(): JsonResponse
    {
        return response()->json(['code' => 422, 'msg' => 'Current password is incorrect.'], 422);
    }

    private function userPayload($user): array
    {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'display_name' => $user->display_name,
            'email' => $user->email,
            'role' => $user->role,
            'department_id' => $user->department_id,
            'status' => $user->status,
        ];
    }
}
