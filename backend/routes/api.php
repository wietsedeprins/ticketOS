<?php

use Illuminate\Support\Facades\Route;

/*
| Versioned REST API. Every major version lives in its own route file under
| routes/api/ and is mounted under /api/<version>. Breaking changes require
| a new major version (docs/TICKETOS_API.md §11).
*/

Route::prefix('v1')
    ->name('api.v1.')
    ->group(base_path('routes/api/v1.php'));

// Unknown /api/* paths and methods are rendered as JSON 404/405 errors by
// App\Exceptions\ApiExceptionRenderer.
