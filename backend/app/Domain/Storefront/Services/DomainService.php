<?php

declare(strict_types=1);

namespace App\Domain\Storefront\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Organizations\Enums\OrganizationStatus;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Storefront\DomainStatus;
use App\Domain\Storefront\Models\OrganizationDomain;
use App\Domain\Tenancy\TenantContext;
use App\Exceptions\ApiException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Custom webshop domains (docs/DNS_TLS.md). An organization proves control
 * of a domain with a TXT record before the platform serves it or requests a
 * TLS certificate for it; an unverified domain is never routed.
 */
final class DomainService
{
    public function __construct(
        private readonly DnsTxtResolver $dns,
        private readonly AuditLogger $audit,
    ) {}

    public static function normalize(string $domain): string
    {
        return rtrim(mb_strtolower(trim($domain)), '.');
    }

    public function add(TenantContext $context, string $domain): OrganizationDomain
    {
        $domain = self::normalize($domain);
        if ($this->isReserved($domain)) {
            throw new ApiException('domain_reserved', __('storefront.domain_reserved'), 422);
        }

        $record = new OrganizationDomain;
        $record->forceFill([
            'organization_id' => $context->organizationId(),
            'domain' => $domain,
            'verification_token' => Str::lower(Str::random(32)),
            'status' => DomainStatus::Pending,
        ]);

        try {
            $record->save();
        } catch (UniqueConstraintViolationException) {
            // Taken by this or another organization: same answer, no enumeration detail.
            throw new ApiException('domain_taken', __('storefront.domain_taken'), 409);
        }

        $this->audit->record(AuditEntry::inTenant($context, 'domain.added', 'organization_domain', $record->public_id, after: ['domain' => $domain]));

        return $record->refresh();
    }

    public function remove(TenantContext $context, OrganizationDomain $domain): void
    {
        $domain->delete();
        $this->audit->record(AuditEntry::inTenant($context, 'domain.removed', 'organization_domain', $domain->public_id, before: ['domain' => $domain->domain]));
    }

    /** Checks the TXT record; a verified domain that loses it is unverified again. */
    public function verify(OrganizationDomain $domain): OrganizationDomain
    {
        $found = in_array($domain->verificationRecordValue(), array_map('trim', $this->dns->txt($domain->verificationRecordName())), true);
        $now = Carbon::now();

        $domain->forceFill([
            'status' => $found ? DomainStatus::Verified : ($domain->status === DomainStatus::Verified ? DomainStatus::Failed : $domain->status),
            'verified_at' => $found ? ($domain->verified_at ?? $now) : null,
            'last_checked_at' => $now,
            'last_check_result' => $found ? 'txt_record_found' : 'txt_record_missing',
        ])->save();

        Log::info('domain.verification_checked', ['organization_id' => $domain->organization_id, 'domain_id' => $domain->public_id, 'found' => $found]);

        return $domain;
    }

    /** The active organization a verified custom domain serves, if any. */
    public function resolve(string $host): ?Organization
    {
        $record = OrganizationDomain::query()->withoutGlobalScope('tenant')
            ->where('domain', self::normalize($host))->where('status', DomainStatus::Verified)->first();
        if ($record === null) {
            return null;
        }

        return Organization::query()->whereKey($record->organization_id)->where('status', OrganizationStatus::Active)->first();
    }

    /** Platform hosts and their subdomains cannot be claimed. */
    private function isReserved(string $domain): bool
    {
        $reserved = [...(array) config('ticketos.storefront.hosts'), (string) config('ticketos.storefront.cname_target'), (string) parse_url((string) config('app.url'), PHP_URL_HOST)];
        foreach (array_filter($reserved) as $host) {
            $host = self::normalize($host);
            if ($domain === $host || str_ends_with($domain, '.'.$host)) {
                return true;
            }
        }

        return false;
    }
}
