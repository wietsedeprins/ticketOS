<?php

declare(strict_types=1);

namespace App\Domain\Payments\Sandbox;

/**
 * Signature scheme of the sandbox PSP, modelled on common PSP practice:
 *
 *   X-Sandbox-Signature: t=<unix time>,v1=<hex HMAC-SHA256(secret, "<t>.<raw body>")>
 *
 * The timestamp is signed too, so a captured delivery cannot be replayed
 * outside the tolerance window with a new timestamp.
 */
final class SandboxWebhookSigner
{
    public const HEADER = 'x-sandbox-signature';

    public function sign(string $secret, string $body, int $timestamp): string
    {
        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    /**
     * @return array{body: string, headers: array<string, string>}
     */
    public function build(string $secret, string $eventId, string $type, string $accountRef, string $resourceRef, ?string $paymentRef, ?int $timestamp = null): array
    {
        $timestamp ??= time();
        $body = (string) json_encode([
            'id' => $eventId,
            'type' => $type,
            'account' => $accountRef,
            'resource' => $resourceRef,
            'payment' => $paymentRef,
            'created_at' => gmdate('Y-m-d\TH:i:s\Z', $timestamp),
        ], JSON_UNESCAPED_SLASHES);

        return ['body' => $body, 'headers' => ['Content-Type' => 'application/json', 'X-Sandbox-Signature' => $this->sign($secret, $body, $timestamp)]];
    }
}
