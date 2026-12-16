<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Events\Models\Event;
use App\Domain\Ticketing\Models\TicketType;
use App\Domain\Ticketing\Services\TicketTypeService;
use App\Http\Requests\Catalog\TicketTypeRequest;
use App\Http\Resources\TicketTypeResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Ticket types belong to an event and are authorized through it. */
final class TicketTypeController extends CatalogController
{
    private const RELATIONS = ['inventory', 'accessZones', 'salesChannels', 'localizations'];

    public function __construct(private readonly TicketTypeService $ticketTypes) {}

    public function index(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('view', $event);

        $types = $event->ticketTypes()->with(self::RELATIONS)->orderBy('sort_order')->orderBy('id')->get();

        return ApiResponse::success(TicketTypeResource::collection($types)->resolve($request));
    }

    public function store(TicketTypeRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('manage', $event);

        $ticketType = $this->ticketTypes->create(
            $this->context(),
            $event,
            $request->payload(),
            $request->channelKeys(),
            $request->zoneIds() ?? [],
            $request->translations() ?? [],
        );

        return $this->respond($request, $ticketType, 201);
    }

    public function show(Request $request, Event $event, TicketType $ticketType): JsonResponse
    {
        Gate::authorize('view', $event);

        return $this->respond($request, $ticketType);
    }

    public function update(TicketTypeRequest $request, Event $event, TicketType $ticketType): JsonResponse
    {
        Gate::authorize('manage', $event);

        $updated = $this->ticketTypes->update(
            $this->context(),
            $ticketType,
            $request->payload(),
            $request->exists('sales_channels') ? $request->channelKeys() : null,
            $request->exists('access_zone_ids') ? ($request->zoneIds() ?? []) : null,
            $request->translations(),
        );

        return $this->respond($request, $updated);
    }

    private function respond(Request $request, TicketType $ticketType, int $status = 200): JsonResponse
    {
        $ticketType->load(self::RELATIONS);

        return ApiResponse::success(TicketTypeResource::make($ticketType)->resolve($request), $status);
    }
}
