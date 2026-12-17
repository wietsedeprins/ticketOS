<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderAccessTokens;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Base for the public storefront endpoints. No authentication and no tenant
 * context: an order is only reachable with its access token, which is
 * compared in constant time; a wrong token and an unknown order look the
 * same (404).
 */
abstract class StorefrontController extends Controller
{
    public const ORDER_TOKEN_HEADER = 'X-Order-Token';

    protected function authorizeOrder(Request $request, Order $order): void
    {
        $token = $request->header(self::ORDER_TOKEN_HEADER);
        if (! app(OrderAccessTokens::class)->matches($order, is_string($token) ? $token : null)) {
            throw new ApiException('order_not_found', __('storefront.order_access_denied'), 404);
        }
    }

    protected function notFound(): ApiException
    {
        return new ApiException('not_found', __('storefront.not_found'), 404);
    }
}
