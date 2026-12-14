<?php

declare(strict_types=1);

namespace Tests\Feature\Organizations;

use App\Domain\Authorization\Models\Role;
use App\Domain\Organizations\Enums\InvitationStatus;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Models\Invitation;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Organizations\Notifications\OrganizationInvitationNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

final class InvitationTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private Organization $org;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seedAccessCatalog();
        [$this->org, $this->owner] = $this->createOrganization();
    }

    private function roleId(string $key): string
    {
        return (string) Role::query()->assignableIn($this->org)->where('key', $key)->value('public_id');
    }

    /**
     * Sends an invitation as the owner and returns [invitation id, plaintext token].
     *
     * @return array{0: string, 1: string}
     */
    private function invite(string $email, string $kind = 'staff', array $roles = ['scanner']): array
    {
        $this->actingAsUser($this->owner);
        $id = $this->postJson($this->orgUrl($this->org, 'invitations'), [
            'email' => $email,
            'kind' => $kind,
            'role_ids' => array_map(fn (string $r) => $this->roleId($r), $roles),
        ])->assertCreated()->json('data.id');

        $token = null;
        Notification::assertSentOnDemand(OrganizationInvitationNotification::class, function (OrganizationInvitationNotification $n, array $channels, AnonymousNotifiable $notifiable) use ($email, &$token): bool {
            if ($notifiable->routeNotificationFor('mail') !== strtolower($email)) {
                return false;
            }
            $token = $n->token;

            return true;
        });

        return [$id, (string) $token];
    }

    public function test_full_invite_and_accept_flow(): void
    {
        [$id, $token] = $this->invite('New.Person@Example.test', 'staff', ['scanner', 'event_manager']);

        $invitation = Invitation::query()->where('public_id', $id)->firstOrFail();
        $this->assertSame('new.person@example.test', $invitation->email);
        $this->assertSame(hash('sha256', $token), $invitation->token_hash, 'Only the hash is stored.');
        $this->assertDatabaseMissing('organization_invitations', ['token_hash' => $token]);

        // Mail content carries the token only, never the address.
        Notification::assertSentOnDemand(OrganizationInvitationNotification::class, function (OrganizationInvitationNotification $n) use ($token): bool {
            $mail = $n->toMail(new AnonymousNotifiable);

            return str_contains((string) $mail->actionUrl, urlencode($token)) && ! str_contains((string) $mail->actionUrl, 'example.test');
        });

        // Audit stores a hash of the address, never the address itself.
        $audit = DB::table('audit_logs')->where('action', 'invitation.created')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('new.person', (string) $audit->after_json);
        $this->assertStringContainsString(hash('sha256', 'new.person@example.test'), (string) $audit->after_json);

        $invitee = User::factory()->create(['email' => 'new.person@example.test']);
        $this->actingAsUser($invitee);
        $first = $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertOk();
        $first->assertJsonPath('data.attributes.status', 'active')->assertJsonPath('data.organization.id', $this->org->public_id);
        $this->assertEqualsCanonicalizing(['scanner', 'event_manager'], array_column($first->json('data.attributes.roles'), 'key'));

        // Idempotent repeat: same membership, no duplicate.
        $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertOk()->assertJsonPath('data.id', $first->json('data.id'));
        $this->assertSame(1, Membership::query()->where('user_id', $invitee->id)->count());
        $this->assertSame(InvitationStatus::Accepted, $invitation->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.accepted', 'target_id' => $first->json('data.id')]);

        $this->getJson($this->orgUrl($this->org))->assertOk();
    }

    public function test_invitation_is_bound_to_the_invited_address(): void
    {
        [, $token] = $this->invite('invited@example.test');
        $other = User::factory()->create(['email' => 'someone.else@example.test']);
        $this->actingAsUser($other);

        $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertNotFound()->assertJsonPath('error.code', 'invitation_invalid');
        $this->assertSame(0, Membership::query()->where('user_id', $other->id)->count());
    }

    public function test_unverified_users_cannot_accept(): void
    {
        [, $token] = $this->invite('unverified@example.test');
        $this->actingAsUser(User::factory()->unverified()->create(['email' => 'unverified@example.test']));

        $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertForbidden()->assertJsonPath('error.code', 'email_not_verified');
    }

    public function test_expired_revoked_and_unknown_tokens_get_one_generic_answer(): void
    {
        [$expiredId, $expiredToken] = $this->invite('expired@example.test');
        Invitation::query()->where('public_id', $expiredId)->update(['expires_at' => now()->subMinute()]);

        [$revokedId, $revokedToken] = $this->invite('revoked@example.test');
        $this->postJson($this->orgUrl($this->org, "invitations/{$revokedId}/revoke"))->assertOk()->assertJsonPath('data.attributes.status', 'revoked');
        $this->postJson($this->orgUrl($this->org, "invitations/{$revokedId}/revoke"))->assertConflict()->assertJsonPath('error.code', 'invitation_not_pending');
        $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.revoked', 'target_id' => $revokedId]);

        foreach (['expired@example.test' => $expiredToken, 'revoked@example.test' => $revokedToken, 'nobody@example.test' => str_repeat('x', 64)] as $email => $token) {
            $this->actingAsUser(User::factory()->create(['email' => $email]));
            $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertNotFound()->assertJsonPath('error.code', 'invitation_invalid');
        }
    }

    public function test_duplicate_invitations_and_existing_members_are_refused(): void
    {
        $this->invite('dup@example.test');
        $this->postJson($this->orgUrl($this->org, 'invitations'), ['email' => 'DUP@example.test', 'kind' => 'staff', 'role_ids' => [$this->roleId('scanner')]])
            ->assertConflict()->assertJsonPath('error.code', 'invitation_already_pending');

        $this->postJson($this->orgUrl($this->org, 'invitations'), ['email' => $this->owner->email, 'kind' => 'staff', 'role_ids' => [$this->roleId('scanner')]])
            ->assertConflict()->assertJsonPath('error.code', 'already_member');
    }

    public function test_a_revoked_member_can_be_reinvited_without_old_roles(): void
    {
        [$user, $membership] = $this->addMember($this->org, ['organization_admin']);
        $this->actingAsUser($this->owner);
        $this->deleteJson($this->orgUrl($this->org, "members/{$membership->public_id}"))->assertOk();

        [, $token] = $this->invite($user->email, 'staff', ['scanner']);
        $this->actingAsUser($user);
        $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertOk()
            ->assertJsonPath('data.id', $membership->public_id)
            ->assertJsonPath('data.attributes.roles.0.key', 'scanner')
            ->assertJsonCount(1, 'data.attributes.roles');
        $this->assertSame(MembershipStatus::Active, $membership->refresh()->status);
    }

    public function test_invitation_input_is_validated_and_roles_must_be_assignable(): void
    {
        $this->actingAsUser($this->owner);
        $url = $this->orgUrl($this->org, 'invitations');

        $this->postJson($url, ['email' => 'not-an-email', 'kind' => 'staff', 'role_ids' => [$this->roleId('scanner')]])->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
        $this->postJson($url, ['email' => 'a@example.test', 'kind' => 'overlord', 'role_ids' => [$this->roleId('scanner')]])->assertUnprocessable();
        $this->postJson($url, ['email' => 'a@example.test', 'kind' => 'staff', 'role_ids' => []])->assertUnprocessable();

        // Platform roles and other tenants' custom roles are not assignable.
        $platformRole = (string) Role::query()->platform()->value('public_id');
        $this->postJson($url, ['email' => 'a@example.test', 'kind' => 'staff', 'role_ids' => [$platformRole]])->assertUnprocessable()->assertJsonPath('error.code', 'unknown_role');
    }

    public function test_scanner_cannot_invite_and_admin_cannot_invite_owners(): void
    {
        [$scanner] = $this->addMember($this->org, ['scanner']);
        $this->actingAsUser($scanner);
        $this->postJson($this->orgUrl($this->org, 'invitations'), ['email' => 'x@example.test', 'kind' => 'staff', 'role_ids' => [$this->roleId('scanner')]])->assertForbidden();
        $this->getJson($this->orgUrl($this->org, 'invitations'))->assertForbidden();

        [$admin] = $this->addMember($this->org, ['organization_admin']);
        $this->actingAsUser($admin);
        $this->postJson($this->orgUrl($this->org, 'invitations'), ['email' => 'x@example.test', 'kind' => 'staff', 'role_ids' => [$this->roleId('organization_owner')]])
            ->assertForbidden()->assertJsonPath('error.code', 'privilege_escalation');
        Notification::assertNothingSent();
    }

    public function test_invitations_for_closed_organizations_cannot_be_accepted(): void
    {
        [, $token] = $this->invite('late@example.test');
        $this->org->forceFill(['status' => 'closed'])->save();
        $this->actingAsUser(User::factory()->create(['email' => 'late@example.test']));

        $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertNotFound()->assertJsonPath('error.code', 'invitation_invalid');
    }
}
