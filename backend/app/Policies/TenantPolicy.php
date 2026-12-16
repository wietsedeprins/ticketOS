<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Base for policies of tenant-owned resources. Every check combines:
 *   - ownership: the record belongs to the organization of the tenant
 *     context (never trusted from the request), and
 *   - permission: the acting member/operator holds the permission.
 * API credentials hold no user permissions, so they are always denied here.
 */
abstract class TenantPolicy
{
    protected function context(): TenantContext
    {
        return app(TenantContext::class);
    }

    protected function allows(string $permission): bool
    {
        $context = $this->context();

        return $context->isInitialized() && $context->allows($permission);
    }

    /**
     * Permission for one event: organization-wide grants plus grants scoped
     * to this event (membership_roles.event_id, event-scopable permissions).
     */
    protected function allowsForEvent(string $permission, int $eventId): bool
    {
        $context = $this->context();

        return $context->isInitialized() && $context->allows($permission, $eventId);
    }

    /** API credentials reach a policy only through a route that demanded their scope. */
    protected function isCredential(): bool
    {
        return $this->context()->credential() !== null;
    }

    protected function owns(Model $model): bool
    {
        $context = $this->context();

        return $context->isInitialized()
            && (int) $model->getAttribute('organization_id') === $context->organizationId();
    }

    protected function ownsAndAllows(Model $model, string $permission): bool
    {
        return $this->owns($model) && $this->allows($permission);
    }
}
