<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Services;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Authorization\Services\RoleAssignmentService;
use App\Domain\Identity\EmailAddress;
use App\Domain\Organizations\Enums\InvitationStatus;
use App\Domain\Organizations\Enums\MembershipKind;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Models\Invitation;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Organizations\Notifications\OrganizationInvitationNotification;
use App\Domain\Tenancy\TenantContext;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Invitation lifecycle: create -> (accept | revoke | expire).
 *
 * The plaintext token is only in the e-mail; the database stores its
 * SHA-256 hash. Accepting requires a logged-in user with a verified e-mail
 * address equal to the invited address, and is idempotent and safe against
 * concurrent double-acceptance (row lock on the invitation).
 */
final class InvitationService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RoleAssignmentService $roles,
    ) {}

    /**
     * @param  list<string>  $rolePublicIds
     */
    public function invite(TenantContext $context, string $email, MembershipKind $kind, array $rolePublicIds): Invitation
    {
        $email = EmailAddress::normalize($email);
        $organization = $context->organization();

        $roles = $this->roles->resolveAssignableRoles($context, $rolePublicIds);
        $this->roles->assertActorMayGrant($context, $roles);

        return DB::transaction(function () use ($context, $email, $kind, $roles, $organization): Invitation {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->first();

            $existingMember = Membership::query()
                ->whereHas('user', static fn ($q) => $q->where('email', $email))
                ->where('status', '!=', MembershipStatus::Revoked->value)
                ->exists();

            if ($existingMember) {
                throw new ApiException('already_member', __('organizations.already_member'), 409);
            }

            $pending = Invitation::query()
                ->where('email', $email)
                ->where('status', InvitationStatus::Pending->value)
                ->where('expires_at', '>', now())
                ->exists();

            if ($pending) {
                throw new ApiException('invitation_already_pending', __('organizations.invitation_already_pending'), 409);
            }

            $token = Str::random(64);
            $invitation = new Invitation;
            $invitation->forceFill([
                'organization_id' => $organization->id,
                'email' => $email,
                'kind' => $kind,
                'token_hash' => hash('sha256', $token),
                'status' => InvitationStatus::Pending,
                'invited_by' => $context->user()?->id,
                'expires_at' => now()->addDays((int) config('ticketos.organizations.invitation_ttl_days')),
            ]);

            // Checked on an unsaved model: only kind is needed.
            $this->roles->assertCompatibleWithKind($invitation, $roles);

            $invitation->save();
            $invitation->roles()->sync($roles->pluck('id'));

            $this->audit->record(AuditEntry::inTenant($context, 'invitation.created', 'invitation', $invitation->public_id, after: [
                'kind' => $kind->value,
                'roles' => $roles->pluck('key')->sort()->values()->all(),
                // The invited address is personal data: only a hash is audited.
                'email_hash' => hash('sha256', $email),
            ]));

            DB::afterCommit(static function () use ($email, $organization, $token, $context): void {
                Notification::route('mail', $email)->notify(new OrganizationInvitationNotification(
                    $organization->name,
                    $token,
                    $context->user()?->locale ?? $organization->default_locale,
                ));
            });

            return $invitation->refresh();
        });
    }

    public function revoke(TenantContext $context, Invitation $invitation): Invitation
    {
        return DB::transaction(function () use ($context, $invitation): Invitation {
            /** @var Invitation $locked */
            $locked = Invitation::query()->whereKey($invitation->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== InvitationStatus::Pending) {
                throw new ApiException('invitation_not_pending', __('organizations.invitation_not_pending'), 409);
            }

            $locked->forceFill([
                'status' => InvitationStatus::Revoked,
                'revoked_at' => now(),
                'revoked_by' => $context->user()?->id,
            ])->save();

            $this->audit->record(AuditEntry::inTenant($context, 'invitation.revoked', 'invitation', $locked->public_id, ['status' => 'pending'], ['status' => 'revoked']));

            return $locked;
        });
    }

    /**
     * Accepts an invitation for the authenticated user. Runs without tenant
     * context: the invitation itself (found via its token hash) determines
     * the organization.
     */
    public function accept(User $user, #[\SensitiveParameter] string $token): Membership
    {
        if (! $user->hasVerifiedEmail()) {
            throw new ApiException('email_not_verified', __('auth.email_not_verified'), 403);
        }

        return DB::transaction(function () use ($user, $token): Membership {
            /** @var Invitation|null $invitation */
            $invitation = Invitation::query()
                ->where('token_hash', hash('sha256', $token))
                ->lockForUpdate()
                ->first();

            // Unknown, used, revoked, expired or someone else's invitation:
            // one generic answer, so tokens cannot be probed.
            if ($invitation === null
                || ! hash_equals($invitation->email, EmailAddress::normalize($user->email))) {
                throw $this->invalidInvitation();
            }

            /** @var Membership|null $existing */
            $existing = Membership::query()
                ->where('organization_id', $invitation->organization_id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            // Idempotent: repeating an accept returns the same membership.
            if ($invitation->status === InvitationStatus::Accepted && $existing !== null && $invitation->accepted_by === $user->id) {
                return $existing;
            }

            if (! $invitation->isOpen()) {
                throw $this->invalidInvitation();
            }

            /** @var Organization $organization */
            $organization = Organization::query()->findOrFail($invitation->organization_id);

            if (! $organization->status->allowsMemberAccess()) {
                throw $this->invalidInvitation();
            }

            if ($existing !== null && $existing->status !== MembershipStatus::Revoked) {
                throw new ApiException('already_member', __('organizations.already_member'), 409);
            }

            $membership = $existing ?? new Membership;
            $membership->forceFill([
                'organization_id' => $invitation->organization_id,
                'user_id' => $user->id,
                'kind' => $invitation->kind,
                'status' => MembershipStatus::Active,
                'invited_by' => $invitation->invited_by,
                'joined_at' => now(),
            ])->save();

            // A re-invited (previously revoked) member starts without old roles.
            DB::table('membership_roles')->where('membership_id', $membership->id)->delete();

            foreach ($invitation->roles()->pluck('roles.id') as $roleId) {
                $membership->roles()->attach($roleId, ['assigned_by' => $invitation->invited_by]);
            }

            $invitation->forceFill([
                'status' => InvitationStatus::Accepted,
                'accepted_at' => now(),
                'accepted_by' => $user->id,
            ])->save();

            $this->audit->record(new AuditEntry(
                'invitation.accepted',
                ActorType::User,
                $user->id,
                $invitation->organization_id,
                'membership',
                $membership->public_id,
                after: ['invitation_id' => $invitation->public_id, 'kind' => $invitation->kind->value],
            ));

            return $membership;
        });
    }

    private function invalidInvitation(): ApiException
    {
        return new ApiException('invitation_invalid', __('organizations.invitation_invalid'), 404);
    }
}
