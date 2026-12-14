<?php

declare(strict_types=1);

namespace App\Domain\ApiCredentials;

/**
 * Scopes an API credential can hold (docs/TICKETOS_API.md §2). Endpoints
 * for most scopes arrive in later sprints; the catalog is fixed now so
 * credentials can be issued with least privilege from the start.
 */
final class ApiScope
{
    public const ORGANIZATION_READ = 'organization:read';

    public const EVENTS_READ = 'events:read';

    public const EVENTS_WRITE = 'events:write';

    public const TICKETS_READ = 'tickets:read';

    public const TICKETS_WRITE = 'tickets:write';

    public const ORDERS_READ = 'orders:read';

    public const ORDERS_CREATE = 'orders:create';

    public const PAYMENTS_READ = 'payments:read';

    public const ACCESS_VALIDATE = 'access:validate';

    public const ACCESS_SYNC = 'access:sync';

    public const CUSTOMERS_READ = 'customers:read';

    public const CUSTOMERS_WRITE = 'customers:write';

    public const REPORTS_READ = 'reports:read';

    public const WEBHOOKS_MANAGE = 'webhooks:manage';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::ORGANIZATION_READ, self::EVENTS_READ, self::EVENTS_WRITE, self::TICKETS_READ,
            self::TICKETS_WRITE, self::ORDERS_READ, self::ORDERS_CREATE, self::PAYMENTS_READ,
            self::ACCESS_VALIDATE, self::ACCESS_SYNC, self::CUSTOMERS_READ, self::CUSTOMERS_WRITE,
            self::REPORTS_READ, self::WEBHOOKS_MANAGE,
        ];
    }
}
