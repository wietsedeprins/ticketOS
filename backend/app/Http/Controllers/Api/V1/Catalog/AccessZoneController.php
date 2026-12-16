<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Events\Models\AccessZone;
use App\Domain\Events\Models\Event;
use App\Domain\Events\Services\AccessZoneService;
use App\Http\Requests\Catalog\AccessZoneRequest;
use App\Http\Resources\AccessZoneResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Access/scan zones belong to an event and are authorized through it. */
final class AccessZoneController extends CatalogController
{
    public function __construct(private readonly AccessZoneService $zones) {}

    public function index(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('view', $event);

        return ApiResponse::success(AccessZoneResource::collection($event->accessZones()->orderBy('id')->get())->resolve($request));
    }

    public function store(AccessZoneRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('manage', $event);

        $zone = $this->zones->create($this->context(), $event, $request->payload());

        return ApiResponse::success(AccessZoneResource::make($zone)->resolve($request), 201);
    }

    public function update(AccessZoneRequest $request, Event $event, AccessZone $accessZone): JsonResponse
    {
        Gate::authorize('manage', $event);

        return ApiResponse::success(AccessZoneResource::make($this->zones->update($this->context(), $accessZone, $request->payload()))->resolve($request));
    }
}
