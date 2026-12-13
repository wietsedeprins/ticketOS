<?php

use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

/*
| /api/v1 routes. Keep openapi/v1.yaml in sync: tests/Feature/Api/
| OpenApiContractTest fails when a route is missing from the contract.
*/

// Probes are unauthenticated and not rate limited per user, but limited per
// IP by the "health" limiter to avoid abuse.
Route::middleware('throttle:health')->group(function (): void {
    Route::get('health', [HealthController::class, 'live'])->name('health.live');
    Route::get('health/ready', [HealthController::class, 'ready'])->name('health.ready');
});

Route::middleware('throttle:api')->group(function (): void {
    // Business endpoints are added here from Sprint 1 onwards.
});
