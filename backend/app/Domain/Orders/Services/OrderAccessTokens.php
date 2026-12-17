<?php

declare(strict_types=1);

namespace App\Domain\Orders\Services;

use App\Domain\Orders\Models\Order;

/**
 * Bearer token that lets an anonymous buyer read their own order.
 *
 * Derived with HMAC from the application key and the order's public ID, so
 * an idempotent checkout replay can return the same token without storing
 * it; only its SHA-256 hash is stored (orders.access_token_hash). Never put
 * it in a query string: it travels in the X-Order-Token header, or in the
 * URL fragment of e-mail links, which browsers do not send to servers.
 */
final class OrderAccessTokens
{
    public function tokenFor(string $orderPublicId): string
    {
        $key = (string) config('app.key');

        return rtrim(strtr(base64_encode(hash_hmac('sha256', 'ticketos:order-access:'.$orderPublicId, $key, true)), '+/', '-_'), '=');
    }

    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function matches(Order $order, ?string $token): bool
    {
        return is_string($token) && $token !== '' && hash_equals($order->access_token_hash, $this->hash($token));
    }
}
