<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Tenancy\TenantContext;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guarantees a fresh TenantContext per request. PHP-FPM already starts
 * every request in a new process, but long-running runtimes (Octane) and
 * the test client reuse the application: a tenant context must never leak
 * from one request into the next.
 */
final class ResetTenantContext
{
    public function __construct(private readonly Application $app) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->app->forgetInstance(TenantContext::class);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->app->forgetInstance(TenantContext::class);
    }
}
