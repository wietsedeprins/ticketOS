<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline headers for JSON API responses. Nginx sets equivalent headers
 * at the edge; keeping them here as well protects non-Nginx deployments.
 */
final class ApiSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->is('api/*')) {
            return $response;
        }

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        // API responses may contain tenant data; never let shared caches store them.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
