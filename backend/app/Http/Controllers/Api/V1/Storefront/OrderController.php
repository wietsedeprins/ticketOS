<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Services\OrderPayments;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Services\TicketPdfRenderer;
use App\Http\Resources\Storefront\StorefrontOrderResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The buyer's order page, payment retry and ticket download. */
final class OrderController extends StorefrontController
{
    public function __construct(private readonly OrderPayments $payments) {}

    /**
     * Status poll after the PSP redirect. The redirect itself proves nothing;
     * this asks the provider (rate-limited per payment) before answering.
     */
    public function show(Request $request, Order $order): JsonResponse
    {
        $this->authorizeOrder($request, $order);
        if ($order->status === OrderStatus::PendingPayment) {
            $this->payments->syncForPoll($order);
        }

        return $this->respond($request, $order->refresh());
    }

    /** A new payment attempt after failure/cancel, or the one in progress. */
    public function pay(Request $request, Order $order): JsonResponse
    {
        $this->authorizeOrder($request, $order);
        $this->payments->start($order);

        return $this->respond($request, $order->refresh(), 201);
    }

    /** Signed, time-limited link (order page, confirmation e-mail). */
    public function ticketsPdf(Order $order, TicketPdfRenderer $renderer): Response
    {
        if (! $order->tickets()->withoutGlobalScope('tenant')->where('status', TicketStatus::Active)->exists()) {
            throw $this->notFound();
        }

        return response($renderer->render($order, $order->locale), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="tickets-'.$order->order_number.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function respond(Request $request, Order $order, int $status = 200): JsonResponse
    {
        $order->load(['event', 'items', 'payments', 'tickets.ticketType']);

        return ApiResponse::success(StorefrontOrderResource::make($order)->resolve($request), $status)->header('Cache-Control', 'no-store');
    }
}
