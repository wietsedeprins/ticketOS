<?php

declare(strict_types=1);

namespace Tests\Feature\Organizations;

use App\Domain\Organizations\Enums\OrganizationStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

final class OrganizationLifecycleTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
    }

    public function test_verified_user_creates_organization_and_becomes_owner(): void
    {
        $user = User::factory()->create();
        $this->actingAsUser($user);

        $org = $this->postJson('/api/v1/organizations', [
            'name' => 'Synthetic Events', 'country_code' => 'BE', 'vat_number' => 'BE0123456789', 'timezone' => 'Europe/Brussels',
        ])->assertCreated()
            ->assertJsonPath('data.type', 'organization')
            ->assertJsonPath('data.attributes.status', 'pending')
            ->assertJsonPath('data.attributes.slug', 'synthetic-events')
            ->json('data');

        $this->assertArrayNotHasKey('organization_id', $org['attributes']);
        $this->getJson('/api/v1/organizations')->assertOk()->assertJsonPath('data.0.id', $org['id']);

        $me = $this->getJson('/api/v1/me')->assertOk()->json('data.memberships.0');
        $this->assertSame($org['id'], $me['organization']['id']);
        $this->assertContains('organization.close', $me['permissions']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.created', 'target_id' => $org['id']]);
    }

    public function test_unverified_user_cannot_create_organization(): void
    {
        $this->actingAsUser(User::factory()->unverified()->create());

        $this->postJson('/api/v1/organizations', ['name' => 'X Org', 'country_code' => 'BE'])
            ->assertForbidden()->assertJsonPath('error.code', 'email_not_verified');
    }

    public function test_validation_errors_are_reported_per_field(): void
    {
        $this->actingAsUser(User::factory()->create());

        $this->postJson('/api/v1/organizations', ['name' => '', 'country_code' => 'belgium', 'timezone' => 'Mars/Base'])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['name', 'country_code', 'timezone']]]]);
    }

    public function test_owner_updates_profile_and_change_is_audited(): void
    {
        [$org, $owner] = $this->createOrganization('Before');
        $this->actingAsUser($owner);

        $this->patchJson($this->orgUrl($org), ['name' => 'After', 'billing_email' => 'billing@example.test', 'status' => 'active', 'slug' => 'hijack'])
            ->assertOk()->assertJsonPath('data.attributes.name', 'After');

        $org->refresh();
        $this->assertSame('After', $org->name);
        $this->assertNotSame('hijack', $org->slug, 'Slug is not editable via profile update.');

        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.updated', 'target_id' => $org->public_id, 'organization_id' => $org->id]);
    }

    public function test_require_mfa_setting_blocks_members_without_mfa(): void
    {
        [$org, $owner] = $this->createOrganization();
        [$scanner] = $this->addMember($org, ['scanner']);
        $this->actingAsUser($owner);

        $this->putJson($this->orgUrl($org, 'security'), ['require_mfa' => true])->assertOk()->assertJsonPath('data.attributes.security.require_mfa', true);

        $this->actingAsUser($scanner);
        $this->getJson($this->orgUrl($org))->assertForbidden()->assertJsonPath('error.code', 'mfa_enrollment_required');

        $scanner->forceFill(['mfa_enabled' => true, 'mfa_secret' => self::MFA_SECRET])->save();
        $this->getJson($this->orgUrl($org))->assertOk();
    }

    public function test_closing_requires_slug_confirmation_and_removes_member_access(): void
    {
        [$org, $owner] = $this->createOrganization();
        $this->actingAsUser($owner);

        $this->postJson($this->orgUrl($org, 'close'), ['confirm_slug' => 'wrong'])->assertUnprocessable()->assertJsonPath('error.code', 'confirmation_mismatch');
        $this->postJson($this->orgUrl($org, 'close'), ['confirm_slug' => $org->slug])->assertOk()->assertJsonPath('data.attributes.status', 'closed');

        $this->getJson($this->orgUrl($org))->assertForbidden()->assertJsonPath('error.code', 'organization_inactive');
        $this->assertDatabaseHas('organizations', ['id' => $org->id]);
    }

    public function test_admin_cannot_close_the_organization(): void
    {
        [$org] = $this->createOrganization();
        [$admin] = $this->addMember($org, ['organization_admin']);
        $this->actingAsUser($admin);

        $this->postJson($this->orgUrl($org, 'close'), ['confirm_slug' => $org->slug])->assertForbidden();
        $this->assertSame(OrganizationStatus::Active, $org->refresh()->status);
    }

    public function test_platform_suspension_blocks_members(): void
    {
        [$org, $owner] = $this->createOrganization();
        $admin = $this->platformUser('platform_superadmin');
        $this->actingAsUser($admin);

        $this->putJson('/api/v1/platform/organizations/'.$org->public_id.'/status', ['status' => 'suspended', 'reason' => 'Fraud investigation case 42'])
            ->assertOk()->assertJsonPath('data.attributes.status', 'suspended');
        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.status_changed', 'reason' => 'Fraud investigation case 42', 'actor_type' => 'platform_operator']);

        $this->actingAsUser($owner);
        $this->getJson($this->orgUrl($org))->assertForbidden()->assertJsonPath('error.code', 'organization_inactive');
    }
}
