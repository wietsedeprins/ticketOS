<?php

use App\Domain\ApiCredentials\ApiScope;
use App\Domain\Authorization\Permission;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\MfaController;
use App\Http\Controllers\Api\V1\Auth\TokenController;
use App\Http\Controllers\Api\V1\Catalog\AccessZoneController;
use App\Http\Controllers\Api\V1\Catalog\EventController;
use App\Http\Controllers\Api\V1\Catalog\PriceRuleController;
use App\Http\Controllers\Api\V1\Catalog\PromotionController;
use App\Http\Controllers\Api\V1\Catalog\ReservationController;
use App\Http\Controllers\Api\V1\Catalog\SalesChannelController;
use App\Http\Controllers\Api\V1\Catalog\TicketTypeController;
use App\Http\Controllers\Api\V1\Catalog\VenueController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Organizations\ApiCredentialController;
use App\Http\Controllers\Api\V1\Organizations\ExportController;
use App\Http\Controllers\Api\V1\Organizations\IntegrationController;
use App\Http\Controllers\Api\V1\Organizations\InvitationController;
use App\Http\Controllers\Api\V1\Organizations\MemberController;
use App\Http\Controllers\Api\V1\Organizations\OrganizationController;
use App\Http\Controllers\Api\V1\Organizations\PermissionController;
use App\Http\Controllers\Api\V1\Organizations\RoleController;
use App\Http\Controllers\Api\V1\Platform\PlatformAuditLogController;
use App\Http\Controllers\Api\V1\Platform\PlatformOrganizationController;
use App\Http\Controllers\Api\V1\Platform\PlatformUserController;
use App\Http\Controllers\Api\V1\Platform\SupportSessionController;
use Illuminate\Support\Facades\Route;

/*
| /api/v1 routes. Keep openapi/v1.yaml in sync: tests/Feature/Api/
| OpenApiContractTest fails when a route is missing from the contract.
|
| Middleware aliases (bootstrap/app.php):
|   auth.any     user (Sanctum session/token) or API key (X-API-Key)
|   active       blocked users are refused
|   tenant       TenantContext from membership / API key / support session
|   scope:x      API-key scope; tenant routes without it refuse API keys
|   platform:x   platform permission + MFA
*/

// Probes are unauthenticated and limited per IP by the "health" limiter.
Route::middleware('throttle:health')->group(function (): void {
    Route::get('health', [HealthController::class, 'live'])->name('health.live');
    Route::get('health/ready', [HealthController::class, 'ready'])->name('health.ready');
});

/*
| Authentication. Login endpoints are limited per e-mail + IP; endpoints
| that send e-mail are limited per IP.
*/
Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::middleware('throttle:auth-mail')->group(function (): void {
        Route::post('register', [AuthController::class, 'register'])->name('register');
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->name('password.forgot');
    });

    Route::middleware('throttle:login')->group(function (): void {
        Route::post('login', [AuthController::class, 'login'])->name('login');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])->name('password.reset');
        Route::post('tokens', [TokenController::class, 'store'])->name('tokens.store');
        Route::post('tokens/refresh', [TokenController::class, 'refresh'])->name('tokens.refresh');
    });

    Route::get('email/verify/{user}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware(['signed', 'throttle:auth-mail'])
        ->name('email.verify');

    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::post('email/verification-notification', [AuthController::class, 'resendVerification'])
            ->middleware('throttle:auth-mail')
            ->name('email.resend');
    });
});

/*
| The authenticated user (no tenant context).
*/
Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function (): void {
    Route::get('me', [MeController::class, 'show'])->name('me.show');
    Route::patch('me', [MeController::class, 'update'])->name('me.update');
    Route::put('me/password', [MeController::class, 'changePassword'])->name('me.password');
    Route::get('me/tokens', [MeController::class, 'tokens'])->name('me.tokens.index');
    Route::delete('me/tokens/{token}', [MeController::class, 'revokeToken'])->name('me.tokens.destroy');
    Route::post('me/mfa/setup', [MfaController::class, 'setup'])->name('me.mfa.setup');
    Route::post('me/mfa/confirm', [MfaController::class, 'confirm'])->name('me.mfa.confirm');
    Route::post('me/mfa/disable', [MfaController::class, 'disable'])->name('me.mfa.disable');

    Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');
    Route::get('organizations', [OrganizationController::class, 'index'])->name('organizations.index');
    Route::post('organizations', [OrganizationController::class, 'store'])->name('organizations.store');
    Route::post('invitations/accept', [InvitationController::class, 'accept'])->name('invitations.accept');
});

/*
| Integration endpoints (API key only).
*/
Route::middleware(['auth.any', 'throttle:api'])->group(function (): void {
    Route::get('integration/whoami', [IntegrationController::class, 'whoami'])->name('integration.whoami');
});

/*
| Tenant routes. {organization} only addresses the tenant; ResolveTenantContext
| grants access from membership, API key or support session.
*/
Route::prefix('organizations/{organization}')
    ->middleware(['auth.any', 'active', 'throttle:api', 'tenant', 'support.audit', 'scope.default-deny'])
    ->name('organizations.')
    ->group(function (): void {
        Route::get('/', [OrganizationController::class, 'show'])->middleware('scope:'.ApiScope::ORGANIZATION_READ)->name('show');
        Route::patch('/', [OrganizationController::class, 'update'])->name('update');
        Route::put('security', [OrganizationController::class, 'updateSecurity'])->name('security.update');
        Route::post('close', [OrganizationController::class, 'close'])->name('close');
        Route::get('audit-logs', [OrganizationController::class, 'auditLogs'])->name('audit-logs.index');

        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        Route::get('members/{membership}', [MemberController::class, 'show'])->name('members.show');
        Route::patch('members/{membership}', [MemberController::class, 'update'])->name('members.update');
        Route::delete('members/{membership}', [MemberController::class, 'destroy'])->name('members.destroy');
        Route::put('members/{membership}/roles', [MemberController::class, 'syncRoles'])->name('members.roles.sync');

        Route::get('invitations', [InvitationController::class, 'index'])->name('invitations.index');
        Route::post('invitations', [InvitationController::class, 'store'])->name('invitations.store');
        Route::post('invitations/{invitation}/revoke', [InvitationController::class, 'revoke'])->name('invitations.revoke');

        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
        Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
        Route::patch('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

        Route::get('api-credentials', [ApiCredentialController::class, 'index'])->name('api-credentials.index');
        Route::post('api-credentials', [ApiCredentialController::class, 'store'])->name('api-credentials.store');
        Route::post('api-credentials/{credential}/rotate', [ApiCredentialController::class, 'rotate'])->name('api-credentials.rotate');
        Route::post('api-credentials/{credential}/revoke', [ApiCredentialController::class, 'revoke'])->name('api-credentials.revoke');

        Route::post('exports/members', [ExportController::class, 'storeMembers'])->name('exports.members.store');
        Route::get('exports/{export}', [ExportController::class, 'show'])->name('exports.show');
        Route::get('exports/{export}/download', [ExportController::class, 'download'])->name('exports.download');

        /*
        | Catalog (Sprint 2). Child resources of an event use scopeBindings(),
        | so a zone/ticket type/price rule of another event is a 404.
        */
        $read = 'scope:'.ApiScope::EVENTS_READ;
        $write = 'scope:'.ApiScope::EVENTS_WRITE;

        Route::get('venues', [VenueController::class, 'index'])->middleware($read)->name('venues.index');
        Route::post('venues', [VenueController::class, 'store'])->middleware($write)->name('venues.store');
        Route::get('venues/{venue}', [VenueController::class, 'show'])->middleware($read)->name('venues.show');
        Route::patch('venues/{venue}', [VenueController::class, 'update'])->middleware($write)->name('venues.update');

        Route::get('events', [EventController::class, 'index'])->middleware($read)->name('events.index');
        Route::post('events', [EventController::class, 'store'])->middleware($write)->name('events.store');

        Route::prefix('events/{event}')->name('events.')->scopeBindings()->group(function () use ($read, $write): void {
            Route::get('/', [EventController::class, 'show'])->middleware($read)->name('show');
            Route::patch('/', [EventController::class, 'update'])->middleware($write)->name('update');
            Route::post('publish', [EventController::class, 'publish'])->middleware($write)->name('publish');
            Route::post('status', [EventController::class, 'status'])->middleware($write)->name('status');
            Route::get('availability', [EventController::class, 'availability'])->middleware($read)->name('availability');

            Route::get('access-zones', [AccessZoneController::class, 'index'])->middleware($read)->name('access-zones.index');
            Route::post('access-zones', [AccessZoneController::class, 'store'])->middleware($write)->name('access-zones.store');
            Route::patch('access-zones/{accessZone}', [AccessZoneController::class, 'update'])->middleware($write)->name('access-zones.update');

            Route::get('ticket-types', [TicketTypeController::class, 'index'])->middleware($read)->name('ticket-types.index');
            Route::post('ticket-types', [TicketTypeController::class, 'store'])->middleware($write)->name('ticket-types.store');
            Route::get('ticket-types/{ticketType}', [TicketTypeController::class, 'show'])->middleware($read)->name('ticket-types.show');
            Route::patch('ticket-types/{ticketType}', [TicketTypeController::class, 'update'])->middleware($write)->name('ticket-types.update');

            Route::get('ticket-types/{ticketType}/price-rules', [PriceRuleController::class, 'index'])->middleware($read)->name('price-rules.index');
            Route::post('ticket-types/{ticketType}/price-rules', [PriceRuleController::class, 'store'])->middleware($write)->name('price-rules.store');
            Route::patch('ticket-types/{ticketType}/price-rules/{priceRule}', [PriceRuleController::class, 'update'])->middleware($write)->name('price-rules.update');
        });

        // Channel configuration and promotions: members only (no API scope).
        Route::get('sales-channels', [SalesChannelController::class, 'index'])->middleware($read)->name('sales-channels.index');
        Route::post('sales-channels', [SalesChannelController::class, 'store'])->name('sales-channels.store');
        Route::patch('sales-channels/{salesChannel}', [SalesChannelController::class, 'update'])->name('sales-channels.update');

        Route::get('promotions', [PromotionController::class, 'index'])->name('promotions.index');
        Route::post('promotions', [PromotionController::class, 'store'])->name('promotions.store');
        Route::get('promotions/{promotion}', [PromotionController::class, 'show'])->name('promotions.show');
        Route::patch('promotions/{promotion}', [PromotionController::class, 'update'])->name('promotions.update');

        // Reservations: one engine for all channels; Idempotency-Key required.
        Route::post('reservations', [ReservationController::class, 'store'])
            ->middleware(['scope:'.ApiScope::ORDERS_CREATE, 'throttle:reservations'])->name('reservations.store');
        Route::get('reservations/{reservation}', [ReservationController::class, 'show'])
            ->middleware('scope:'.ApiScope::ORDERS_READ)->name('reservations.show');
        Route::delete('reservations/{reservation}', [ReservationController::class, 'destroy'])
            ->middleware(['scope:'.ApiScope::ORDERS_CREATE, 'throttle:reservations'])->name('reservations.destroy');
    });

/*
| Platform administration: platform permissions + MFA, never tenant roles.
*/
Route::prefix('platform')
    ->middleware(['auth:sanctum', 'active', 'throttle:api'])
    ->name('platform.')
    ->group(function (): void {
        Route::get('organizations', [PlatformOrganizationController::class, 'index'])
            ->middleware('platform:'.Permission::PLATFORM_ORGANIZATIONS_VIEW)->name('organizations.index');
        Route::put('organizations/{organization}/status', [PlatformOrganizationController::class, 'updateStatus'])
            ->middleware('platform:'.Permission::PLATFORM_ORGANIZATIONS_MANAGE)->name('organizations.status');
        Route::put('users/{user}/status', [PlatformUserController::class, 'updateStatus'])
            ->middleware('platform:'.Permission::PLATFORM_USERS_MANAGE)->name('users.status');
        Route::get('audit-logs', [PlatformAuditLogController::class, 'index'])
            ->middleware('platform:'.Permission::PLATFORM_AUDIT_VIEW)->name('audit-logs.index');

        Route::get('support-sessions', [SupportSessionController::class, 'index'])
            ->middleware('platform:'.Permission::PLATFORM_SUPPORT_READ)->name('support-sessions.index');
        Route::post('support-sessions', [SupportSessionController::class, 'store'])
            ->middleware('platform:'.Permission::PLATFORM_SUPPORT_READ)->name('support-sessions.store');
        Route::post('support-sessions/{supportSession}/end', [SupportSessionController::class, 'end'])
            ->middleware('platform:'.Permission::PLATFORM_SUPPORT_READ)->name('support-sessions.end');
    });
