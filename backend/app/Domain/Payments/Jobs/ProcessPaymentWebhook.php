<?php

declare(strict_types=1);

namespace App\Domain\Payments\Jobs;

use App\Domain\Payments\Data\WebhookNotification;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentAccount;
use App\Domain\Payments\Models\PaymentWebhookEvent;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Services\OrderPayments;
use App\Domain\Payments\Services\PaymentProviders;
use App\Domain\Payments\Services\RefundService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Processes one verified webhook event: fetches the referenced payment or
 * refund from the provider and applies that state. Retried with backoff;
 * processing is idempotent, so a retry after a partial failure is safe.
 */
final class ProcessPaymentWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;

    public function __construct(public readonly int $eventId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 30, 60, 300, 900, 1800, 3600];
    }

    public function handle(PaymentProviders $providers, OrderPayments $payments, RefundService $refunds): void
    {
        $event = PaymentWebhookEvent::query()->find($this->eventId);
        if ($event === null || ! $event->signature_valid || in_array($event->processing_status, [PaymentWebhookEvent::PROCESSED, PaymentWebhookEvent::IGNORED], true)) {
            return;
        }
        $event->forceFill(['attempts' => $event->attempts + 1])->save();

        try {
            $result = $this->process($event, $providers, $payments, $refunds);
        } catch (Throwable $e) {
            $event->forceFill(['processing_status' => PaymentWebhookEvent::FAILED, 'error_code' => mb_substr(class_basename($e), 0, 60)])->save();
            Log::warning('payment_webhook.failed', ['event' => $event->id, 'error' => class_basename($e)]);

            throw $e;
        }

        $event->forceFill(['processing_status' => $result, 'error_code' => $result === PaymentWebhookEvent::IGNORED ? 'unknown_resource' : null, 'processed_at' => Carbon::now()])->save();
    }

    private function process(PaymentWebhookEvent $event, PaymentProviders $providers, OrderPayments $payments, RefundService $refunds): string
    {
        /** @var PaymentAccount $account */
        $account = PaymentAccount::query()->findOrFail($event->payment_account_id);
        $provider = $providers->get($account->provider);
        $type = (string) ($event->payload_json['type'] ?? '');

        if ($type === WebhookNotification::PAYMENT) {
            $state = $provider->retrievePayment($account, (string) $event->resource_ref);
            $payment = $this->findPayment($account, $state->ref, $state->merchantReference);
            if ($payment === null) {
                return PaymentWebhookEvent::IGNORED;
            }
            $payments->apply($payment, $state);

            return PaymentWebhookEvent::PROCESSED;
        }

        if ($type === WebhookNotification::REFUND) {
            $paymentRef = (string) ($event->payload_json['payment'] ?? '');
            $state = $provider->retrieveRefund($account, $paymentRef, (string) $event->resource_ref);
            $payment = $this->findPayment($account, $state->paymentRef, null);
            $refund = $payment === null ? null : Refund::query()->withoutGlobalScope('tenant')->where('payment_id', $payment->id)
                ->where(static fn ($q) => $q->where('provider_refund_ref', $state->ref)->orWhere('public_id', $state->merchantReference))
                ->first();
            if ($refund === null) {
                return PaymentWebhookEvent::IGNORED;
            }
            $refunds->applyProviderRefund($refund, $state);

            return PaymentWebhookEvent::PROCESSED;
        }

        return PaymentWebhookEvent::IGNORED;
    }

    /**
     * By provider reference, or by our own ID echoed back as merchant
     * reference (covers a crash between provider create and our update).
     */
    private function findPayment(PaymentAccount $account, string $ref, ?string $merchantReference): ?Payment
    {
        return Payment::query()->withoutGlobalScope('tenant')
            ->where('payment_account_id', $account->id)
            ->where(static function ($q) use ($ref, $merchantReference): void {
                $q->where('provider_payment_ref', $ref);
                if ($merchantReference !== null) {
                    $q->orWhere(static fn ($q) => $q->whereNull('provider_payment_ref')->where('public_id', $merchantReference));
                }
            })
            ->first();
    }
}
