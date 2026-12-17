<?php

declare(strict_types=1);

namespace App\Domain\Payments\Sandbox;

use App\Domain\Payments\Contracts\PaymentProvider;
use App\Domain\Payments\Data\CreatePaymentRequest;
use App\Domain\Payments\Data\ProviderPayment;
use App\Domain\Payments\Data\ProviderRefund;
use App\Domain\Payments\Data\WebhookNotification;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Enums\RefundStatus;
use App\Domain\Payments\Exceptions\InvalidWebhook;
use App\Domain\Payments\Exceptions\ProviderRejected;
use App\Domain\Payments\Models\PaymentAccount;

/**
 * PaymentProvider adapter for the sandbox PSP. A real PSP adapter (e.g.
 * Mollie, once approved) implements the same interface over HTTP.
 */
final class SandboxProvider implements PaymentProvider
{
    public function __construct(
        private readonly SandboxPsp $psp,
        private readonly SandboxWebhookSigner $signer,
    ) {}

    public function key(): string
    {
        return 'sandbox';
    }

    public function createPayment(PaymentAccount $account, CreatePaymentRequest $request): ProviderPayment
    {
        return $this->map($this->psp->createPayment($account->provider_account_ref, $request));
    }

    public function retrievePayment(PaymentAccount $account, string $paymentRef): ProviderPayment
    {
        return $this->map($this->owned($account, $paymentRef));
    }

    public function cancelPayment(PaymentAccount $account, string $paymentRef): ProviderPayment
    {
        $this->owned($account, $paymentRef);

        return $this->map($this->psp->cancel($paymentRef));
    }

    public function createRefund(PaymentAccount $account, string $paymentRef, int $amountMinor, string $currency, string $merchantReference): ProviderRefund
    {
        $this->owned($account, $paymentRef);

        return $this->mapRefund($this->psp->createRefund($paymentRef, $amountMinor, $merchantReference));
    }

    public function retrieveRefund(PaymentAccount $account, string $paymentRef, string $refundRef): ProviderRefund
    {
        $this->owned($account, $paymentRef);

        return $this->mapRefund($this->psp->findRefund($refundRef));
    }

    public function webhookAccountRef(string $rawBody): ?string
    {
        $data = json_decode($rawBody, true);

        return is_array($data) && is_string($data['account'] ?? null) ? $data['account'] : null;
    }

    public function verifyWebhook(PaymentAccount $account, string $rawBody, array $headers): WebhookNotification
    {
        $header = $headers[SandboxWebhookSigner::HEADER] ?? '';
        if (preg_match('/^t=(\d{1,12}),v1=([0-9a-f]{64})$/', $header, $m) !== 1) {
            throw new InvalidWebhook('signature_missing');
        }
        if (abs(time() - (int) $m[1]) > (int) config('ticketos.payments.webhook_tolerance_seconds')) {
            throw new InvalidWebhook('timestamp_outside_tolerance');
        }
        $expected = hash_hmac('sha256', $m[1].'.'.$rawBody, $account->webhook_secret);
        if (! hash_equals($expected, $m[2])) {
            throw new InvalidWebhook('signature_mismatch');
        }

        $data = json_decode($rawBody, true);
        if (! is_array($data) || ! is_string($data['id'] ?? null) || ! is_string($data['resource'] ?? null)
            || ! in_array($data['type'] ?? null, ['payment.updated', 'refund.updated'], true)) {
            throw new InvalidWebhook('payload_invalid');
        }

        $isRefund = $data['type'] === 'refund.updated';
        if ($isRefund && ! is_string($data['payment'] ?? null)) {
            throw new InvalidWebhook('payload_invalid');
        }

        return new WebhookNotification(
            mb_substr($data['id'], 0, 100),
            $isRefund ? WebhookNotification::REFUND : WebhookNotification::PAYMENT,
            mb_substr($data['resource'], 0, 100),
            $isRefund ? mb_substr($data['payment'], 0, 100) : null,
        );
    }

    private function owned(PaymentAccount $account, string $paymentRef): SandboxPayment
    {
        $payment = $this->psp->find($paymentRef);
        if ($payment->account_ref !== $account->provider_account_ref) {
            throw new ProviderRejected('not_found');
        }

        return $payment;
    }

    private function map(SandboxPayment $payment): ProviderPayment
    {
        return new ProviderPayment(
            $payment->ref,
            PaymentStatus::from($payment->status),
            $payment->amount_minor,
            $payment->currency,
            $payment->merchant_reference,
            in_array($payment->status, ['open', 'pending'], true) ? $this->psp->checkoutUrl($payment) : null,
        );
    }

    private function mapRefund(SandboxRefund $refund): ProviderRefund
    {
        return new ProviderRefund(
            $refund->ref,
            $refund->payment_ref,
            match ($refund->status) {
                'refunded' => RefundStatus::Refunded,
                'failed' => RefundStatus::Failed,
                default => RefundStatus::Processing,
            },
            $refund->amount_minor,
            $refund->merchant_reference,
        );
    }
}
