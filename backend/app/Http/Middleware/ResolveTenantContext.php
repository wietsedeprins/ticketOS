<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\ApiCredentials\Models\ApiCredential;
use App\Domain\Authorization\Permission;
use App\Domain\Authorization\Services\PermissionResolver;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Models\Organization;
use App\Domain\SupportAccess\Models\SupportSession;
use App\Domain\SupportAccess\Services\SupportSessionService;
use App\Domain\SupportAccess\SupportAccessLevel;
use App\Domain\SupportAccess\SupportSessionStatus;
use App\Domain\Tenancy\TenantContext;
use App\Exceptions\ApiException;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * Initialises the TenantContext for /organizations/{organization}/... routes.
 *
 * The {organization} URL segment only says WHICH organization is addressed;
 * access is granted solely by server-side facts:
 *   1. an API credential that belongs to that organization, or
 *   2. a platform operator's active support session for it
 *      (X-Support-Session header), or
 *   3. the authenticated user's active membership in it.
 * Anything else answers 404, so other tenants' IDs cannot be probed.
 *
 * Runs before SubstituteBindings (see bootstrap/app.php), so nested route
 * models are resolved with the tenant global scope already active.
 */
final class ResolveTenantContext
{
    public const SUPPORT_HEADER = 'X-Support-Session';

    public function __construct(
        private readonly TenantContext $context,
        private readonly PermissionResolver $permissions,
        private readonly SupportSessionService $supportSessions,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $publicId = $request->route('organization');
        $organization = is_string($publicId)
            ? Organization::query()->where('public_id', $publicId)->first()
            : null;

        if ($organization === null) {
            throw $this->notFound();
        }

        $credential = $request->attributes->get(AuthenticateUserOrApiKey::CREDENTIAL_ATTRIBUTE);

        if ($credential instanceof ApiCredential) {
            if ($credential->organization_id !== $organization->id) {
                throw $this->notFound();
            }

            $this->context->forApiCredential($organization, $credential);
        } else {
            $user = $request->user();

            if (! $user instanceof User) {
                throw new AuthenticationException;
            }

            $supportId = $request->header(self::SUPPORT_HEADER);

            if (is_string($supportId) && $supportId !== '') {
                $this->enterSupportMode($organization, $user, $supportId);
            } else {
                $this->enterAsMember($organization, $user);
            }
        }

        Context::add('organization_id', $organization->public_id);

        // Controllers get the organization from the TenantContext only; the
        // raw URL segment is removed so it can never be used (or be injected
        // positionally into controller arguments).
        $request->route()?->forgetParameter('organization');

        return $next($request);
    }

    private function enterAsMember(Organization $organization, User $user): void
    {
        /** @var Membership|null $membership */
        $membership = Membership::query()
            ->withoutGlobalScope('tenant')
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->first();

        if ($membership === null || $membership->status === MembershipStatus::Revoked) {
            throw $this->notFound();
        }

        if ($membership->status === MembershipStatus::Suspended) {
            throw new ApiException('membership_suspended', __('organizations.membership_suspended'), 403);
        }

        if (! $organization->status->allowsMemberAccess()) {
            throw new ApiException('organization_inactive', __('organizations.inactive'), 403, ['status' => $organization->status->value]);
        }

        if ($organization->requiresMfa() && ! $user->mfa_enabled) {
            throw new ApiException('mfa_enrollment_required', __('auth.mfa_enrollment_required'), 403);
        }

        $this->context->forMember($organization, $user, $membership);
    }

    private function enterSupportMode(Organization $organization, User $operator, string $supportId): void
    {
        /** @var SupportSession|null $session */
        $session = SupportSession::query()
            ->where('public_id', $supportId)
            ->where('operator_user_id', $operator->id)
            ->first();

        if ($session === null || $session->organization_id !== $organization->id) {
            throw $this->notFound();
        }

        if ($session->status === SupportSessionStatus::Active && ! $session->isActive()) {
            $this->supportSessions->expireStale();
            $session->refresh();
        }

        if ($session->status !== SupportSessionStatus::Active) {
            throw new ApiException('support_session_expired', __('support.session_not_active'), 403, ['status' => $session->status->value]);
        }

        // The operator must still hold the platform permission for this
        // access level, and MFA, on every request.
        $required = $session->access_level === SupportAccessLevel::ReadWrite
            ? Permission::PLATFORM_SUPPORT_WRITE
            : Permission::PLATFORM_SUPPORT_READ;

        if (! $operator->mfa_enabled || ! in_array($required, $this->permissions->forPlatformUser($operator), true)) {
            throw new ApiException('forbidden', __('errors.forbidden'), 403);
        }

        $this->context->forSupportSession($organization, $operator, $session);
    }

    private function notFound(): ApiException
    {
        return new ApiException('not_found', __('errors.not_found'), 404);
    }
}
