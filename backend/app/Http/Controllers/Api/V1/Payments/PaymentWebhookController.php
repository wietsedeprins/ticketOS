<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payments;

use App\Domain\Payments\Services\PaymentProviders;
use App\Domain\Payments\Services\WebhookIngestor;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PSP webhook endpoint. Public by necessity, but no business action happens
 * on the strength of the request: it is authenticated by its signature and
 * only triggers a server-side status fetch from the provider (CLAUDE.md §20).
 */
final class PaymentWebhookController extends Controller
{
    private const MAX_BODY_BYTES = 65536;

    public function __construct(
        private readonly PaymentProviders $providers,
        private readonly WebhookIngestor $ingestor,
    ) {}

    public function store(Request $request, string $provider): JsonResponse
    {
        if (! $this->providers->has($provider)) {
            throw new ApiException('not_found', __('storefront.not_found'), 404);
        }

        $body = $request->getContent();
        if (strlen($body) > self::MAX_BODY_BYTES) {
            throw new ApiException('payload_too_large', 'Payload too large.', 413);
        }

        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $headers[strtolower((string) $name)] = (string) ($values[0] ?? '');
        }

        $result = $this->ingestor->ingest($provider, $body, $headers);
        if ($result === WebhookIngestor::REJECTED) {
            throw new ApiException('webhook_signature_invalid', 'Invalid webhook signature.', 401);
        }

        return ApiResponse::success(['received' => true, 'duplicate' => $result === WebhookIngestor::DUPLICATE]);
    }
}
