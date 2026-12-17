<?php

declare(strict_types=1);

namespace App\Domain\Orders\Services;

use App\Exceptions\ApiException;

final class OrderErrors
{
    public static function idempotencyConflict(): ApiException
    {
        return new ApiException('idempotency_key_conflict', __('orders.errors.idempotency_conflict'), 409);
    }

    public static function checkoutExpired(): ApiException
    {
        return new ApiException('checkout_expired', __('orders.errors.checkout_expired'), 409);
    }

    public static function freeOrdersDisabled(): ApiException
    {
        return new ApiException('free_orders_disabled', __('orders.errors.free_orders_disabled'), 409);
    }

    public static function currencyNotSupported(): ApiException
    {
        return new ApiException('currency_not_supported', __('orders.errors.currency_not_supported'), 409);
    }
}
