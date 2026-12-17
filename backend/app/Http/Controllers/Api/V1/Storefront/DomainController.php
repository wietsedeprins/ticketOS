<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Domain\Storefront\Services\DomainService;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Host routing for custom webshop domains (docs/DNS_TLS.md). Only verified
 * domains of active organizations resolve.
 */
final class DomainController extends StorefrontController
{
    public function __construct(private readonly DomainService $domains) {}

    /** Which webshop does this host serve? Used by the storefront app. */
    public function resolve(Request $request): JsonResponse
    {
        $validated = $request->validate(['host' => ['required', 'string', 'max:253']]);
        $organization = $this->domains->resolve($validated['host']) ?? throw $this->notFound();

        return ApiResponse::success(['organization' => $organization->slug])->header('Cache-Control', 'public, max-age=60');
    }

    /**
     * On-demand TLS "ask" endpoint for the edge proxy (e.g. Caddy): a
     * certificate is only requested for a verified domain, so nobody can
     * make the platform request certificates for arbitrary hosts.
     */
    public function tlsAllowed(Request $request): Response
    {
        $domain = $request->query('domain');

        return response('', is_string($domain) && $this->domains->resolve($domain) !== null ? 200 : 404);
    }
}
