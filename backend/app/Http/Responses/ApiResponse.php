<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Support\Correlation\CorrelationId;
use Illuminate\Http\JsonResponse;

/**
 * Builds the response envelopes defined in docs/TICKETOS_API.md §1.
 */
final class ApiResponse
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public static function success(mixed $data, int $status = 200, array $meta = []): JsonResponse
    {
        return new JsonResponse([
            'data' => $data,
            'meta' => array_merge($meta, ['correlation_id' => CorrelationId::current()]),
        ], $status);
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, string>  $headers
     */
    public static function error(
        string $code,
        string $message,
        int $status,
        array $details = [],
        array $headers = [],
    ): JsonResponse {
        return new JsonResponse([
            'error' => [
                'code' => $code,
                'message' => $message,
                // An empty object, not an empty list, keeps the schema stable.
                'details' => $details === [] ? new \stdClass : $details,
                'correlation_id' => CorrelationId::current(),
            ],
        ], $status, $headers);
    }
}
