<?php

use App\Http\Middleware\EnforceActiveAccount;
use App\Http\Middleware\EnforcePasswordPolicy;
use App\Http\Middleware\EnforcePasswordPolicyWeb;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Support\JsonErrorResponder;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Sanctum stateful guard for the single-page Livewire workspace.
        $middleware->statefulApi();

        $middleware->alias([
            'active.account' => EnforceActiveAccount::class,
            'password.policy' => EnforcePasswordPolicy::class,
            'password.policy.web' => EnforcePasswordPolicyWeb::class,
            'admin' => EnsureAdmin::class,
            'super.admin' => EnsureSuperAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Centralized JSON error contract: {"code":N,"msg":"..."} for API requests.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null; // let the default web renderer handle pages
            }

            return JsonErrorResponder::fromThrowable($e);
        });
    })
    ->create();
