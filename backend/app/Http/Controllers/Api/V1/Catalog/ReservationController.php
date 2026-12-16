<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Events\Models\Event;
use App\Domain\Inventory\Data\ReservationActor;
use App\Domain\Inventory\Data\ReservationRequest;
use App\Domain\Inventory\Models\Reservation;
use App\Domain\Inventory\Services\ReservationService;
use App\Domain\Ticketing\Enums\SalesChannelType;
use App\Domain\Ticketing\Services\SalesChannelService;
use App\Exceptions\ApiException;
use App\Http\Requests\Catalog\CreateReservationRequest;
use App\Http\Resources\ReservationResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Temporary holds on the shared inventory. Every channel (partner API,
 * box office, later the storefronts) goes through ReservationService.
 */
final class ReservationController extends CatalogController
{
    public const IDEMPOTENCY_HEADER = 'Idempotency-Key';

    public const REPLAY_HEADER = 'Idempotent-Replayed';

    private const KEY_PATTERN = '/^[A-Za-z0-9_\-:.]{8,128}$/';

    public function __construct(
        private readonly ReservationService $reservations,
        private readonly SalesChannelService $channels,
    ) {}

    public function store(CreateReservationRequest $request): JsonResponse
    {
        $key = $this->idempotencyKey($request);

        // Tenant-scoped lookup: an event of another organization is a 404.
        $event = Event::query()->where('public_id', (string) $request->validated('event_id'))->firstOrFail();
        Gate::authorize('sell', $event);

        $context = $this->context();
        // API keys sell through the partner API channel; members (box office) through POS.
        $allowedTypes = $context->credential() !== null ? [SalesChannelType::PartnerApi] : [SalesChannelType::Pos];
        $channel = $this->channels->resolveForActor((int) $context->organizationId(), $allowedTypes, $request->validated('sales_channel'));

        $result = $this->reservations->reserve(new ReservationRequest(
            event: $event,
            channel: $channel,
            items: $request->items(),
            actor: ReservationActor::fromContext($context),
            idempotencyKey: $key,
            promotionCode: $request->validated('promotion_code'),
            accessCode: $request->validated('access_code'),
        ));

        return $this->respond($request, $result->reservation, $result->replayed ? 200 : 201)
            ->header(self::REPLAY_HEADER, $result->replayed ? 'true' : 'false');
    }

    public function show(Request $request, Reservation $reservation): JsonResponse
    {
        Gate::authorize('view', $reservation);

        return $this->respond($request, $this->reservations->expireIfDue($reservation));
    }

    /** Gives the held inventory back before expiry. */
    public function destroy(Request $request, Reservation $reservation): JsonResponse
    {
        Gate::authorize('release', $reservation);

        return $this->respond($request, $this->reservations->release($reservation));
    }

    private function idempotencyKey(Request $request): string
    {
        $key = $request->header(self::IDEMPOTENCY_HEADER);

        if (! is_string($key) || $key === '') {
            throw new ApiException('idempotency_key_required', __('inventory.idempotency_key_required'), 400);
        }
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new ApiException('idempotency_key_invalid', __('inventory.idempotency_key_invalid'), 400);
        }

        return $key;
    }

    private function respond(Request $request, Reservation $reservation, int $status = 200): JsonResponse
    {
        $reservation->load(['event', 'salesChannel', 'promotion', 'items.ticketType']);

        return ApiResponse::success(ReservationResource::make($reservation)->resolve($request), $status)
            ->header('Cache-Control', 'no-store');
    }
}
