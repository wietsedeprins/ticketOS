<?php

declare(strict_types=1);

namespace App\Domain\Payments\Services;

use App\Domain\Payments\Exceptions\InvalidWebhook;
use App\Domain\Payments\Jobs\ProcessPaymentWebhook;
use App\Domain\Payments\Models\PaymentAccount;
use App\Domain\Payments\Models\PaymentWebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Receives provider webhooks (ADR-0013 §5).
 *
 *  1. The signature is verified with the secret of the account the body
 *     names; anything unverifiable is stored as rejected (without its
 *     provider event ID, so a forged event can never block the real one)
 *     and answered 401.
 *  2. A verified event is stored once per provider event ID (unique index):
 *     a duplicate delivery is acknowledged without being processed again.
 *  3. Processing happens in a queued job that fetches the current state
 *     from the provider; the webhook body itself is never trusted.
 */
final class WebhookIngestor
{
    public const ACCEPTED = 'accepted';

    public const DUPLICATE = 'duplicate';

    public const REJECTED = 'rejected';

    public function __construct(private readonly PaymentProviders $providers) {}

    /**
     * @param  array<string, string>  $headers  lower-cased header names
     * @return self::ACCEPTED|self::DUPLICATE|self::REJECTED
     */
    public function ingest(string $providerKey, string $rawBody, array $headers): string
    {
        $provider = $this->providers->get($providerKey);
        $accountRef = $provider->webhookAccountRef($rawBody);
        $account = $accountRef === null ? null : PaymentAccount::query()->where('provider', $providerKey)->where('provider_account_ref', $accountRef)->first();

        if ($account === null) {
            return $this->reject($providerKey, null, $rawBody, 'unknown_account');
        }

        try {
            $notification = $provider->verifyWebhook($account, $rawBody, $headers);
        } catch (InvalidWebhook $e) {
            return $this->reject($providerKey, $account, $rawBody, $e->reason);
        }

        $event = new PaymentWebhookEvent;
        $event->forceFill([
            'provider' => $providerKey,
            'provider_event_id' => $notification->eventId,
            'claimed_event_id' => $notification->eventId,
            'payment_account_id' => $account->id,
            'resource_ref' => $notification->resourceRef,
            'signature_valid' => true,
            'payload_json' => [
                'type' => $notification->resourceType,
                'resource' => $notification->resourceRef,
                'payment' => $notification->paymentRef,
            ],
            'processing_status' => PaymentWebhookEvent::RECEIVED,
            'received_at' => Carbon::now(),
        ]);

        try {
            $event->save();
        } catch (UniqueConstraintViolationException) {
            return $this->duplicate($providerKey, $notification->eventId);
        }

        ProcessPaymentWebhook::dispatch($event->id);

        return self::ACCEPTED;
    }

    private function duplicate(string $providerKey, string $eventId): string
    {
        $existing = PaymentWebhookEvent::query()->where('provider', $providerKey)->where('provider_event_id', $eventId)->first();
        Log::info('payment_webhook.duplicate', ['provider' => $providerKey, 'event_id' => $eventId, 'status' => $existing?->processing_status]);

        // A redelivery of an event whose processing failed gets a new chance.
        if ($existing !== null && $existing->processing_status === PaymentWebhookEvent::FAILED) {
            ProcessPaymentWebhook::dispatch($existing->id);
        }

        return self::DUPLICATE;
    }

    private function reject(string $providerKey, ?PaymentAccount $account, string $rawBody, string $reason): string
    {
        $claimed = json_decode($rawBody, true);
        $claimedId = is_array($claimed) && is_string($claimed['id'] ?? null) ? mb_substr($claimed['id'], 0, 100) : null;

        $event = new PaymentWebhookEvent;
        $event->forceFill([
            'provider' => $providerKey,
            'provider_event_id' => null,
            'claimed_event_id' => $claimedId,
            'payment_account_id' => $account?->id,
            'signature_valid' => false,
            // Unverified content is not stored.
            'payload_json' => null,
            'processing_status' => PaymentWebhookEvent::REJECTED,
            'error_code' => mb_substr($reason, 0, 60),
            'received_at' => Carbon::now(),
        ])->save();

        Log::warning('payment_webhook.rejected', ['provider' => $providerKey, 'reason' => $reason]);

        return self::REJECTED;
    }
}
