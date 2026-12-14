<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\ApiCredentials\Models\ApiCredential;
use App\Domain\ApiCredentials\Services\ApiCredentialService;
use App\Domain\Authorization\Models\Role;
use App\Domain\Authorization\Services\AccessCatalogSynchronizer;
use App\Domain\Authorization\Services\PermissionResolver;
use App\Domain\Organizations\Enums\MembershipKind;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Enums\OrganizationStatus;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Organizations\Services\OrganizationService;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use PragmaRX\Google2FA\Google2FA;

/**
 * Builds synthetic tenants for tests: organizations with an owner, members
 * with roles, platform operators and API keys. All data is synthetic.
 */
trait BuildsTenants
{
    /** Known TOTP secret for synthetic MFA users in tests. */
    protected const MFA_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected function seedAccessCatalog(): void
    {
        app(AccessCatalogSynchronizer::class)->sync();
    }

    /**
     * @return array{0: Organization, 1: User, 2: Membership}
     */
    protected function createOrganization(string $name = 'Org', OrganizationStatus $status = OrganizationStatus::Active): array
    {
        $owner = User::factory()->create();
        $organization = app(OrganizationService::class)->create($owner, ['name' => $name, 'country_code' => 'BE']);
        $organization->forceFill(['status' => $status])->save();

        $membership = Membership::query()->withoutGlobalScope('tenant')
            ->where('organization_id', $organization->id)->where('user_id', $owner->id)->firstOrFail();

        return [$organization->refresh(), $owner, $membership];
    }

    /**
     * @param  list<string>  $roleKeys
     * @return array{0: User, 1: Membership}
     */
    protected function addMember(Organization $organization, array $roleKeys, MembershipKind $kind = MembershipKind::Staff, ?User $user = null, MembershipStatus $status = MembershipStatus::Active): array
    {
        $user ??= User::factory()->create();

        $membership = new Membership;
        $membership->forceFill([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'kind' => $kind,
            'status' => $status,
            'joined_at' => now(),
        ])->save();

        $roleIds = Role::query()->assignableIn($organization)->whereIn('key', $roleKeys)->pluck('id');
        $this->assertCount(count($roleKeys), $roleIds, 'Unknown role key in test setup.');
        $membership->roles()->attach($roleIds);

        return [$user, $membership];
    }

    protected function platformUser(string $roleKey, bool $mfa = true): User
    {
        $factory = User::factory();
        $user = ($mfa ? $factory->withMfa(self::MFA_SECRET) : $factory)->create();
        $user->platformRoles()->attach(Role::query()->platform()->where('key', $roleKey)->value('id'));

        return $user;
    }

    /**
     * Creates an API key for the organization (as its owner would).
     *
     * @param  list<string>  $scopes
     * @return array{0: string, 1: ApiCredential}
     */
    protected function apiKey(Organization $organization, array $scopes, ?Carbon $expiresAt = null): array
    {
        $owner = Membership::query()->withoutGlobalScope('tenant')->where('organization_id', $organization->id)->orderBy('id')->firstOrFail();

        $context = new TenantContext(app(PermissionResolver::class));
        $context->forMember($organization, $owner->user()->firstOrFail(), $owner);

        $result = app(ApiCredentialService::class)->create($context, 'Test key', $scopes, $expiresAt, null);

        return [$result['key'], $result['credential']];
    }

    protected function actingAsUser(User $user): static
    {
        Sanctum::actingAs($user, ['user']);

        return $this;
    }

    protected function currentTotp(string $secret = self::MFA_SECRET): string
    {
        return app(Google2FA::class)->getCurrentOtp($secret);
    }

    protected function orgUrl(Organization $organization, string $path = ''): string
    {
        return '/api/v1/organizations/'.$organization->public_id.($path === '' ? '' : '/'.ltrim($path, '/'));
    }
}
