<?php

use App\Http\Controllers\Api\Admin\DepartmentAdminController;
use App\Http\Controllers\Api\Admin\ExportAdminController;
use App\Http\Controllers\Api\Admin\ReportAdminController;
use App\Http\Controllers\Api\Admin\RetentionAdminController;
use App\Http\Controllers\Api\Admin\SensitiveWordAdminController;
use App\Http\Controllers\Api\Admin\UserAdminController;
use App\Http\Controllers\Api\AttachmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChannelController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PresenceController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\StreamController;
use App\Http\Controllers\Api\TaskController;
use Illuminate\Support\Facades\Route;

// ---------------------------------------------------------------------------
// Public endpoints (no authentication required).
// ---------------------------------------------------------------------------
Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:10,1')
    ->name('api.auth.login');

// ---------------------------------------------------------------------------
// Authenticated endpoints. Sanctum guards both the SPA session and API tokens;
// active.account rejects deactivated users; password.policy forces expired
// passwords to be changed before any other action.
// ---------------------------------------------------------------------------
Route::middleware(['auth:sanctum', 'active.account', 'password.policy'])->group(function () {

    // Session / account. Password change is deliberately tight (anti-brute-force).
    Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('throttle:30,1')->name('api.auth.logout');
    Route::get('/auth/me', [AuthController::class, 'me'])->middleware('throttle:120,1')->name('api.auth.me');
    Route::post('/auth/password', [AuthController::class, 'changePassword'])->middleware('throttle:10,1')->name('api.auth.password');

    // Channels (read-mostly navigation surface).
    Route::middleware('throttle:120,1')->group(function () {
        Route::get('/channels', [ChannelController::class, 'index'])->name('api.channels.index');
        Route::get('/channels/{channel}', [ChannelController::class, 'show'])->name('api.channels.show');
        Route::post('/channels/{channel}/mute', [ChannelController::class, 'mute'])->name('api.channels.mute');
        Route::post('/channels/{channel}/pin', [ChannelController::class, 'pin'])->name('api.channels.pin');
        Route::delete('/channels/{channel}/pin', [ChannelController::class, 'unpin'])->name('api.channels.unpin');
    });

    // Messages.
    Route::get('/channels/{channel}/messages', [MessageController::class, 'index'])->middleware('throttle:120,1')->name('api.messages.index');
    Route::post('/messages', [MessageController::class, 'store'])
        ->middleware('throttle:120,1')
        ->name('api.messages.store');
    Route::patch('/messages/{message}', [MessageController::class, 'update'])->middleware('throttle:60,1')->name('api.messages.update');
    Route::delete('/messages/{message}', [MessageController::class, 'destroy'])->middleware('throttle:60,1')->name('api.messages.destroy');
    Route::post('/messages/{message}/star', [MessageController::class, 'star'])->middleware('throttle:120,1')->name('api.messages.star');
    Route::delete('/messages/{message}/star', [MessageController::class, 'unstar'])->middleware('throttle:120,1')->name('api.messages.unstar');

    // Attachments.
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->middleware('throttle:120,1')->name('api.attachments.show');

    // Search (relatively expensive full-text queries).
    Route::get('/search', SearchController::class)->middleware('throttle:60,1')->name('api.search');

    // Contacts / templates.
    Route::post('/contacts/block', [ContactController::class, 'block'])->middleware('throttle:30,1')->name('api.contacts.block');
    Route::post('/contacts/unblock', [ContactController::class, 'unblock'])->middleware('throttle:30,1')->name('api.contacts.unblock');
    Route::get('/templates', [ContactController::class, 'templates'])->middleware('throttle:60,1')->name('api.templates.index');

    // Tasks.
    Route::middleware('throttle:60,1')->group(function () {
        Route::post('/tasks', [TaskController::class, 'promote'])->name('api.tasks.promote');
        Route::get('/tasks/{task}', [TaskController::class, 'show'])->name('api.tasks.show');
        Route::post('/tasks/{task}/transition', [TaskController::class, 'transition'])->name('api.tasks.transition');
        Route::post('/tasks/{task}/updates', [TaskController::class, 'update'])->name('api.tasks.update');
    });

    // Reports (member-facing). Submission is tight to deter report spam.
    Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:20,1')->name('api.reports.store');
    Route::get('/reports', [ReportController::class, 'index'])->middleware('throttle:60,1')->name('api.reports.index');

    // Notifications.
    Route::get('/notifications', [NotificationController::class, 'index'])->middleware('throttle:120,1')->name('api.notifications.index');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->middleware('throttle:120,1')->name('api.notifications.read');

    // Presence (high-frequency heartbeats / typing signals).
    Route::post('/presence/heartbeat', [PresenceController::class, 'heartbeat'])->middleware('throttle:120,1')->name('api.presence.heartbeat');
    Route::post('/presence/typing', [PresenceController::class, 'typing'])->middleware('throttle:120,1')->name('api.presence.typing');

    // Real-time: SSE primary + poll fallback (poll is intentionally generous).
    Route::get('/stream', [StreamController::class, 'stream'])->middleware('throttle:60,1')->name('api.stream');
    Route::get('/poll', [StreamController::class, 'poll'])->middleware('throttle:240,1')->name('api.poll');

    // -----------------------------------------------------------------------
    // Administration. The `admin` middleware rejects non-admins for the whole
    // group. Organization-wide operations additionally require `super.admin`;
    // Department-Admin-accessible endpoints are tenant-scoped per controller.
    // -----------------------------------------------------------------------
    Route::prefix('admin')->name('api.admin.')->middleware(['admin', 'throttle:60,1'])->group(function () {
        // User management. Listing is admin-wide (scoped to own department for a
        // Department Admin); all mutations are Super-Admin-only.
        Route::get('/users', [UserAdminController::class, 'index'])->name('users.index');
        Route::middleware('super.admin')->group(function () {
            Route::post('/users', [UserAdminController::class, 'store'])->name('users.store');
            Route::post('/users/{user}/deactivate', [UserAdminController::class, 'deactivate'])->name('users.deactivate');
            Route::post('/users/{user}/reactivate', [UserAdminController::class, 'reactivate'])->name('users.reactivate');
            Route::post('/users/import', [UserAdminController::class, 'import'])->name('users.import');

            // Department creation is organization-wide.
            Route::post('/departments', [DepartmentAdminController::class, 'storeDepartment'])->name('departments.store');
        });

        // Channels & members: admins manage channels in their own department
        // (Super Admin org-wide); tenant scoping enforced in the controller.
        Route::post('/channels', [DepartmentAdminController::class, 'storeChannel'])->name('channels.store');
        Route::post('/channels/{channel}/members', [DepartmentAdminController::class, 'addMember'])->name('channels.members.add');
        Route::delete('/channels/{channel}/members/{user}', [DepartmentAdminController::class, 'removeMember'])->name('channels.members.remove');

        // Retention. Reading and per-channel windows are admin (channel scoping
        // in the controller); the organization policy and purge are Super-Admin-only.
        Route::get('/retention', [RetentionAdminController::class, 'show'])->name('retention.show');
        Route::put('/retention/channels/{channel}', [RetentionAdminController::class, 'updateChannel'])->name('retention.channel');
        Route::middleware('super.admin')->group(function () {
            Route::put('/retention/organization', [RetentionAdminController::class, 'updateOrganization'])->name('retention.organization');
            Route::post('/retention/purge', [RetentionAdminController::class, 'purge'])->name('retention.purge');
        });

        // Sensitive-word dictionary: organization-wide, Super-Admin-only.
        Route::middleware('super.admin')->group(function () {
            Route::get('/sensitive-words', [SensitiveWordAdminController::class, 'index'])->name('words.index');
            Route::post('/sensitive-words', [SensitiveWordAdminController::class, 'store'])->name('words.store');
            Route::put('/sensitive-words/{sensitiveWord}', [SensitiveWordAdminController::class, 'update'])->name('words.update');
            Route::delete('/sensitive-words/{sensitiveWord}', [SensitiveWordAdminController::class, 'destroy'])->name('words.destroy');
        });

        // Report triage: admin-wide, scoped to own department for a Department Admin.
        Route::get('/reports', [ReportAdminController::class, 'index'])->name('reports.index');
        Route::get('/reports/{report}', [ReportAdminController::class, 'show'])->name('reports.show');
        Route::post('/reports/{report}/transition', [ReportAdminController::class, 'transition'])->name('reports.transition');

        // Legal-hold export: a Department Admin may export only their own
        // department's channels; an unscoped (organization-wide) export is
        // Super-Admin-only. Enforced in the controller.
        Route::post('/exports', [ExportAdminController::class, 'store'])->name('exports.store');
    });
});
