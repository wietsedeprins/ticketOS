<?php

use App\Domain\Authorization\Permission;
use App\Domain\Payments\Sandbox\SandboxProvider;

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
        // Public storefront, per IP.
        'storefront_checkout_per_minute' => (int) env('TICKETOS_RATE_LIMIT_STOREFRONT_CHECKOUT_PER_MINUTE', 20),
        'storefront_order_per_minute' => (int) env('TICKETOS_RATE_LIMIT_STOREFRONT_ORDER_PER_MINUTE', 120),
        // Inbound PSP webhooks, per IP.
        'webhooks_per_minute' => (int) env('TICKETOS_RATE_LIMIT_WEBHOOKS_PER_MINUTE', 600),
    ],

    // Frontend base URLs used in e-mails (verification, reset, invitations).
    'frontend' => [
        'organizer_url' => rtrim((string) env('TICKETOS_ORGANIZER_URL', 'http://localhost:5174'), '/'),
        'platform_url' => rtrim((string) env('TICKETOS_PLATFORM_URL', 'http://localhost:5175'), '/'),
        // Public storefront (marketplace + organizer webshops), used for
        // return URLs after payment and links in confirmation e-mails.
        'storefront_url' => rtrim((string) env('TICKETOS_STOREFRONT_URL', 'http://localhost:5173'), '/'),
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

    /*
    | Commerce defaults (ADR-0013 §3). These are platform defaults only; each
    | organization overrides them in its commerce settings. Tax rates are
    | configuration, not code: the correct VAT rate per country, ticket
    | category and sales model must be validated by a tax adviser (PRD §10).
    */
    'commerce' => [
        'default_ticket_tax_rate_bp' => (int) env('TICKETOS_DEFAULT_TICKET_TAX_RATE_BP', 0),
        'default_service_fee_fixed_minor' => (int) env('TICKETOS_DEFAULT_SERVICE_FEE_FIXED_MINOR', 0),
        'default_service_fee_rate_bp' => (int) env('TICKETOS_DEFAULT_SERVICE_FEE_RATE_BP', 0),
        'default_service_fee_tax_rate_bp' => (int) env('TICKETOS_DEFAULT_SERVICE_FEE_TAX_RATE_BP', 0),
        'default_payment_route' => env('TICKETOS_DEFAULT_PAYMENT_ROUTE', 'platform'),
        'max_tax_rate_bp' => 5000,
        'max_service_fee_minor' => 10000,
        'max_service_fee_rate_bp' => 2500,
        // Refunded tickets go back into the shared inventory.
        'return_stock_on_refund' => true,
        // Orders whose total is 0 (free ticket types, 100 % promotions) are
        // confirmed without a payment. Turning this off refuses them.
        'free_orders_enabled' => (bool) env('TICKETOS_FREE_ORDERS_ENABLED', true),
        'consent_policy_version' => env('TICKETOS_CONSENT_POLICY_VERSION', '2026-12'),
    ],

    /*
    | Payments (ADR-0013 §4–§6). No real money moves until a PSP, contract
    | model and legal structure are approved: allow_live stays false and only
    | the sandbox provider is registered.
    */
    'payments' => [
        'allow_live' => false,
        'providers' => [
            'sandbox' => SandboxProvider::class,
        ],
        // The built-in test PSP and its checkout pages. Never in production.
        'sandbox_enabled' => (bool) env('TICKETOS_PAYMENTS_SANDBOX_ENABLED', env('APP_ENV') !== 'production'),
        // Base URL the PSP uses to reach our webhook endpoint. Inside Docker
        // that is the internal nginx service, not the host port.
        'webhook_base_url' => rtrim((string) env('TICKETOS_PAYMENT_WEBHOOK_BASE_URL', (string) env('APP_URL', 'http://localhost')), '/'),
        // Base URL of the sandbox checkout page as seen by the buyer's browser.
        'sandbox_public_url' => rtrim((string) env('TICKETOS_PAYMENTS_SANDBOX_PUBLIC_URL', (string) env('APP_URL', 'http://localhost:8080')), '/'),
        'webhook_tolerance_seconds' => 300,
        // Ask the provider about payments without a webhook after this long.
        'sync_after_seconds' => 60,
        'sync_batch_size' => 100,
        // Payment attempts (retries after failure/cancel) per order.
        'max_attempts_per_order' => 5,
        // A status poll by the buyer asks the provider at most this often.
        'poll_sync_seconds' => 15,
    ],

    'tickets' => [
        // Separate key for QR tokens (base64, 32 bytes). Rotating it changes
        // every QR code, so it is not derived from APP_KEY.
        'token_key' => env('TICKETOS_TICKET_TOKEN_KEY'),
        // Signed PDF download links in the order page and e-mails.
        'download_link_minutes' => 60 * 24 * 7,
    ],

    'storefront' => [
        // Public availability is a bucket, never an exact count (PRD §4.5):
        // "limited" at or below this many tickets left.
        'low_availability_threshold' => (int) env('TICKETOS_STOREFRONT_LOW_AVAILABILITY', 10),
        // Host name that custom domains must CNAME to (DNS/TLS guide).
        'cname_target' => env('TICKETOS_STOREFRONT_CNAME_TARGET', 'shops.ticketos.example'),
        // Hosts that always serve the storefront, besides verified domains.
        'hosts' => array_filter(explode(',', (string) env('TICKETOS_STOREFRONT_HOSTS', 'localhost,127.0.0.1'))),
    ],
];
