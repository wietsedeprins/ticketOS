<?php

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

/*
| Laravel Sanctum (ADR-0004).
|
| - Web apps (storefront, organizer, platform) use stateful cookie sessions
|   with CSRF protection. Only the origins below receive session auth.
| - Mobile clients use short-lived personal access tokens plus rotating
|   refresh tokens (App\Domain\Identity\Tokens). Every token gets an explicit
|   expires_at, so the global expiration stays null here.
| - Partner integrations do NOT use Sanctum: they use api_credentials.
*/
return [
    'stateful' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'SANCTUM_STATEFUL_DOMAINS',
        'localhost,localhost:8080,localhost:5173,localhost:5174,localhost:5175,127.0.0.1,127.0.0.1:8080',
    ))))),

    'guard' => ['web'],

    'expiration' => null,

    // A recognisable prefix lets secret scanners detect leaked tokens.
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'tkos_pat_'),

    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],
];
