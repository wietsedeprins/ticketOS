<?php

declare(strict_types=1);

namespace App\Domain\Audit;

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
    ) {}
}
