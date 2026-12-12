<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Selects the response language from Accept-Language, restricted to the
 * configured supported locales (NL/FR/EN at launch).
 */
final class SetLocaleFromRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $supported */
        $supported = config('app.supported_locales', ['en']);

        $preferred = $request->getPreferredLanguage($supported);

        if (is_string($preferred) && in_array($preferred, $supported, true)) {
            app()->setLocale($preferred);
        }

        $response = $next($request);
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }
}
