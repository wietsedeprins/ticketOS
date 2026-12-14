<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\ApiCredentials\Models\ApiCredential;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routes reachable with an API credential declare the scope they need
 * ("scope:organization:read"). Routes without this middleware reject API
 * credentials altogether, so a credential can only do what a scope allows.
 * User requests pass through; they are authorized by permissions/policies.
 */
final class RequireApiScope
{
    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $credential = $request->attributes->get(AuthenticateUserOrApiKey::CREDENTIAL_ATTRIBUTE);

        if ($credential instanceof ApiCredential) {
            foreach ($scopes as $scope) {
                if (! $credential->hasScope($scope)) {
                    throw new ApiException('insufficient_scope', __('api_credentials.insufficient_scope'), 403, ['required_scope' => $scope]);
                }
            }
        }

        return $next($request);
    }
}
