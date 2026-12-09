<?php

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

// Translates any thrown exception into the uniform JSON error contract
// {"code": <int>, "msg": "<string>", "errors"?: {...}} with no stack traces.
class JsonErrorResponder
{
    public static function fromThrowable(Throwable $e): JsonResponse
    {
        if ($e instanceof ValidationException) {
            return self::make(422, 'Validation failed.', $e->errors());
        }

        if ($e instanceof AuthenticationException) {
            return self::make(401, 'Authentication required.');
        }

        if ($e instanceof AuthorizationException) {
            return self::make(403, 'You are not authorized to perform this action.');
        }

        if ($e instanceof ModelNotFoundException) {
            return self::make(404, 'The requested resource was not found.');
        }

        if ($e instanceof DomainException) {
            return self::make($e->status(), $e->getMessage());
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();

            return self::make($status, $e->getMessage() ?: self::defaultMessage($status));
        }

        // Unexpected error: never leak internals.
        return self::make(500, 'An unexpected error occurred.');
    }

    public static function make(int $code, string $msg, array $errors = []): JsonResponse
    {
        $payload = ['code' => $code, 'msg' => $msg];

        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        return new JsonResponse($payload, $code);
    }

    private static function defaultMessage(int $status): string
    {
        return match ($status) {
            400 => 'Bad request.',
            403 => 'Forbidden.',
            404 => 'Not found.',
            405 => 'Method not allowed.',
            429 => 'Too many requests.',
            default => 'Request could not be processed.',
        };
    }
}
