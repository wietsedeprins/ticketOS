<?php

declare(strict_types=1);

namespace App\Domain\Authorization;

/**
 * The full permission catalog and the built-in role templates. This is
 * reference data: `php artisan db:seed --class=AccessCatalogSeeder` (also
 * run by DatabaseSeeder and on deploy) syncs it into the permissions/roles
 * tables. Organizations combine permissions into their own custom roles.
 *
 * Flags:
 * - event_scopable: may be granted for a single event (membership_roles.event_id).
 * - staff_only: never granted to partner or external-seller memberships.
 */
final class PermissionCatalog
{
    public const SCOPE_ORGANIZATION = 'organization';

    public const SCOPE_PLATFORM = 'platform';

    /**
     * @return array<string, array{description: string, scope: string, event_scopable: bool, staff_only: bool}>
     */
    public static function permissions(): array
    {
        $org = static fn (string $d, bool $event = false, bool $staffOnly = false): array => [
            'description' => $d, 'scope' => self::SCOPE_ORGANIZATION, 'event_scopable' => $event, 'staff_only' => $staffOnly,
        ];
        $platform = static fn (string $d): array => [
            'description' => $d, 'scope' => self::SCOPE_PLATFORM, 'event_scopable' => false, 'staff_only' => true,
        ];

        return [
            Permission::ORGANIZATION_VIEW => $org('View the organization profile'),
            Permission::ORGANIZATION_UPDATE => $org('Edit organization profile and billing details', staffOnly: true),
            Permission::ORGANIZATION_MANAGE_SECURITY => $org('Change organization security settings (e.g. enforce MFA)', staffOnly: true),
            Permission::ORGANIZATION_CLOSE => $org('Close the organization', staffOnly: true),
            Permission::MEMBERS_VIEW => $org('View members and invitations', staffOnly: true),
            Permission::MEMBERS_INVITE => $org('Invite new members', staffOnly: true),
            Permission::MEMBERS_MANAGE => $org('Suspend, reactivate and revoke members; revoke invitations', staffOnly: true),
            Permission::MEMBERS_ASSIGN_ROLES => $org('Assign roles to members', staffOnly: true),
            Permission::ROLES_VIEW => $org('View roles and permissions'),
            Permission::ROLES_MANAGE => $org('Create, edit and delete custom roles', staffOnly: true),
            Permission::API_CREDENTIALS_VIEW => $org('View API credentials (never their secrets)', staffOnly: true),
            Permission::API_CREDENTIALS_MANAGE => $org('Create, rotate and revoke API credentials', staffOnly: true),
            Permission::AUDIT_VIEW => $org('View the organization audit log', staffOnly: true),
            Permission::DATA_EXPORT => $org('Request and download data exports', staffOnly: true),
            Permission::EVENTS_VIEW => $org('View events', event: true),
            Permission::EVENTS_MANAGE => $org('Create and edit events and ticket types', event: true, staffOnly: true),
            Permission::TICKETS_SELL => $org('Sell tickets (box office / external sales)', event: true),
            Permission::ORDERS_VIEW => $org('View orders', event: true),
            Permission::ORDERS_MANAGE => $org('Cancel and change orders', event: true, staffOnly: true),
            Permission::FINANCE_VIEW => $org('View financial reports and payouts', staffOnly: true),
            Permission::FINANCE_MANAGE => $org('Start refunds and manage finance settings', staffOnly: true),
            Permission::MARKETING_MANAGE => $org('Manage promotions and marketing', staffOnly: true),
            Permission::ACCESS_SCAN => $org('Scan tickets at an entrance', event: true),
            Permission::ACCESS_SUPERVISE => $org('Supervise access control, devices and conflicts', event: true),
            Permission::REPORTS_VIEW => $org('View sales and attendance reports', event: true),

            Permission::PLATFORM_ORGANIZATIONS_VIEW => $platform('View all organizations'),
            Permission::PLATFORM_ORGANIZATIONS_MANAGE => $platform('Activate, suspend and close organizations'),
            Permission::PLATFORM_USERS_VIEW => $platform('View platform users'),
            Permission::PLATFORM_USERS_MANAGE => $platform('Block and unblock users'),
            Permission::PLATFORM_ROLES_MANAGE => $platform('Grant and revoke platform roles'),
            Permission::PLATFORM_AUDIT_VIEW => $platform('View the platform-wide audit log'),
            Permission::PLATFORM_SUPPORT_READ => $platform('Start read-only support sessions'),
            Permission::PLATFORM_SUPPORT_WRITE => $platform('Start read-write support sessions'),
            Permission::PLATFORM_FINANCE_VIEW => $platform('View platform finance'),
            Permission::PLATFORM_RISK_MANAGE => $platform('Handle risk and fraud cases'),
            Permission::PLATFORM_TECHNICAL_VIEW => $platform('View technical operations data'),
        ];
    }

    /**
     * Built-in role templates. Organization templates are assignable in
     * every organization but cannot be edited by organizations.
     *
     * @return array<string, array{name: string, description: string, scope: string, permissions: list<string>}>
     */
    public static function roleTemplates(): array
    {
        $allOrg = array_keys(array_filter(self::permissions(), static fn (array $p): bool => $p['scope'] === self::SCOPE_ORGANIZATION));
        $allPlatform = array_keys(array_filter(self::permissions(), static fn (array $p): bool => $p['scope'] === self::SCOPE_PLATFORM));

        $org = static fn (string $name, string $description, array $permissions): array => [
            'name' => $name, 'description' => $description, 'scope' => self::SCOPE_ORGANIZATION, 'permissions' => array_values($permissions),
        ];
        $platform = static fn (string $name, string $description, array $permissions): array => [
            'name' => $name, 'description' => $description, 'scope' => self::SCOPE_PLATFORM, 'permissions' => array_values($permissions),
        ];

        return [
            'organization_owner' => $org('Organization Owner', 'Full control, including closing the organization', $allOrg),
            'organization_admin' => $org('Organization Admin', 'Manages the organization, members and settings', array_diff($allOrg, [Permission::ORGANIZATION_CLOSE])),
            'event_manager' => $org('Event Manager', 'Manages events, ticket types and access', [
                Permission::ORGANIZATION_VIEW, Permission::ROLES_VIEW, Permission::EVENTS_VIEW, Permission::EVENTS_MANAGE,
                Permission::TICKETS_SELL, Permission::ORDERS_VIEW, Permission::ACCESS_SUPERVISE, Permission::REPORTS_VIEW,
            ]),
            'finance_manager' => $org('Finance Manager', 'Finance, refunds and financial reports', [
                Permission::ORGANIZATION_VIEW, Permission::ORDERS_VIEW, Permission::ORDERS_MANAGE, Permission::FINANCE_VIEW,
                Permission::FINANCE_MANAGE, Permission::REPORTS_VIEW, Permission::DATA_EXPORT,
            ]),
            'marketing_manager' => $org('Marketing Manager', 'Promotions and marketing', [
                Permission::ORGANIZATION_VIEW, Permission::EVENTS_VIEW, Permission::MARKETING_MANAGE, Permission::REPORTS_VIEW,
            ]),
            'ticket_seller' => $org('Ticket Seller', 'Sells tickets, e.g. at the box office or as external seller', [
                Permission::ORGANIZATION_VIEW, Permission::EVENTS_VIEW, Permission::TICKETS_SELL, Permission::ORDERS_VIEW,
            ]),
            'access_supervisor' => $org('Access Supervisor', 'Leads access control at an event', [
                Permission::ORGANIZATION_VIEW, Permission::EVENTS_VIEW, Permission::ACCESS_SCAN, Permission::ACCESS_SUPERVISE,
            ]),
            'scanner' => $org('Scanner', 'Scans tickets at an entrance', [
                Permission::ORGANIZATION_VIEW, Permission::EVENTS_VIEW, Permission::ACCESS_SCAN,
            ]),
            'external_partner' => $org('External Partner', 'Partner with limited, read-mostly access', [
                Permission::ORGANIZATION_VIEW, Permission::EVENTS_VIEW, Permission::TICKETS_SELL, Permission::REPORTS_VIEW,
            ]),

            'platform_superadmin' => $platform('Platform Superadmin', 'Full platform administration', $allPlatform),
            'support_agent' => $platform('Support Agent', 'Helps organizers via audited support sessions', [
                Permission::PLATFORM_ORGANIZATIONS_VIEW, Permission::PLATFORM_USERS_VIEW, Permission::PLATFORM_SUPPORT_READ,
                Permission::PLATFORM_SUPPORT_WRITE, Permission::PLATFORM_AUDIT_VIEW,
            ]),
            'finance_operations' => $platform('Finance Operations', 'Platform finance and reconciliation', [
                Permission::PLATFORM_ORGANIZATIONS_VIEW, Permission::PLATFORM_FINANCE_VIEW, Permission::PLATFORM_AUDIT_VIEW,
            ]),
            'risk_operator' => $platform('Risk/Fraud Operator', 'Risk and fraud handling', [
                Permission::PLATFORM_ORGANIZATIONS_VIEW, Permission::PLATFORM_USERS_VIEW, Permission::PLATFORM_USERS_MANAGE,
                Permission::PLATFORM_RISK_MANAGE, Permission::PLATFORM_AUDIT_VIEW,
            ]),
            'technical_operator' => $platform('Technical Operator', 'Technical operations', [
                Permission::PLATFORM_ORGANIZATIONS_VIEW, Permission::PLATFORM_TECHNICAL_VIEW,
            ]),
        ];
    }

    /** Key of the template role given to the creator of an organization. */
    public static function ownerRoleKey(): string
    {
        return (string) config('ticketos.organizations.owner_role', 'organization_owner');
    }
}
