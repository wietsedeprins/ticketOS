<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\ApiCredentials\Services\ApiCredentialService;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates either an organization API credential (X-API-Key header)
 * or a user (Sanctum session cookie or bearer token). When an X-API-Key
 * header is present it is authoritative: an invalid key is rejected even if
 * a user session also exists, so the two can never be mixed.
 *
 * Implements AuthenticatesRequests so the middleware priority list runs it
 * before throttling and tenant resolution.
 */
final class AuthenticateUserOrApiKey implements AuthenticatesRequests
{
    public const CREDENTIAL_ATTRIBUTE = 'ticketos.api_credential';

    public function __construct(
        private readonly ApiCredentialService $credentials,
        private readonly AuthFactory $auth,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('X-API-Key');

        if (is_string($key) && $key !== '') {
            $credential = $this->credentials->authenticate($key);

            if ($credential === null) {
                throw new ApiException('invalid_api_key', __('api_credentials.invalid'), 401);
            }

            $request->attributes->set(self::CREDENTIAL_ATTRIBUTE, $credential);

            return $next($request);
        }

        $user = $this->auth->guard('sanctum')->user();

        if ($user === null) {
            throw new AuthenticationException;
        }

        $this->auth->shouldUse('sanctum');

        return $next($request);
    }
}
