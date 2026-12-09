<?php

namespace App\Providers;

use App\Http\Middleware\EnforceActiveAccount;
use App\Http\Middleware\EnforcePasswordPolicyWeb;
use App\Services\Security\EncryptionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The message encryption service is a singleton: it holds the parsed
        // organization key and is reused across the request lifecycle.
        $this->app->singleton(EncryptionService::class, function () {
            return new EncryptionService((string) config('vaultchat.encryption_key'));
        });
    }

    public function boot(): void
    {
        Model::unguard();
        Model::shouldBeStrict(! $this->app->isProduction());

        // Super Admins implicitly pass every authorization gate.
        Gate::before(function ($user) {
            return $user->isSuperAdmin() ? true : null;
        });

        // Re-apply the session guards on every Livewire component update, not
        // just the initial full-page load. Livewire only runs the default web
        // + auth middleware on POST /livewire/update; without this, a session
        // whose password expired (or whose account was deactivated) mid-session
        // could keep invoking component actions, bypassing the redirect/denial
        // that guards the GET '/' workspace route. Registering the guards as
        // persistent middleware makes Livewire re-run them against the original
        // route ('/') on each update, closing that bypass.
        Livewire::addPersistentMiddleware([
            EnforceActiveAccount::class,
            EnforcePasswordPolicyWeb::class,
        ]);
    }
}
