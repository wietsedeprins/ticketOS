<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use App\Domain\Tenancy\TenantContext;

/**
 * What happened, to which target, by whom. Request metadata (IP, user
 * agent, correlation ID) is added by AuditLogger.
 */
final readonly class AuditEntry
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function __construct(
        public string $action,
        public ActorType $actorType,
        public ?int $actorUserId = null,
        public ?int $organizationId = null,
        public ?string $targetType = null,
        public ?string $targetId = null,
        public ?string $reason = null,
        public ?array $before = null,
        public ?array $after = null,
        public ?int $supportSessionId = null,
        public ?int $actorCredentialId = null,
    ) {}

    /**
     * An entry for an action inside the current tenant context: the actor
     * (member, API credential or support operator) and organization come
     * from the context, never from request input.
     *
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public static function inTenant(
        TenantContext $context,
        string $action,
        ?string $targetType = null,
        ?string $targetId = null,
        ?array $before = null,
        ?array $after = null,
        ?string $reason = null,
    ): self {
        $support = $context->supportSession();

        return new self(
            action: $action,
            actorType: $context->actorType(),
            actorUserId: $context->user()?->id,
            organizationId: $context->organizationId(),
            targetType: $targetType,
            targetId: $targetId,
            reason: $reason ?? $support?->reason,
            before: $before,
            after: $after,
            supportSessionId: $support?->id,
            actorCredentialId: $context->credential()?->id,
        );
    }
}
