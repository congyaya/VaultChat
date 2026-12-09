<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

abstract class Controller
{
    /**
     * Uniform success envelope for API responses.
     */
    protected function ok(mixed $data = null, string $message = 'OK', int $status = 200): JsonResponse
    {
        return response()->json([
            'code' => $status,
            'msg' => $message,
            'data' => $data,
        ], $status);
    }
}
