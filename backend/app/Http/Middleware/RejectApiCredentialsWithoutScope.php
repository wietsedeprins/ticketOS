<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\ApiCredentials\Models\ApiCredential;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Default-deny for API credentials on tenant routes: a request
 * authenticated by API key is refused unless the route declares the scope
 * it needs (scope:...). New routes are therefore closed to integrations
 * until someone consciously opens them.
 */
final class RejectApiCredentialsWithoutScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $credential = $request->attributes->get(AuthenticateUserOrApiKey::CREDENTIAL_ATTRIBUTE);

        if ($credential instanceof ApiCredential) {
            $declaresScope = collect($request->route()?->gatherMiddleware() ?? [])
                ->contains(static fn ($m): bool => is_string($m) && Str::startsWith($m, 'scope:'));

            if (! $declaresScope) {
                throw new ApiException('insufficient_scope', __('api_credentials.insufficient_scope'), 403);
            }
        }

        return $next($request);
    }
}
