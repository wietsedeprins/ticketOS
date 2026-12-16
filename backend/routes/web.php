<?php

use App\Http\Controllers\Web\SandboxCheckoutController;
use Illuminate\Support\Facades\Route;

// The backend serves the JSON API only; web frontends live in apps/.
Route::get('/', fn () => response()->json([
    'service' => 'ticketos-api',
    'api' => url('/api/v1'),
    'health' => url('/api/v1/health'),
]));

// Hosted checkout page of the built-in sandbox PSP (test environments only;
// the controller answers 404 when ticketos.payments.sandbox_enabled is off).
Route::middleware('throttle:storefront')->group(function (): void {
    Route::get('sandbox-psp/checkout/{ref}', [SandboxCheckoutController::class, 'show'])->name('sandbox-psp.checkout');
    Route::post('sandbox-psp/checkout/{ref}', [SandboxCheckoutController::class, 'complete'])->name('sandbox-psp.complete');
});
