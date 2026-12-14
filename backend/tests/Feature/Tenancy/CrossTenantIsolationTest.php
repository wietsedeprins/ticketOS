<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Domain\ApiCredentials\ApiScope;
use App\Domain\ApiCredentials\Models\ApiCredential;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Authorization\Models\Role;
use App\Domain\Organizations\Enums\MembershipKind;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Models\DataExport;
use App\Domain\Organizations\Models\Invitation;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/**
 * CLAUDE.md §5/§12: organizer A can never read, change, delete or export
 * data of organizer B, whatever IDs are put in the URL, body, query string
 * or headers.
 */
final class CrossTenantIsolationTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $ownerA;

    private User $ownerB;

    private Membership $memberB;

    private Invitation $invitationB;

    private Role $customRoleB;

    private DataExport $exportB;

    private string $credentialB;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        $this->seedAccessCatalog();

        [$this->orgA, $this->ownerA] = $this->createOrganization('Org A');
        [$this->orgB, $this->ownerB] = $this->createOrganization('Org B');
        $this->addMember($this->orgA, ['scanner']);
        [, $this->memberB] = $this->addMember($this->orgB, ['scanner']);

        // Data owned by B, created through B's own API.
        $this->actingAsUser($this->ownerB);
        $scannerRole = Role::query()->assignableIn($this->orgB)->where('key', 'scanner')->firstOrFail();
        $this->postJson($this->orgUrl($this->orgB, 'invitations'), ['email' => 'invitee.b@example.test', 'kind' => 'staff', 'role_ids' => [$scannerRole->public_id]])->assertCreated();
        $this->invitationB = Invitation::query()->withoutGlobalScope('tenant')->where('organization_id', $this->orgB->id)->firstOrFail();
        $roleId = $this->postJson($this->orgUrl($this->orgB, 'roles'), ['name' => 'B only', 'permissions' => ['events.view']])->assertCreated()->json('data.id');
        $this->customRoleB = Role::query()->where('public_id', $roleId)->firstOrFail();
        $this->credentialB = (string) $this->postJson($this->orgUrl($this->orgB, 'api-credentials'), ['name' => 'B key', 'scopes' => [ApiScope::ORGANIZATION_READ]])->assertCreated()->json('data.id');
        $exportId = $this->postJson($this->orgUrl($this->orgB, 'exports/members'))->assertAccepted()->json('data.id');
        $this->exportB = DataExport::query()->withoutGlobalScope('tenant')->where('public_id', $exportId)->firstOrFail();
    }

    /**
     * Every tenant endpoint addressed with B's organization ID by A's owner.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function tenantEndpoints(): array
    {
        return [
            'show organization' => ['GET', ''],
            'update organization' => ['PATCH', ''],
            'security settings' => ['PUT', 'security'],
            'close organization' => ['POST', 'close'],
            'audit log' => ['GET', 'audit-logs'],
            'list members' => ['GET', 'members'],
            'show member' => ['GET', 'members/{member}'],
            'update member' => ['PATCH', 'members/{member}'],
            'revoke member' => ['DELETE', 'members/{member}'],
            'member roles' => ['PUT', 'members/{member}/roles'],
            'list invitations' => ['GET', 'invitations'],
            'create invitation' => ['POST', 'invitations'],
            'revoke invitation' => ['POST', 'invitations/{invitation}/revoke'],
            'list roles' => ['GET', 'roles'],
            'create role' => ['POST', 'roles'],
            'update role' => ['PATCH', 'roles/{role}'],
            'delete role' => ['DELETE', 'roles/{role}'],
            'list api keys' => ['GET', 'api-credentials'],
            'create api key' => ['POST', 'api-credentials'],
            'rotate api key' => ['POST', 'api-credentials/{credential}/rotate'],
            'revoke api key' => ['POST', 'api-credentials/{credential}/revoke'],
            'request export' => ['POST', 'exports/members'],
            'show export' => ['GET', 'exports/{export}'],
            'download export' => ['GET', 'exports/{export}/download'],
        ];
    }

    #[DataProvider('tenantEndpoints')]
    public function test_owner_of_a_gets_404_for_every_endpoint_of_b(string $method, string $path): void
    {
        $this->actingAsUser($this->ownerA);

        $this->json($method, $this->orgUrl($this->orgB, $this->fill($path)), $this->payload())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');

        $this->assertBUnchanged();
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function nestedEndpoints(): array
    {
        return array_filter(self::tenantEndpoints(), static fn (array $e): bool => str_contains($e[1], '{'));
    }

    #[DataProvider('nestedEndpoints')]
    public function test_ids_of_b_inside_a_url_are_not_found(string $method, string $path): void
    {
        $this->actingAsUser($this->ownerA);

        $this->json($method, $this->orgUrl($this->orgA, $this->fill($path)), $this->payload())
            ->assertNotFound();

        $this->assertBUnchanged();
    }

    public function test_organization_id_in_body_query_and_header_is_ignored(): void
    {
        $this->actingAsUser($this->ownerA);
        $headers = ['X-Organization-Id' => $this->orgB->public_id, 'X-Tenant-Id' => $this->orgB->public_id];

        // Body: updates A, never B.
        $this->patchJson($this->orgUrl($this->orgA), ['name' => 'Renamed A', 'organization_id' => $this->orgB->public_id], $headers)
            ->assertOk()->assertJsonPath('data.id', $this->orgA->public_id);
        $this->assertSame('Renamed A', $this->orgA->refresh()->name);
        $this->assertSame('Org B', $this->orgB->refresh()->name);

        // Query string + header: lists only A's members.
        $ids = $this->getJson($this->orgUrl($this->orgA, 'members').'?organization_id='.$this->orgB->public_id.'&filter[organization_id]='.$this->orgB->public_id, $headers)
            ->assertOk()->json('data.*.id');
        $expected = Membership::query()->withoutGlobalScope('tenant')->where('organization_id', $this->orgA->id)->pluck('public_id')->all();
        $this->assertEqualsCanonicalizing($expected, $ids);

        // Body on create: the invitation lands in A.
        $role = Role::query()->assignableIn($this->orgA)->where('key', 'scanner')->firstOrFail();
        $id = $this->postJson($this->orgUrl($this->orgA, 'invitations'), [
            'email' => 'x@example.test', 'kind' => 'staff', 'role_ids' => [$role->public_id], 'organization_id' => $this->orgB->public_id,
        ], $headers)->assertCreated()->json('data.id');
        $this->assertSame($this->orgA->id, Invitation::query()->withoutGlobalScope('tenant')->where('public_id', $id)->value('organization_id'));
    }

    public function test_role_ids_of_b_cannot_be_assigned_in_a(): void
    {
        $this->actingAsUser($this->ownerA);
        [, $memberA] = $this->addMember($this->orgA, ['scanner']);

        $this->putJson($this->orgUrl($this->orgA, 'members/'.$memberA->public_id.'/roles'), ['role_ids' => [$this->customRoleB->public_id]])
            ->assertUnprocessable()->assertJsonPath('error.code', 'unknown_role');

        $this->postJson($this->orgUrl($this->orgA, 'invitations'), ['email' => 'y@example.test', 'kind' => 'staff', 'role_ids' => [$this->customRoleB->public_id]])
            ->assertUnprocessable()->assertJsonPath('error.code', 'unknown_role');
    }

    public function test_listings_and_exports_only_contain_own_tenant_data(): void
    {
        $this->actingAsUser($this->ownerA);

        $this->getJson($this->orgUrl($this->orgA, 'invitations'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->orgUrl($this->orgA, 'api-credentials'))->assertOk()->assertJsonCount(0, 'data');
        $roleIds = $this->getJson($this->orgUrl($this->orgA, 'roles'))->assertOk()->json('data.*.id');
        $this->assertNotContains($this->customRoleB->public_id, $roleIds);

        $auditTargets = $this->getJson($this->orgUrl($this->orgA, 'audit-logs').'?page[limit]=100')->assertOk()->json('data.*.attributes.target_id');
        $this->assertNotContains($this->invitationB->public_id, $auditTargets);
        $this->assertNotContains($this->orgB->public_id, $auditTargets);

        $exportId = $this->postJson($this->orgUrl($this->orgA, 'exports/members'))->assertAccepted()->json('data.id');
        $csv = $this->get($this->orgUrl($this->orgA, 'exports/'.$exportId.'/download'))->assertOk()->streamedContent();

        $this->assertStringContainsString($this->ownerA->email, $csv);
        $this->assertStringNotContainsString($this->ownerB->email, $csv);
        $this->assertStringNotContainsString($this->memberB->user()->value('email'), $csv);

        $path = DataExport::query()->withoutGlobalScope('tenant')->where('public_id', $exportId)->value('storage_path');
        $this->assertStringStartsWith('tenants/'.$this->orgA->public_id.'/exports/', $path);
    }

    public function test_api_key_of_a_cannot_reach_b(): void
    {
        [$keyA] = $this->apiKey($this->orgA, ApiScope::all());

        $this->getJson($this->orgUrl($this->orgB), ['X-API-Key' => $keyA])->assertNotFound();
        $this->getJson($this->orgUrl($this->orgB, 'members'), ['X-API-Key' => $keyA])->assertNotFound();
        $this->getJson($this->orgUrl($this->orgA), ['X-API-Key' => $keyA, 'X-Organization-Id' => $this->orgB->public_id])
            ->assertOk()->assertJsonPath('data.id', $this->orgA->public_id);
    }

    public function test_former_and_suspended_members_lose_access(): void
    {
        [$user, $membership] = $this->addMember($this->orgB, ['organization_admin']);
        $this->actingAsUser($user);
        $this->getJson($this->orgUrl($this->orgB, 'members'))->assertOk();

        $membership->forceFill(['status' => MembershipStatus::Suspended])->save();
        $this->getJson($this->orgUrl($this->orgB, 'members'))->assertForbidden()->assertJsonPath('error.code', 'membership_suspended');

        $membership->forceFill(['status' => MembershipStatus::Revoked])->save();
        $this->getJson($this->orgUrl($this->orgB, 'members'))->assertNotFound();
    }

    public function test_partner_of_a_has_no_access_to_b(): void
    {
        [$partner] = $this->addMember($this->orgA, ['external_partner'], MembershipKind::Partner);
        $this->actingAsUser($partner);

        $this->getJson($this->orgUrl($this->orgB))->assertNotFound();
        $this->getJson($this->orgUrl($this->orgA))->assertOk();
    }

    public function test_tenant_context_does_not_leak_between_requests(): void
    {
        $this->actingAsUser($this->ownerA);
        $this->getJson($this->orgUrl($this->orgA, 'members'))->assertOk();

        $this->actingAsUser($this->ownerB);
        $this->getJson($this->orgUrl($this->orgB, 'members'))->assertOk()
            ->assertJsonMissing(['id' => Membership::query()->withoutGlobalScope('tenant')->where('organization_id', $this->orgA->id)->value('public_id')]);

        // Outside a request no tenant filter is active.
        $this->assertSame(4, Membership::query()->count());
    }

    private function fill(string $path): string
    {
        return strtr($path, [
            '{member}' => $this->memberB->public_id,
            '{invitation}' => $this->invitationB->public_id,
            '{role}' => $this->customRoleB->public_id,
            '{credential}' => $this->credentialB,
            '{export}' => $this->exportB->public_id,
        ]);
    }

    /**
     * A payload that would be valid for most mutating endpoints.
     *
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'name' => 'Hijacked', 'status' => 'suspended', 'role_ids' => [], 'require_mfa' => true,
            'confirm_slug' => $this->orgB->slug, 'email' => 'attacker@example.test', 'kind' => 'staff',
            'permissions' => ['events.view'], 'scopes' => [ApiScope::ORGANIZATION_READ],
        ];
    }

    private function assertBUnchanged(): void
    {
        $this->orgB->refresh();
        $this->assertSame('Org B', $this->orgB->name);
        $this->assertSame('active', $this->orgB->status->value);
        $this->assertFalse($this->orgB->requiresMfa());
        $this->assertSame(MembershipStatus::Active, $this->memberB->refresh()->status);
        $this->assertSame('pending', $this->invitationB->refresh()->status->value);
        $this->assertSame('B only', $this->customRoleB->refresh()->name);
        $this->assertNull(ApiCredential::query()->withoutGlobalScope('tenant')->where('public_id', $this->credentialB)->value('revoked_at'));
        $this->assertSame(1, Invitation::query()->withoutGlobalScope('tenant')->where('organization_id', $this->orgB->id)->count());
        $this->assertSame(0, AuditLog::query()->where('organization_id', $this->orgB->id)->where('actor_user_id', $this->ownerA->id)->count());
    }
}
