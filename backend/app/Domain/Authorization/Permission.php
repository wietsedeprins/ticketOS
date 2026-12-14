<?php

declare(strict_types=1);

namespace App\Domain\Authorization;

/**
 * Permission keys referenced by application code. Code checks permissions,
 * never role keys: roles are data (seeded templates + custom roles) and can
 * change without code changes. Descriptions and flags live in
 * PermissionCatalog and are synced to the permissions table.
 */
final class Permission
{
    // Organization scope
    public const ORGANIZATION_VIEW = 'organization.view';

    public const ORGANIZATION_UPDATE = 'organization.update';

    public const ORGANIZATION_MANAGE_SECURITY = 'organization.manage_security';

    public const ORGANIZATION_CLOSE = 'organization.close';

    public const MEMBERS_VIEW = 'members.view';

    public const MEMBERS_INVITE = 'members.invite';

    public const MEMBERS_MANAGE = 'members.manage';

    public const MEMBERS_ASSIGN_ROLES = 'members.assign_roles';

    public const ROLES_VIEW = 'roles.view';

    public const ROLES_MANAGE = 'roles.manage';

    public const API_CREDENTIALS_VIEW = 'api_credentials.view';

    public const API_CREDENTIALS_MANAGE = 'api_credentials.manage';

    public const AUDIT_VIEW = 'audit.view';

    public const DATA_EXPORT = 'data.export';

    public const EVENTS_VIEW = 'events.view';

    public const EVENTS_MANAGE = 'events.manage';

    public const TICKETS_SELL = 'tickets.sell';

    public const ORDERS_VIEW = 'orders.view';

    public const ORDERS_MANAGE = 'orders.manage';

    public const FINANCE_VIEW = 'finance.view';

    public const FINANCE_MANAGE = 'finance.manage';

    public const MARKETING_MANAGE = 'marketing.manage';

    public const ACCESS_SCAN = 'access.scan';

    public const ACCESS_SUPERVISE = 'access.supervise';

    public const REPORTS_VIEW = 'reports.view';

    // Platform scope
    public const PLATFORM_ORGANIZATIONS_VIEW = 'platform.organizations.view';

    public const PLATFORM_ORGANIZATIONS_MANAGE = 'platform.organizations.manage';

    public const PLATFORM_USERS_VIEW = 'platform.users.view';

    public const PLATFORM_USERS_MANAGE = 'platform.users.manage';

    public const PLATFORM_ROLES_MANAGE = 'platform.roles.manage';

    public const PLATFORM_AUDIT_VIEW = 'platform.audit.view';

    public const PLATFORM_SUPPORT_READ = 'platform.support.read';

    public const PLATFORM_SUPPORT_WRITE = 'platform.support.write';

    public const PLATFORM_FINANCE_VIEW = 'platform.finance.view';

    public const PLATFORM_RISK_MANAGE = 'platform.risk.manage';

    public const PLATFORM_TECHNICAL_VIEW = 'platform.technical.view';
}
