<?php

declare(strict_types=1);

namespace App\Domain\ApiCredentials\Services;

use App\Domain\ApiCredentials\Models\ApiCredential;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Tenancy\TenantContext;
use App\Exceptions\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Issues and verifies organization API credentials (ADR-0004).
 *
 * Key format: tkos_<env>_<prefix>_<secret>
 * - prefix (12 chars) is stored in clear for lookup and display;
 * - secret (48 chars, ~285 bits) is stored only as SHA-256 hash. A slow
 *   password hash is unnecessary for random secrets of this entropy and
 *   would make every API request expensive.
 * The full key is returned once, at creation or rotation.
 */
final class ApiCredentialService
{
    private const KEY_PATTERN = '/^tkos_[a-z]+_([A-Za-z0-9]{12})_([A-Za-z0-9]{48})$/';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<string>  $scopes
     * @return array{credential: ApiCredential, key: string}
     */
    public function create(TenantContext $context, string $name, array $scopes, ?Carbon $expiresAt, ?int $rateLimit, ?ApiCredential $rotatedFrom = null): array
    {
        $prefix = Str::random(12);
        $secret = Str::random(48);

        $credential = new ApiCredential;
        $credential->forceFill([
            'organization_id' => $context->organizationId(),
            'name' => $name,
            'key_prefix' => $prefix,
            'secret_hash' => hash('sha256', $secret),
            'scopes_json' => array_values(array_unique($scopes)),
            'rate_limit_per_minute' => $rateLimit,
            'created_by' => $context->user()?->id,
            'rotated_from_id' => $rotatedFrom?->id,
            'expires_at' => $expiresAt,
        ])->save();

        $this->audit->record(AuditEntry::inTenant(
            $context,
            $rotatedFrom === null ? 'api_credential.created' : 'api_credential.rotated',
            'api_credential',
            $credential->public_id,
            $rotatedFrom === null ? null : ['credential_id' => $rotatedFrom->public_id],
            ['name' => $name, 'key_prefix' => $prefix, 'scopes' => $credential->scopes(), 'expires_at' => $expiresAt?->toIso8601String()],
        ));

        $key = sprintf('tkos_%s_%s_%s', config('ticketos.api_credentials.key_environment'), $prefix, $secret);

        return ['credential' => $credential->refresh(), 'key' => $key];
    }

    /**
     * Replaces a credential by a new one with the same name, scopes and
     * limits. The old key keeps working for the grace period (default 0:
     * revoked immediately), so integrations can switch without downtime.
     *
     * @return array{credential: ApiCredential, key: string}
     */
    public function rotate(TenantContext $context, ApiCredential $credential, int $graceMinutes): array
    {
        return DB::transaction(function () use ($context, $credential, $graceMinutes): array {
            /** @var ApiCredential $locked */
            $locked = ApiCredential::query()->whereKey($credential->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isUsable()) {
                throw new ApiException('credential_not_active', __('api_credentials.not_active'), 409);
            }

            $result = $this->create($context, $locked->name, $locked->scopes(), $locked->expires_at, $locked->rate_limit_per_minute, $locked);

            if ($graceMinutes === 0) {
                $locked->forceFill(['revoked_at' => now(), 'revoked_by' => $context->user()?->id])->save();
            } else {
                $graceEnd = now()->addMinutes($graceMinutes);
                $locked->forceFill(['expires_at' => $locked->expires_at?->lt($graceEnd) ? $locked->expires_at : $graceEnd])->save();
            }

            return $result;
        });
    }

    public function revoke(TenantContext $context, ApiCredential $credential): ApiCredential
    {
        return DB::transaction(function () use ($context, $credential): ApiCredential {
            /** @var ApiCredential $locked */
            $locked = ApiCredential::query()->whereKey($credential->id)->lockForUpdate()->firstOrFail();

            if ($locked->revoked_at !== null) {
                return $locked; // idempotent
            }

            $locked->forceFill(['revoked_at' => now(), 'revoked_by' => $context->user()?->id])->save();

            $this->audit->record(AuditEntry::inTenant($context, 'api_credential.revoked', 'api_credential', $locked->public_id, ['status' => 'active'], ['status' => 'revoked']));

            return $locked;
        });
    }

    /**
     * Resolves a presented key to a usable credential of an organization
     * that allows access, or null. Constant-time hash comparison.
     */
    public function authenticate(#[\SensitiveParameter] string $key): ?ApiCredential
    {
        if (preg_match(self::KEY_PATTERN, $key, $m) !== 1) {
            return null;
        }

        /** @var ApiCredential|null $credential */
        $credential = ApiCredential::query()->withoutGlobalScope('tenant')->where('key_prefix', $m[1])->first();

        if ($credential === null || ! hash_equals($credential->secret_hash, hash('sha256', $m[2])) || ! $credential->isUsable()) {
            return null;
        }

        /** @var Organization|null $organization */
        $organization = Organization::query()->find($credential->organization_id);

        if ($organization === null || ! $organization->status->allowsMemberAccess()) {
            return null;
        }

        $credential->setRelation('organization', $organization);

        // Throttled write: at most once per minute per credential.
        if ($credential->last_used_at === null || $credential->last_used_at->lt(now()->subMinute())) {
            ApiCredential::query()->withoutGlobalScope('tenant')->whereKey($credential->id)->update(['last_used_at' => now()]);
        }

        return $credential;
    }
}
