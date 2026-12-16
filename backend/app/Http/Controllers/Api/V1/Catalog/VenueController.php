<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Events\Models\Venue;
use App\Domain\Events\Services\VenueService;
use App\Http\Requests\Catalog\VenueRequest;
use App\Http\Resources\VenueResource;
use App\Http\Responses\ApiResponse;
use App\Http\Support\CursorPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class VenueController extends CatalogController
{
    public function __construct(private readonly VenueService $venues) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Venue::class);

        $page = CursorPage::paginate(Venue::query()->orderBy('id'), $request);

        return ApiResponse::success(VenueResource::collection($page->items())->resolve($request), meta: CursorPage::meta($page));
    }

    public function store(VenueRequest $request): JsonResponse
    {
        Gate::authorize('create', Venue::class);

        $venue = $this->venues->create($this->context(), $request->payload());

        return ApiResponse::success(VenueResource::make($venue)->resolve($request), 201);
    }

    public function show(Request $request, Venue $venue): JsonResponse
    {
        Gate::authorize('view', $venue);

        return ApiResponse::success(VenueResource::make($venue)->resolve($request));
    }

    public function update(VenueRequest $request, Venue $venue): JsonResponse
    {
        Gate::authorize('update', $venue);

        return ApiResponse::success(VenueResource::make($this->venues->update($this->context(), $venue, $request->payload()))->resolve($request));
    }
}
