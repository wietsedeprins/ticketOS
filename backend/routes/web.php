<?php

use Illuminate\Support\Facades\Route;

// The backend serves the JSON API only; web frontends live in apps/.
Route::get('/', fn () => response()->json([
    'service' => 'ticketos-api',
    'api' => url('/api/v1'),
    'health' => url('/api/v1/health'),
]));
