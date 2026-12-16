<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Marketing\Models\Promotion;
use App\Domain\Marketing\Services\PromotionService;
use App\Http\Requests\Catalog\PromotionRequest;
use App\Http\Resources\PromotionResource;
use App\Http\Responses\ApiResponse;
use App\Http\Support\CursorPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class PromotionController extends CatalogController
{
    public function __construct(private readonly PromotionService $promotions) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Promotion::class);

        $page = CursorPage::paginate(Promotion::query()->with(['event', 'ticketTypes'])->orderByDesc('id'), $request);

        return ApiResponse::success(PromotionResource::collection($page->items())->resolve($request), meta: CursorPage::meta($page));
    }

    public function store(PromotionRequest $request): JsonResponse
    {
        Gate::authorize('create', Promotion::class);

        /** @var list<string> $ticketTypeIds */
        $ticketTypeIds = $request->validated('ticket_type_ids') ?? [];

        $promotion = $this->promotions->create(
            $this->context(),
            $request->payload(),
            $this->eventFromInput($request->validated('event_id')),
            $ticketTypeIds,
        );

        return $this->respond($request, $promotion, 201);
    }

    public function show(Request $request, Promotion $promotion): JsonResponse
    {
        Gate::authorize('view', $promotion);

        return $this->respond($request, $promotion);
    }

    public function update(PromotionRequest $request, Promotion $promotion): JsonResponse
    {
        Gate::authorize('update', $promotion);

        return $this->respond($request, $this->promotions->update($this->context(), $promotion, $request->payload()));
    }

    private function respond(Request $request, Promotion $promotion, int $status = 200): JsonResponse
    {
        $promotion->load(['event', 'ticketTypes']);

        return ApiResponse::success(PromotionResource::make($promotion)->resolve($request), $status);
    }
}
