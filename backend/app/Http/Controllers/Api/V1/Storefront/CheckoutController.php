<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Domain\Orders\Data\CheckoutRequest as CheckoutData;
use App\Domain\Orders\Data\CheckoutResult;
use App\Domain\Orders\Services\CheckoutService;
use App\Domain\Storefront\Services\StorefrontCatalog;
use App\Domain\Ticketing\Enums\SalesChannelType;
use App\Exceptions\ApiException;
use App\Http\Requests\Storefront\CheckoutRequest;
use App\Http\Resources\Storefront\StorefrontOrderResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /storefront/checkout. The buyer's Idempotency-Key (a UUID, so it
 * cannot be guessed) makes a retried checkout return the same order instead
 * of reserving and charging twice.
 */
final class CheckoutController extends StorefrontController
{
    private const UUID = '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/';

    public function __construct(
        private readonly CheckoutService $checkout,
        private readonly StorefrontCatalog $catalog,
    ) {}

    public function store(CheckoutRequest $request): JsonResponse
    {
        $key = $this->idempotencyKey($request);
        $organization = $this->catalog->activeOrganization((string) $request->validated('organization')) ?? throw $this->notFound();
        $event = $this->catalog->eventById($organization, (string) $request->validated('event_id')) ?? throw $this->notFound();
        $type = $request->validated('channel') === 'marketplace' ? SalesChannelType::Marketplace : SalesChannelType::OrganizerStore;
        $channel = $this->catalog->channel($organization->id, $type)
            ?? throw new ApiException('channel_unavailable', __('storefront.channel_unavailable'), 409);

        $result = $this->checkout->checkout(new CheckoutData(
            event: $event,
            channel: $channel,
            items: $request->items(),
            buyer: $request->buyer(),
            locale: (string) ($request->validated('locale') ?? app()->getLocale()),
            organizerMarketingOptIn: (bool) $request->validated('organizer_marketing_opt_in', false),
            idempotencyKey: strtolower($key),
            promotionCode: $request->validated('promotion_code'),
            accessCode: $request->validated('access_code'),
        ));

        return $this->respond($request, $result);
    }

    private function respond(Request $request, CheckoutResult $result): JsonResponse
    {
        $order = $result->order->load(['event', 'items', 'payments', 'tickets.ticketType']);

        return ApiResponse::success([
            'order' => StorefrontOrderResource::make($order)->resolve($request),
            // Shown once per checkout response; the client keeps it in
            // sessionStorage and sends it as X-Order-Token.
            'access_token' => $result->accessToken,
            'payment_error' => $result->paymentError,
        ], $result->replayed ? 200 : 201)
            ->header('Idempotent-Replayed', $result->replayed ? 'true' : 'false')
            ->header('Cache-Control', 'no-store');
    }

    private function idempotencyKey(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || $key === '') {
            throw new ApiException('idempotency_key_required', __('inventory.idempotency_key_required'), 400);
        }
        if (preg_match(self::UUID, $key) !== 1) {
            throw new ApiException('idempotency_key_invalid', __('orders.errors.idempotency_key_not_uuid'), 400);
        }

        return $key;
    }
}
