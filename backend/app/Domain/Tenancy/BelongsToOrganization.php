<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Organizations\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Defense in depth for tenant-owned models (ADR-0002): while a tenant
 * context is active every query is limited to that organization, and a
 * record can only be created for that organization. Policies and explicit
 * ownership checks remain the primary control.
 *
 * @mixin Model
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('tenant', static function (Builder $builder): void {
            $context = app(TenantContext::class);

            if ($context->isInitialized()) {
                $builder->where($builder->getModel()->qualifyColumn('organization_id'), $context->organizationId());
            }
        });

        static::creating(static function (self $model): void {
            $context = app(TenantContext::class);

            if (! $context->isInitialized()) {
                return;
            }

            if ($model->getAttribute('organization_id') === null) {
                $model->setAttribute('organization_id', $context->organizationId());
            } elseif ((int) $model->getAttribute('organization_id') !== $context->organizationId()) {
                throw new LogicException('Refusing to create a record for another organization than the tenant context.');
            }
        });
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
