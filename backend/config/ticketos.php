<?php

use App\Domain\Authorization\Permission;

return [
    /*
    | TicketOS application settings. Business values (fees, VAT rates) never
    | belong here as hard-coded constants; they come from tenant/platform
    | settings in later sprints.
    */

    'rate_limits' => [
        'api_per_minute' => (int) env('TICKETOS_RATE_LIMIT_API_PER_MINUTE', 120),
        'health_per_minute' => (int) env('TICKETOS_RATE_LIMIT_HEALTH_PER_MINUTE', 300),
        // Per e-mail + IP; protects against credential stuffing.
        'login_per_minute' => (int) env('TICKETOS_RATE_LIMIT_LOGIN_PER_MINUTE', 5),
        // Registration, password reset and verification mails per IP.
        'auth_mail_per_minute' => (int) env('TICKETOS_RATE_LIMIT_AUTH_MAIL_PER_MINUTE', 6),
        // Default for API credentials without their own limit.
        'api_credential_per_minute' => (int) env('TICKETOS_RATE_LIMIT_API_CREDENTIAL_PER_MINUTE', 600),
        // Reservation attempts per API credential or user.
        'reservations_per_minute' => (int) env('TICKETOS_RATE_LIMIT_RESERVATIONS_PER_MINUTE', 120),
    ],

    // Frontend base URLs used in e-mails (verification, reset, invitations).
    'frontend' => [
        'organizer_url' => rtrim((string) env('TICKETOS_ORGANIZER_URL', 'http://localhost:5174'), '/'),
        'platform_url' => rtrim((string) env('TICKETOS_PLATFORM_URL', 'http://localhost:5175'), '/'),
    ],

    'auth' => [
        'password_min_length' => (int) env('TICKETOS_PASSWORD_MIN_LENGTH', 12),
        // Mobile access tokens are short-lived; refresh tokens rotate.
        'access_token_ttl_minutes' => (int) env('TICKETOS_ACCESS_TOKEN_TTL_MINUTES', 15),
        'refresh_token_ttl_days' => (int) env('TICKETOS_REFRESH_TOKEN_TTL_DAYS', 30),
        'email_verification_ttl_minutes' => (int) env('TICKETOS_EMAIL_VERIFICATION_TTL_MINUTES', 60),
        'mfa_issuer' => env('TICKETOS_MFA_ISSUER', 'TicketOS'),
        'mfa_recovery_codes' => 8,
    ],

    'organizations' => [
        'owner_role' => 'organization_owner',
        'invitation_ttl_days' => (int) env('TICKETOS_INVITATION_TTL_DAYS', 7),
    ],

    'api_credentials' => [
        // The environment marker in the key ("tkos_live_..."), for secret scanners.
        'key_environment' => env('TICKETOS_API_KEY_ENVIRONMENT', 'live'),
        'max_rotation_grace_minutes' => 1440,
    ],

    'exports' => [
        'disk' => env('TICKETOS_EXPORT_DISK', env('FILESYSTEM_DISK', 'local')),
        'ttl_hours' => (int) env('TICKETOS_EXPORT_TTL_HOURS', 24),
    ],

    'inventory' => [
        // How long a reservation holds stock. Server-defined (API §3); the
        // client can neither choose nor extend it.
        'reservation_ttl_minutes' => (int) env('TICKETOS_RESERVATION_TTL_MINUTES', 15),
        // Applies when an event sets no own maximum (PRD §4.5).
        'default_max_tickets_per_order' => (int) env('TICKETOS_DEFAULT_MAX_TICKETS_PER_ORDER', 20),
        // Upper bound an organizer can configure per ticket type and per event.
        'max_tickets_per_order_cap' => 100,
        // Hidden ticket types without an access code are only sold through
        // these channel types (box office, partners), never on a storefront.
        'hidden_ticket_channels' => ['pos', 'partner_api'],
        'expire_batch_size' => 500,
    ],

    'events' => [
        'default_currency' => env('TICKETOS_DEFAULT_CURRENCY', 'EUR'),
        // Allowed currencies (ISO 4217). Amounts are integer minor units.
        'currencies' => ['EUR'],
        'locales' => ['nl', 'fr', 'en'],
    ],

    'support' => [
        'default_minutes' => 60,
        'max_minutes' => (int) env('TICKETOS_SUPPORT_MAX_MINUTES', 120),
        'reason_min_length' => 15,
        // Organization permissions available in each support access level.
        // Never finance, API credential management or data export.
        'permissions' => [
            'read_only' => [
                Permission::ORGANIZATION_VIEW,
                Permission::EVENTS_VIEW,
                Permission::MEMBERS_VIEW,
                Permission::ROLES_VIEW,
                Permission::API_CREDENTIALS_VIEW,
                Permission::AUDIT_VIEW,
            ],
            'read_write' => [
                Permission::ORGANIZATION_VIEW,
                Permission::ORGANIZATION_UPDATE,
                Permission::MEMBERS_VIEW,
                Permission::MEMBERS_INVITE,
                Permission::MEMBERS_MANAGE,
                Permission::MEMBERS_ASSIGN_ROLES,
                Permission::ROLES_VIEW,
                Permission::API_CREDENTIALS_VIEW,
                Permission::AUDIT_VIEW,
                Permission::EVENTS_VIEW,
                Permission::EVENTS_MANAGE,
            ],
        ],
    ],
];
