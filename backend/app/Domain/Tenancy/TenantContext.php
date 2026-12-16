<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\ApiCredentials\Models\ApiCredential;
use App\Domain\Audit\ActorType;
use App\Domain\Authorization\Services\PermissionResolver;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Models\Organization;
use App\Domain\SupportAccess\Models\SupportSession;
use App\Models\User;
use LogicException;

/**
 * The organization the current request acts on, and who is acting.
 *
 * Request-scoped (bound with `scoped` in the container). It is only ever
 * initialised by ResolveTenantContext from server-side facts: an active
 * membership of the authenticated user, a valid API credential, or an
 * active support session of a platform operator. An organization_id in a
 * request body, query string or header is never used.
 */
final class TenantContext
{
    private ?Organization $organization = null;

    private ?User $user = null;

    private ?Membership $membership = null;

    private ?ApiCredential $credential = null;

    private ?SupportSession $supportSession = null;

    /** @var array<int, list<string>> permissions per event id (0 = organization-wide) */
    private array $permissionCache = [];

    public function __construct(private readonly PermissionResolver $resolver) {}

    public function forMember(Organization $organization, User $user, Membership $membership): void
    {
        $this->set($organization);
        $this->user = $user;
        $this->membership = $membership;
    }

    public function forApiCredential(Organization $organization, ApiCredential $credential): void
    {
        $this->set($organization);
        $this->credential = $credential;
    }

    public function forSupportSession(Organization $organization, User $operator, SupportSession $session): void
    {
        $this->set($organization);
        $this->user = $operator;
        $this->supportSession = $session;
    }

    public function isInitialized(): bool
    {
        return $this->organization !== null;
    }

    public function organization(): Organization
    {
        return $this->organization ?? throw new LogicException('Tenant context is not initialised.');
    }

    public function organizationId(): ?int
    {
        return $this->organization?->id;
    }

    public function user(): ?User
    {
        return $this->user;
    }

    public function membership(): ?Membership
    {
        return $this->membership;
    }

    public function credential(): ?ApiCredential
    {
        return $this->credential;
    }

    public function supportSession(): ?SupportSession
    {
        return $this->supportSession;
    }

    public function isSupportMode(): bool
    {
        return $this->supportSession !== null;
    }

    public function actorType(): ActorType
    {
        return match (true) {
            $this->supportSession !== null => ActorType::PlatformOperator,
            $this->credential !== null => ActorType::ApiCredential,
            default => ActorType::User,
        };
    }

    /**
     * Whether the current actor holds a user-level permission in this
     * organization, optionally for one event. API credentials never hold
     * user permissions; they are limited to their scopes.
     */
    public function allows(string $permission, ?int $eventId = null): bool
    {
        return in_array($permission, $this->permissions($eventId), true);
    }

    /**
     * Events for which a member holds $permission only through an
     * event-scoped role. Support sessions and API keys have no such grants.
     *
     * @return list<int>
     */
    public function eventIdsGranting(string $permission): array
    {
        if ($this->membership === null || $this->credential !== null || $this->supportSession !== null) {
            return [];
        }

        return $this->resolver->eventIdsGranting($this->membership, $permission);
    }

    /**
     * @return list<string>
     */
    public function permissions(?int $eventId = null): array
    {
        if ($this->organization === null || $this->credential !== null) {
            return [];
        }

        $key = $eventId ?? 0;

        return $this->permissionCache[$key] ??= match (true) {
            $this->supportSession !== null => $this->resolver->forSupportSession($this->supportSession),
            $this->membership !== null => $this->resolver->forMembership($this->membership, $eventId),
            default => [],
        };
    }

    private function set(Organization $organization): void
    {
        if ($this->organization !== null && $this->organization->id !== $organization->id) {
            throw new LogicException('Tenant context cannot switch organizations within one request.');
        }

        $this->organization = $organization;
        $this->user = null;
        $this->membership = null;
        $this->credential = null;
        $this->supportSession = null;
        $this->permissionCache = [];
    }
}
