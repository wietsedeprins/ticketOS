<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\ApiSecurityHeaders;
use App\Http\Middleware\AssignCorrelationId;
use App\Http\Middleware\SetLocaleFromRequest;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Global (not only the api group) so that responses for unmatched
        // routes and early errors also get a correlation ID, a negotiated
        // locale and the API security headers.
        $middleware->prepend([
            AssignCorrelationId::class,
            SetLocaleFromRequest::class,
            ApiSecurityHeaders::class,
        ]);

        // PHP-FPM is only reachable through our own Nginx, so its forwarded
        // headers are trusted. Revisit when a load balancer is added (ADR).
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => ApiExceptionRenderer::shouldRender($request),
        );

        $exceptions->render(
            fn (Throwable $e, Request $request) => (new ApiExceptionRenderer)->render($e, $request),
        );
    })->create();
