<?php

declare(strict_types=1);

namespace App\Domain\Payments\Contracts;

use App\Domain\Payments\Data\CreatePaymentRequest;
use App\Domain\Payments\Data\ProviderPayment;
use App\Domain\Payments\Data\ProviderRefund;
use App\Domain\Payments\Data\WebhookNotification;
use App\Domain\Payments\Exceptions\InvalidWebhook;
use App\Domain\Payments\Exceptions\ProviderUnavailable;
use App\Domain\Payments\Models\PaymentAccount;

/**
 * PSP adapter boundary (Architecture §7, CLAUDE.md §7). Business logic only
 * talks to this interface, never to a provider SDK.
 *
 * Network calls happen outside database transactions. Every method that
 * reaches the provider may throw ProviderUnavailable (timeout, 5xx), which
 * callers treat as "status unknown": they retry or ask the provider later,
 * they never assume success or failure.
 */
interface PaymentProvider
{
    public function key(): string;

    /** @throws ProviderUnavailable */
    public function createPayment(PaymentAccount $account, CreatePaymentRequest $request): ProviderPayment;

    /** The provider's authoritative state. @throws ProviderUnavailable */
    public function retrievePayment(PaymentAccount $account, string $paymentRef): ProviderPayment;

    /** Cancel an unpaid payment where the provider allows it. @throws ProviderUnavailable */
    public function cancelPayment(PaymentAccount $account, string $paymentRef): ProviderPayment;

    /**
     * Idempotent per merchantReference: asking twice for the same refund
     * returns the existing one.
     *
     * @throws ProviderUnavailable
     */
    public function createRefund(PaymentAccount $account, string $paymentRef, int $amountMinor, string $currency, string $merchantReference): ProviderRefund;

    /** @throws ProviderUnavailable */
    public function retrieveRefund(PaymentAccount $account, string $paymentRef, string $refundRef): ProviderRefund;

    /**
     * The merchant account a webhook claims to be for, read from the
     * unverified body only to find the secret to verify it with.
     */
    public function webhookAccountRef(string $rawBody): ?string;

    /**
     * Verify authenticity (signature, timestamp window) and parse.
     *
     * @param  array<string, string>  $headers  lower-cased header names
     *
     * @throws InvalidWebhook
     */
    public function verifyWebhook(PaymentAccount $account, string $rawBody, array $headers): WebhookNotification;
}
