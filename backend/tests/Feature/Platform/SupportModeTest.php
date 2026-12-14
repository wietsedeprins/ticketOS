<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Organizations\Models\Organization;
use App\Domain\SupportAccess\Models\SupportSession;
use App\Domain\SupportAccess\SupportSessionStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

final class SupportModeTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private const REASON = 'Customer ticket #4711: cannot invite staff';

    private Organization $orgA;

    private Organization $orgB;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
        [$this->orgA] = $this->createOrganization('Org A');
        [$this->orgB] = $this->createOrganization('Org B');
        $this->agent = $this->platformUser('support_agent');
    }

    private function start(string $level = 'read_only', ?Organization $org = null, int $minutes = 30): string
    {
        $this->actingAsUser($this->agent);

        return $this->postJson('/api/v1/platform/support-sessions', [
            'organization_id' => ($org ?? $this->orgA)->public_id,
            'reason' => self::REASON,
            'access_level' => $level,
            'duration_minutes' => $minutes,
        ])->assertCreated()->json('data.id');
    }

    /** @return array<string, string> */
    private function support(string $sessionId): array
    {
        return ['X-Support-Session' => $sessionId];
    }

    public function test_starting_requires_permission_mfa_and_a_reason(): void
    {
        $url = '/api/v1/platform/support-sessions';
        $payload = ['organization_id' => $this->orgA->public_id, 'reason' => self::REASON, 'access_level' => 'read_only'];

        // Organization members without a platform role.
        [, $owner] = [null, $this->orgA->memberships()->firstOrFail()->user()->firstOrFail()];
        $this->actingAsUser($owner);
        $this->postJson($url, $payload)->assertForbidden();

        // Platform role without support permission.
        $this->actingAsUser($this->platformUser('technical_operator'));
        $this->postJson($url, $payload)->assertForbidden();

        // Support agent without MFA.
        $this->actingAsUser($this->platformUser('support_agent', mfa: false));
        $this->postJson($url, $payload)->assertForbidden()->assertJsonPath('error.code', 'mfa_enrollment_required');

        $this->actingAsUser($this->agent);
        $this->postJson($url, ['reason' => 'too short'] + $payload)->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
        $this->postJson($url, ['access_level' => 'god_mode'] + $payload)->assertUnprocessable();
        $this->postJson($url, ['duration_minutes' => 600] + $payload)->assertUnprocessable();
        $this->postJson($url, ['organization_id' => '01JAAAAAAAAAAAAAAAAAAAAAAA'] + $payload)->assertNotFound();

        $response = $this->postJson($url, $payload)->assertCreated();
        $response->assertJsonPath('data.attributes.status', 'active')->assertJsonPath('data.attributes.access_level', 'read_only');
        $this->postJson($url, $payload)->assertConflict()->assertJsonPath('error.code', 'support_session_already_active');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'support_session.started',
            'organization_id' => $this->orgA->id,
            'actor_type' => 'platform_operator',
            'actor_user_id' => $this->agent->id,
            'reason' => self::REASON,
        ]);
    }

    public function test_session_duration_is_capped_to_the_configured_maximum(): void
    {
        $id = $this->start(minutes: 120);
        $session = SupportSession::query()->where('public_id', $id)->firstOrFail();

        $this->assertLessThanOrEqual(config('ticketos.support.max_minutes') * 60, $session->started_at->diffInSeconds($session->expires_at));
    }

    public function test_read_only_session_can_read_but_not_write_and_every_request_is_audited(): void
    {
        $id = $this->start('read_only');
        $session = SupportSession::query()->where('public_id', $id)->firstOrFail();

        $this->getJson($this->orgUrl($this->orgA), $this->support($id))->assertOk()
            ->assertHeader('X-TicketOS-Support-Session', $id)
            ->assertHeader('X-TicketOS-Support-Expires-At', $session->expires_at->toIso8601String());
        $this->getJson($this->orgUrl($this->orgA, 'members'), $this->support($id))->assertOk();

        $this->patchJson($this->orgUrl($this->orgA), ['name' => 'Hijacked'], $this->support($id))->assertForbidden();
        $this->postJson($this->orgUrl($this->orgA, 'exports/members'), [], $this->support($id))->assertForbidden();
        $this->postJson($this->orgUrl($this->orgA, 'api-credentials'), ['name' => 'Backdoor', 'scopes' => ['organization:read']], $this->support($id))->assertForbidden();
        $this->assertSame('Org A', $this->orgA->refresh()->name);

        $audited = DB::table('audit_logs')->where('action', 'support.request')->where('support_session_id', $session->id)->get();
        $this->assertCount(5, $audited, 'Every support request, allowed or denied, is audited.');
        $this->assertSame([200, 200, 403, 403, 403], $audited->map(fn ($row) => json_decode((string) $row->after_json, true)['status'])->all());
        $this->assertTrue($audited->every(fn ($row) => (int) $row->organization_id === $this->orgA->id && (int) $row->actor_user_id === $this->agent->id));
    }

    public function test_read_write_session_can_change_allowed_data_and_writes_carry_the_session(): void
    {
        $id = $this->start('read_write');
        $session = SupportSession::query()->where('public_id', $id)->firstOrFail();

        $this->patchJson($this->orgUrl($this->orgA), ['name' => 'Fixed by support'], $this->support($id))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.updated', 'support_session_id' => $session->id, 'actor_type' => 'platform_operator']);

        // Finance, API key management and exports stay out of reach.
        $this->postJson($this->orgUrl($this->orgA, 'api-credentials'), ['name' => 'Backdoor', 'scopes' => ['organization:read']], $this->support($id))->assertForbidden();
        $this->postJson($this->orgUrl($this->orgA, 'exports/members'), [], $this->support($id))->assertForbidden();
        $this->postJson($this->orgUrl($this->orgA, 'close'), ['confirm_slug' => $this->orgA->slug], $this->support($id))->assertForbidden();
    }

    public function test_session_is_bound_to_operator_and_organization(): void
    {
        $id = $this->start('read_only');

        // Same session against another organization: indistinguishable from unknown.
        $this->getJson($this->orgUrl($this->orgB), $this->support($id))->assertNotFound();

        // Another operator cannot use or end someone else's session.
        $other = $this->platformUser('support_agent');
        $this->actingAsUser($other);
        $this->getJson($this->orgUrl($this->orgA), $this->support($id))->assertNotFound();
        $this->postJson("/api/v1/platform/support-sessions/{$id}/end")->assertNotFound();
        $this->getJson('/api/v1/platform/support-sessions')->assertOk()->assertJsonCount(0, 'data');

        // Without the header a platform operator has no tenant access at all.
        $this->actingAsUser($this->agent);
        $this->getJson($this->orgUrl($this->orgA))->assertNotFound();
    }

    public function test_expired_session_is_refused_and_closed_with_audit(): void
    {
        $id = $this->start('read_only', minutes: 5);
        $this->travel(6)->minutes();

        $this->getJson($this->orgUrl($this->orgA), $this->support($id))->assertForbidden()
            ->assertJsonPath('error.code', 'support_session_expired')
            ->assertJsonPath('error.details.status', 'expired');

        $session = SupportSession::query()->where('public_id', $id)->firstOrFail();
        $this->assertSame(SupportSessionStatus::Expired, $session->status);
        $this->assertTrue($session->ended_at->equalTo($session->expires_at));
        $this->assertDatabaseHas('audit_logs', ['action' => 'support_session.expired', 'target_id' => $id, 'actor_type' => 'system']);
    }

    public function test_expire_command_closes_stale_sessions(): void
    {
        $id = $this->start('read_only', minutes: 5);
        $live = $this->start('read_only', $this->orgB, 60);
        $this->travel(10)->minutes();

        $this->artisan('ticketos:support-expire')->assertSuccessful();

        $this->assertSame(SupportSessionStatus::Expired, SupportSession::query()->where('public_id', $id)->value('status'));
        $this->assertSame(SupportSessionStatus::Active, SupportSession::query()->where('public_id', $live)->value('status'));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'support_session.expired')->count());
    }

    public function test_ending_a_session_is_idempotent_and_blocks_further_use(): void
    {
        $id = $this->start('read_only');

        $this->postJson("/api/v1/platform/support-sessions/{$id}/end")->assertOk()->assertJsonPath('data.attributes.status', 'ended');
        $this->postJson("/api/v1/platform/support-sessions/{$id}/end")->assertOk()->assertJsonPath('data.attributes.status', 'ended');
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'support_session.ended')->count());

        $this->getJson($this->orgUrl($this->orgA), $this->support($id))->assertForbidden()->assertJsonPath('error.code', 'support_session_expired');
    }

    public function test_losing_the_platform_role_ends_access_immediately(): void
    {
        $id = $this->start('read_write');
        $this->agent->platformRoles()->detach();

        $this->getJson($this->orgUrl($this->orgA), $this->support($id))->assertForbidden();
    }

    public function test_organization_sees_support_activity_in_its_audit_log(): void
    {
        $id = $this->start('read_only');
        $this->getJson($this->orgUrl($this->orgA), $this->support($id))->assertOk();

        $owner = $this->orgA->memberships()->firstOrFail()->user()->firstOrFail();
        $this->actingAsUser($owner);
        $entries = collect($this->getJson($this->orgUrl($this->orgA, 'audit-logs'))->assertOk()->json('data'));

        $started = $entries->firstWhere('attributes.action', 'support_session.started');
        $this->assertNotNull($started);
        $this->assertSame($id, $started['attributes']['support_session']);
        $this->assertSame(self::REASON, $started['attributes']['reason']);
        $this->assertNotNull($entries->firstWhere('attributes.action', 'support.request'));

        // Org B's log contains nothing about this session.
        $ownerB = $this->orgB->memberships()->firstOrFail()->user()->firstOrFail();
        $this->actingAsUser($ownerB);
        $this->assertStringNotContainsString($id, $this->getJson($this->orgUrl($this->orgB, 'audit-logs'))->assertOk()->getContent());
    }
}
