<?php

declare(strict_types=1);

namespace App\Domain\Payments\Services;

use App\Domain\Payments\Contracts\PaymentProvider;
use Illuminate\Contracts\Container\Container;

/** Registry of the PSP adapters enabled in config (ticketos.payments.providers). */
final class PaymentProviders
{
    public function __construct(private readonly Container $container) {}

    public function has(string $key): bool
    {
        return array_key_exists($key, (array) config('ticketos.payments.providers'));
    }

    public function get(string $key): PaymentProvider
    {
        $class = config('ticketos.payments.providers.'.$key);
        if (! is_string($class)) {
            throw new \InvalidArgumentException('Unknown payment provider '.$key);
        }

        /** @var PaymentProvider */
        return $this->container->make($class);
    }
}
