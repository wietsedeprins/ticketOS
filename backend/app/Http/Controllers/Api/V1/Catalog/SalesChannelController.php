<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Ticketing\Models\SalesChannel;
use App\Domain\Ticketing\Services\SalesChannelService;
use App\Http\Requests\Catalog\SalesChannelRequest;
use App\Http\Resources\SalesChannelResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Channels are labels on one shared inventory, never separate stock. */
final class SalesChannelController extends CatalogController
{
    public function __construct(private readonly SalesChannelService $channels) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SalesChannel::class);

        return ApiResponse::success(SalesChannelResource::collection(SalesChannel::query()->orderBy('id')->get())->resolve($request));
    }

    public function store(SalesChannelRequest $request): JsonResponse
    {
        Gate::authorize('create', SalesChannel::class);

        /** @var array{key: string, name: string, channel_type: string} $data */
        $data = $request->validated();

        return ApiResponse::success(SalesChannelResource::make($this->channels->create($this->context(), $data))->resolve($request), 201);
    }

    public function update(SalesChannelRequest $request, SalesChannel $salesChannel): JsonResponse
    {
        Gate::authorize('update', $salesChannel);

        /** @var array{name?: string, status?: string} $data */
        $data = $request->validated();

        return ApiResponse::success(SalesChannelResource::make($this->channels->update($this->context(), $salesChannel, $data))->resolve($request));
    }
}
