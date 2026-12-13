<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Infrastructure\Health\ReadinessProbe;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/**
 * Liveness and readiness probes. Responses intentionally contain no
 * hostnames, versions of dependencies, credentials or error messages.
 */
final class HealthController extends Controller
{
    public function live(): JsonResponse
    {
        return ApiResponse::success([
            'status' => 'ok',
            'service' => 'ticketos-api',
            'api_version' => 'v1',
            'time' => Carbon::now('UTC')->toIso8601ZuluString(),
        ]);
    }

    public function ready(ReadinessProbe $probe): JsonResponse
    {
        $report = $probe->run();

        return ApiResponse::success([
            'status' => $report->status(),
            'checks' => $report->checksToArray(),
            'time' => Carbon::now('UTC')->toIso8601ZuluString(),
        ], $report->isReady() ? 200 : 503);
    }
}
