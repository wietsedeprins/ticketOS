<?php

declare(strict_types=1);

namespace App\Support\Correlation;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Request-scoped correlation ID.
 *
 * The value lives in Laravel's Context store, so it is automatically
 * added to every log record and serialized into queued jobs, which keeps
 * a single ID traceable from HTTP request through jobs and their logs.
 */
final class CorrelationId
{
    public const HEADER = 'X-Correlation-ID';

    public const CONTEXT_KEY = 'correlation_id';

    /**
     * Accept caller-supplied IDs only when they are short and use a safe
     * character set; anything else is replaced to prevent log injection.
     */
    private const VALID_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._:-]{7,63}$/';

    public static function isValid(?string $value): bool
    {
        return is_string($value) && preg_match(self::VALID_PATTERN, $value) === 1;
    }

    public static function generate(): string
    {
        return (string) Str::uuid();
    }

    public static function set(string $value): void
    {
        Context::add(self::CONTEXT_KEY, $value);
    }

    public static function current(): ?string
    {
        $value = Context::get(self::CONTEXT_KEY);

        return is_string($value) ? $value : null;
    }

    /**
     * Return the current ID, creating one for code paths that run outside an
     * HTTP request (console commands, scheduler) so logs stay correlatable.
     */
    public static function currentOrCreate(): string
    {
        $current = self::current();

        if ($current !== null) {
            return $current;
        }

        $generated = self::generate();
        self::set($generated);

        return $generated;
    }
}
