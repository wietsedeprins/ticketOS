<?php

use App\Exceptions\ApiException;
use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\ApiSecurityHeaders;
use App\Http\Middleware\AssignCorrelationId;
use App\Http\Middleware\AuditSupportRequests;
use App\Http\Middleware\AuthenticateUserOrApiKey;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RejectApiCredentialsWithoutScope;
use App\Http\Middleware\RequireApiScope;
use App\Http\Middleware\RequirePlatformPermission;
use App\Http\Middleware\ResetTenantContext;
use App\Http\Middleware\ResolveTenantContext;
use App\Http\Middleware\SetLocaleFromRequest;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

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
            ResetTenantContext::class,
            AssignCorrelationId::class,
            SetLocaleFromRequest::class,
            ApiSecurityHeaders::class,
        ]);

        // PHP-FPM is only reachable through our own Nginx, so its forwarded
        // headers are trusted. Revisit when a load balancer is added (ADR).
        $middleware->trustProxies(at: '*');

        // First-party SPAs (storefront, organizer, platform) authenticate
        // with Sanctum session cookies + CSRF (ADR-0004).
        $middleware->statefulApi();

        $middleware->alias([
            'auth.any' => AuthenticateUserOrApiKey::class,
            'active' => EnsureUserIsActive::class,
            'tenant' => ResolveTenantContext::class,
            'scope' => RequireApiScope::class,
            'scope.default-deny' => RejectApiCredentialsWithoutScope::class,
            'platform' => RequirePlatformPermission::class,
            'support.audit' => AuditSupportRequests::class,
        ]);

        // The tenant context must exist before route-model binding, so that
        // nested models ({membership}, {credential}, ...) are resolved with
        // the tenant global scope active: another tenant's record is a 404.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureUserIsActive::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenantContext::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Expected client errors (4xx) are part of normal operation; only
        // server-side failures are reported. Security-relevant denials are
        // recorded in the audit log instead.
        $exceptions->dontReportWhen(
            fn (Throwable $e) => $e instanceof ApiException && $e->status < 500,
        );

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => ApiExceptionRenderer::shouldRender($request),
        );

        $exceptions->render(
            fn (Throwable $e, Request $request) => (new ApiExceptionRenderer)->render($e, $request),
        );
    })->create();
