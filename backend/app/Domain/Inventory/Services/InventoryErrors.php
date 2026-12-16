<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Exceptions\ApiException;

/**
 * Client-facing errors of the inventory and reservation engine. Codes are
 * stable API contract (docs/TICKETOS_API.md §4); messages are translated.
 */
final class InventoryErrors
{
    /**
     * @param  list<array{ticket_type_id: string, requested: int, available: int}>  $shortages
     */
    public static function unavailable(array $shortages): ApiException
    {
        return new ApiException('inventory_unavailable', __('inventory.unavailable'), 409, ['items' => $shortages]);
    }

    public static function organizationNotActive(): ApiException
    {
        return new ApiException('organization_not_active', __('inventory.organization_not_active'), 409);
    }

    public static function eventNotOnSale(string $status): ApiException
    {
        return new ApiException('event_not_on_sale', __('inventory.event_not_on_sale'), 409, ['status' => $status]);
    }

    public static function salesWindowClosed(?string $ticketTypeId = null): ApiException
    {
        return new ApiException('sales_window_closed', __('inventory.sales_window_closed'), 409, $ticketTypeId === null ? [] : ['ticket_type_id' => $ticketTypeId]);
    }

    public static function channelInactive(): ApiException
    {
        return new ApiException('sales_channel_inactive', __('inventory.sales_channel_inactive'), 409);
    }

    public static function channelNotAllowed(): ApiException
    {
        return new ApiException('sales_channel_not_allowed', __('inventory.sales_channel_not_allowed'), 403);
    }

    /** Also used for hidden ticket types without a valid access code: no enumeration. */
    public static function ticketTypeUnavailable(string $ticketTypeId): ApiException
    {
        return new ApiException('ticket_type_unavailable', __('inventory.ticket_type_unavailable'), 422, ['ticket_type_id' => $ticketTypeId]);
    }

    public static function ticketTypeNotOnSale(string $ticketTypeId): ApiException
    {
        return new ApiException('ticket_type_not_on_sale', __('inventory.ticket_type_not_on_sale'), 409, ['ticket_type_id' => $ticketTypeId]);
    }

    public static function notInChannel(string $ticketTypeId): ApiException
    {
        return new ApiException('ticket_type_not_in_channel', __('inventory.ticket_type_not_in_channel'), 422, ['ticket_type_id' => $ticketTypeId]);
    }

    public static function belowMinimum(string $ticketTypeId, int $minimum): ApiException
    {
        return new ApiException('quantity_below_minimum', __('inventory.quantity_below_minimum', ['min' => $minimum]), 422, ['ticket_type_id' => $ticketTypeId, 'min' => $minimum]);
    }

    public static function aboveMaximum(string $ticketTypeId, int $maximum): ApiException
    {
        return new ApiException('quantity_above_maximum', __('inventory.quantity_above_maximum', ['max' => $maximum]), 422, ['ticket_type_id' => $ticketTypeId, 'max' => $maximum]);
    }

    public static function orderLimitExceeded(int $maximum): ApiException
    {
        return new ApiException('order_limit_exceeded', __('inventory.order_limit_exceeded', ['max' => $maximum]), 422, ['max' => $maximum]);
    }

    public static function promotionInvalid(): ApiException
    {
        return new ApiException('promotion_invalid', __('inventory.promotion_invalid'), 422);
    }

    public static function promotionExhausted(): ApiException
    {
        return new ApiException('promotion_exhausted', __('inventory.promotion_exhausted'), 409);
    }

    public static function idempotencyConflict(): ApiException
    {
        return new ApiException('idempotency_key_conflict', __('inventory.idempotency_key_conflict'), 409);
    }

    public static function reservationNotActive(string $status): ApiException
    {
        return new ApiException('reservation_not_active', __('inventory.reservation_not_active'), 409, ['status' => $status]);
    }

    public static function capacityBelowAllocated(int $allocated): ApiException
    {
        return new ApiException('capacity_below_allocated', __('inventory.capacity_below_allocated', ['allocated' => $allocated]), 409, ['allocated' => $allocated]);
    }

    public static function eventCapacityExceeded(int $capacity): ApiException
    {
        return new ApiException('event_capacity_exceeded', __('inventory.event_capacity_exceeded', ['capacity' => $capacity]), 409, ['capacity' => $capacity]);
    }
}
