<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Commerce;

use App\Domain\Authorization\Permission;
use App\Domain\Events\Models\Event;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderAdministration;
use App\Domain\Payments\Models\Refund;
use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\Catalog\CatalogController;
use App\Http\Requests\Commerce\RefundOrderRequest;
use App\Http\Resources\OrderDetailResource;
use App\Http\Resources\OrderResource;
use App\Http\Resources\RefundResource;
use App\Http\Responses\ApiResponse;
use App\Http\Support\CursorPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Organizer order management (orders are tenant-scoped by route binding). */
final class OrderController extends CatalogController
{
    public function __construct(private readonly OrderAdministration $orders) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Order::class);
        $validated = $request->validate([
            'status' => ['sometimes', Rule::enum(OrderStatus::class)],
            'event_id' => ['sometimes', 'string', 'size:26'],
        ]);

        $context = $this->context();
        $query = Order::query()->with(['event', 'customer', 'salesChannel'])->orderByDesc('id');
        if ($context->credential() === null && ! $context->allows(Permission::ORDERS_VIEW)) {
            $query->whereIn('event_id', $context->eventIdsGranting(Permission::ORDERS_VIEW));
        }
        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        if (isset($validated['event_id'])) {
            // Tenant-scoped subquery: another organization's event ID matches nothing.
            $query->whereIn('event_id', Event::query()->select('id')->where('public_id', $validated['event_id']));
        }

        $page = CursorPage::paginate($query, $request);

        return ApiResponse::success(OrderResource::collection($page->items())->resolve($request), meta: CursorPage::meta($page));
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        return $this->detail($request, $order);
    }

    public function refund(RefundOrderRequest $request, Order $order): JsonResponse
    {
        Gate::authorize('manage', $order);
        /** @var list<string>|null $ticketIds */
        $ticketIds = $request->validated('ticket_ids');
        $amount = $request->validated('amount_minor');

        $result = $this->orders->refund($this->context(), $order, $this->idempotencyKey($request), $ticketIds, $amount === null ? null : (int) $amount, $request->validated('reason'));

        return ApiResponse::success(RefundResource::make($result['refund'])->resolve($request), $result['replayed'] ? 200 : 201)
            ->header('Idempotent-Replayed', $result['replayed'] ? 'true' : 'false');
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('manage', $order);
        $validated = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:200']]);

        return $this->detail($request, $this->orders->cancel($this->context(), $order, $validated['reason'] ?? null));
    }

    public function resend(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('manage', $order);
        $this->orders->resendConfirmation($this->context(), $order);

        return ApiResponse::success(['queued' => true], 202);
    }

    public function retryRefund(Request $request, Refund $refund): JsonResponse
    {
        Gate::authorize('retry', $refund);

        return ApiResponse::success(RefundResource::make($this->orders->retryRefund($this->context(), $refund))->resolve($request));
    }

    private function detail(Request $request, Order $order): JsonResponse
    {
        $order->load(['event', 'customer', 'salesChannel', 'items', 'payments', 'refunds.tickets', 'tickets.ticketType', 'history']);

        return ApiResponse::success(OrderDetailResource::make($order)->resolve($request))->header('Cache-Control', 'no-store');
    }

    private function idempotencyKey(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || $key === '') {
            throw new ApiException('idempotency_key_required', __('inventory.idempotency_key_required'), 400);
        }
        if (preg_match('/^[A-Za-z0-9_\-.]{8,100}$/', $key) !== 1) {
            throw new ApiException('idempotency_key_invalid', __('inventory.idempotency_key_invalid'), 400);
        }

        return 'org:'.$key;
    }
}
