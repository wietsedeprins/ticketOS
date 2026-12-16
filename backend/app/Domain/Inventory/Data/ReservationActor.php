<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Data;

use App\Domain\Audit\ActorType;
use App\Domain\Tenancy\TenantContext;

/** Who holds a reservation; taken from the tenant context, never from request input. */
final readonly class ReservationActor
{
    public function __construct(
        public ActorType $type,
        public ?int $userId = null,
        public ?int $credentialId = null,
    ) {}

    public static function fromContext(TenantContext $context): self
    {
        return new self($context->actorType(), $context->user()?->id, $context->credential()?->id);
    }

    /** Stable identity, part of the idempotency request hash. */
    public function fingerprint(): string
    {
        return $this->type->value.':'.($this->userId ?? '-').':'.($this->credentialId ?? '-');
    }
}
