<?php

use App\Livewire\Auth\Login;
use App\Livewire\Auth\PasswordExpired;
use App\Livewire\Workspace;
use Illuminate\Support\Facades\Route;

// Login screen (full-page Livewire component). Authenticated users are bounced
// straight to the workspace.
Route::get('/login', Login::class)
    ->middleware('guest')
    ->name('login');

// Forced password-change screen. Reachable while authenticated and active, but
// deliberately NOT behind the password-expiry guard (otherwise it would loop).
Route::middleware(['auth', 'active.account'])->group(function () {
    Route::get('/password/expired', PasswordExpired::class)->name('password.expired');
});

// The single-page workspace. Everything else in the app is driven by Livewire
// components and API calls from within this shell. An expired password is forced
// through the change-password flow before any of this becomes reachable.
Route::middleware(['auth', 'active.account', 'password.policy.web'])->group(function () {
    Route::get('/', Workspace::class)->name('workspace');
});
