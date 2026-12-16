<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Services;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Authorization\Models\Role;
use App\Domain\Authorization\PermissionCatalog;
use App\Domain\Organizations\Enums\MembershipKind;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Enums\OrganizationStatus;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Ticketing\Services\SalesChannelService;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OrganizationService
{
    /** Profile fields an organization may edit itself. */
    public const EDITABLE_FIELDS = [
        'name', 'legal_name', 'vat_number', 'company_number', 'billing_email',
        'country_code', 'default_locale', 'timezone',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SalesChannelService $salesChannels,
    ) {}

    /**
     * Registers an organization. The creator becomes its first owner. New
     * organizations start as "pending" until the platform activates them.
     *
     * @param  array<string, mixed>  $data  validated profile fields
     */
    public function create(User $creator, array $data): Organization
    {
        return DB::transaction(function () use ($creator, $data): Organization {
            $organization = new Organization;
            $organization->forceFill([
                ...array_intersect_key($data, array_flip(self::EDITABLE_FIELDS)),
                'slug' => $this->uniqueSlug((string) ($data['slug'] ?? $data['name'])),
                'status' => OrganizationStatus::Pending,
                'settings_json' => ['security' => ['require_mfa' => false]],
                'created_by' => $creator->id,
            ])->save();

            $membership = new Membership;
            $membership->forceFill([
                'organization_id' => $organization->id,
                'user_id' => $creator->id,
                'kind' => MembershipKind::Staff,
                'status' => MembershipStatus::Active,
                'joined_at' => now(),
            ])->save();

            $ownerRole = Role::query()
                ->whereNull('organization_id')
                ->where('scope_type', PermissionCatalog::SCOPE_ORGANIZATION)
                ->where('key', PermissionCatalog::ownerRoleKey())
                ->firstOrFail();

            $membership->roles()->attach($ownerRole->id, ['assigned_by' => $creator->id]);
            // Every organization sells from one inventory through these channels.
            $this->salesChannels->provisionDefaults($organization);

            $this->audit->record(new AuditEntry(
                'organization.created',
                ActorType::User,
                $creator->id,
                $organization->id,
                'organization',
                $organization->public_id,
                after: $this->snapshot($organization),
            ));

            return $organization->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data  validated profile fields
     */
    public function update(TenantContext $context, array $data): Organization
    {
        $organization = $context->organization();
        $before = $this->snapshot($organization);

        $organization->forceFill(array_intersect_key($data, array_flip(self::EDITABLE_FIELDS)))->save();

        $this->audit->record(AuditEntry::inTenant($context, 'organization.updated', 'organization', $organization->public_id, $before, $this->snapshot($organization)));

        return $organization;
    }

    public function updateSecurity(TenantContext $context, bool $requireMfa): Organization
    {
        $organization = $context->organization();
        $before = $organization->settings_json;

        $settings = $organization->settings_json ?? [];
        data_set($settings, 'security.require_mfa', $requireMfa);
        $organization->forceFill(['settings_json' => $settings])->save();

        $this->audit->record(AuditEntry::inTenant($context, 'organization.security_updated', 'organization', $organization->public_id, $before, $settings));

        return $organization;
    }

    /**
     * Closing is a soft, irreversible-for-members state change: the data is
     * kept (audit, finance retention) but members lose access.
     */
    public function close(TenantContext $context, string $confirmSlug): Organization
    {
        $organization = $context->organization();

        if (! hash_equals($organization->slug, $confirmSlug)) {
            throw new ApiException('confirmation_mismatch', __('organizations.close_confirmation_mismatch'), 422);
        }

        $before = $this->snapshot($organization);
        $organization->forceFill(['status' => OrganizationStatus::Closed])->save();

        $this->audit->record(AuditEntry::inTenant($context, 'organization.closed', 'organization', $organization->public_id, $before, $this->snapshot($organization)));

        return $organization;
    }

    /**
     * Platform-level status change (activate, suspend, close, reopen).
     */
    public function changeStatusAsPlatform(User $operator, Organization $organization, OrganizationStatus $status, string $reason): Organization
    {
        $before = $this->snapshot($organization);
        $organization->forceFill(['status' => $status])->save();

        $this->audit->record(new AuditEntry(
            'organization.status_changed',
            ActorType::PlatformOperator,
            $operator->id,
            $organization->id,
            'organization',
            $organization->public_id,
            $reason,
            $before,
            $this->snapshot($organization),
        ));

        return $organization;
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(Organization $organization): array
    {
        return [
            ...$organization->only([...self::EDITABLE_FIELDS, 'slug']),
            'status' => $organization->status->value,
        ];
    }

    private function uniqueSlug(string $source): string
    {
        $base = Str::limit(Str::slug($source), 60, '') ?: 'organization';
        $slug = $base;

        while (Organization::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(5));
        }

        return $slug;
    }
}
