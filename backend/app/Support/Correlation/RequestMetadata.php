<?php

declare(strict_types=1);

namespace App\Support\Correlation;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Client IP and user agent of the originating HTTP request, kept in
 * *hidden* Context: available to audit logging (also inside queued jobs
 * dispatched by that request) but never written to log records.
 */
final class RequestMetadata
{
    private const IP_KEY = 'request_ip';

    private const USER_AGENT_KEY = 'request_user_agent';

    public static function capture(?string $ip, ?string $userAgent): void
    {
        Context::addHidden(self::IP_KEY, $ip);
        Context::addHidden(self::USER_AGENT_KEY, $userAgent !== null ? Str::limit($userAgent, 509) : null);
    }

    public static function ip(): ?string
    {
        $value = Context::getHidden(self::IP_KEY);

        return is_string($value) ? $value : null;
    }

    public static function userAgent(): ?string
    {
        $value = Context::getHidden(self::USER_AGENT_KEY);

        return is_string($value) ? $value : null;
    }
}
