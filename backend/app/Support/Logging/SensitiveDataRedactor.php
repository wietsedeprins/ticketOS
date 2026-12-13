<?php

declare(strict_types=1);

namespace App\Support\Logging;

/**
 * Masks values whose key indicates a secret or sensitive personal/payment
 * datum. Used for log records and audit snapshots so that passwords,
 * tokens, QR secrets and card data never reach persistent storage.
 */
final class SensitiveDataRedactor
{
    public const MASK = '[REDACTED]';

    /**
     * Key fragments (lower-case) that mark a value as sensitive.
     *
     * @var list<string>
     */
    private const SENSITIVE_KEY_FRAGMENTS = [
        'password',
        'passwd',
        'secret',
        'token',
        'authorization',
        'cookie',
        'api_key',
        'apikey',
        'x-api-key',
        'private_key',
        'card_number',
        'cardnumber',
        'cvc',
        'cvv',
        'iban',
        'qr_payload',
    ];

    private const MAX_DEPTH = 8;

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function redact(array $data, int $depth = 0): array
    {
        if ($depth >= self::MAX_DEPTH) {
            return ['_truncated' => true];
        }

        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                $data[$key] = self::MASK;

                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->redact($value, $depth + 1);
            }
        }

        return $data;
    }

    public function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower($key);

        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
