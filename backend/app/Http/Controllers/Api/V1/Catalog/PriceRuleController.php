<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Events\Models\Event;
use App\Domain\Ticketing\Models\TicketPriceRule;
use App\Domain\Ticketing\Models\TicketType;
use App\Domain\Ticketing\Services\PriceRuleService;
use App\Http\Requests\Catalog\PriceRuleRequest;
use App\Http\Resources\PriceRuleResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Time-phased prices (early bird, regular, late). No DELETE: a rule that
 * priced reservations stays as history; deactivate it via status.
 */
final class PriceRuleController extends CatalogController
{
    public function __construct(private readonly PriceRuleService $rules) {}

    public function index(Request $request, Event $event, TicketType $ticketType): JsonResponse
    {
        Gate::authorize('view', $event);

        $rules = $ticketType->priceRules()->orderByDesc('priority')->orderBy('id')->get();

        return ApiResponse::success(PriceRuleResource::collection($rules)->resolve($request));
    }

    public function store(PriceRuleRequest $request, Event $event, TicketType $ticketType): JsonResponse
    {
        Gate::authorize('manage', $event);

        $rule = $this->rules->create($this->context(), $ticketType, $request->payload());

        return ApiResponse::success(PriceRuleResource::make($rule)->resolve($request), 201);
    }

    public function update(PriceRuleRequest $request, Event $event, TicketType $ticketType, TicketPriceRule $priceRule): JsonResponse
    {
        Gate::authorize('manage', $event);

        return ApiResponse::success(PriceRuleResource::make($this->rules->update($this->context(), $priceRule, $request->payload()))->resolve($request));
    }
}
