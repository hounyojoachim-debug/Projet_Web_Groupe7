<?php

namespace App\Http\Controllers\Api\Concerns;

use Illuminate\Http\JsonResponse;

trait RespondsWithJson
{
    /**
     * Return a standardized JSON success response matching the team API contract.
     */
    protected function successResponse(mixed $data, string $message, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    /**
     * Return a standardized JSON error response.
     */
    protected function errorResponse(string $message, int $status = 422): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'data' => null,
        ], $status);
    }
}
