<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Authorization\Models\Role;
use App\Domain\Organizations\Enums\MembershipKind;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Enums\OrganizationStatus;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Organizations\Services\OrganizationService;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Local demo data: two organizations (A and B) with members in several
 * roles, plus a platform superadmin and support agent. Only synthetic data
 * (example.test addresses). The shared password and the TOTP secret are
 * public local-development values, documented in
 * docs/sprints/SPRINT_1_LOCAL_TESTING.md. Refuses to run in production.
 */
final class DatabaseSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'TicketOS-demo-2026';

    /** Base32 TOTP secret of the demo platform accounts (local only). */
    public const DEMO_MFA_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    public function run(OrganizationService $organizations): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Refusing to run development seeders in production.');
        }

        $this->call(AccessCatalogSeeder::class);

        if (User::query()->where('email', 'owner.a@example.test')->exists()) {
            $this->command?->info('Demo tenants already present; skipping.');
            // Catalog data (Sprint 2) is added to existing demo tenants too.
            $this->call(DemoCatalogSeeder::class);
            $this->call(DemoCommerceSeeder::class);

            return;
        }

        $ownerA = $this->user('Olivia Owner (A)', 'owner.a@example.test');
        $orgA = $organizations->create($ownerA, ['name' => 'Demo Festival A', 'country_code' => 'BE', 'slug' => 'demo-festival-a']);
        $orgA->forceFill(['status' => OrganizationStatus::Active])->save();

        $this->member($orgA, $this->user('Adam Admin (A)', 'admin.a@example.test'), MembershipKind::Staff, ['organization_admin']);
        $this->member($orgA, $this->user('Eva Events (A)', 'events.a@example.test'), MembershipKind::Staff, ['event_manager']);
        $this->member($orgA, $this->user('Sam Scanner (A)', 'scanner.a@example.test'), MembershipKind::Staff, ['scanner']);
        $this->member($orgA, $this->user('Paula Partner (A)', 'partner.a@example.test'), MembershipKind::Partner, ['external_partner']);
        $this->member($orgA, $this->user('Xavier Seller (A)', 'seller.a@example.test'), MembershipKind::ExternalSeller, ['ticket_seller']);

        $ownerB = $this->user('Bram Owner (B)', 'owner.b@example.test');
        $orgB = $organizations->create($ownerB, ['name' => 'Demo Club B', 'country_code' => 'BE', 'slug' => 'demo-club-b']);
        $orgB->forceFill(['status' => OrganizationStatus::Active])->save();

        $superadmin = $this->user('Platform Superadmin', 'superadmin@example.test', mfa: true);
        $superadmin->platformRoles()->attach(Role::query()->platform()->where('key', 'platform_superadmin')->value('id'));

        $support = $this->user('Platform Support', 'support@example.test', mfa: true);
        $support->platformRoles()->attach(Role::query()->platform()->where('key', 'support_agent')->value('id'));

        $this->command?->info('Seeded demo organizations A and B and platform accounts (password: '.self::DEMO_PASSWORD.').');

        $this->call(DemoCatalogSeeder::class);
        $this->call(DemoCommerceSeeder::class);
    }

    private function user(string $name, string $email, bool $mfa = false): User
    {
        $factory = User::factory()->state(['name' => $name, 'email' => $email, 'password' => self::DEMO_PASSWORD]);

        return ($mfa ? $factory->withMfa(self::DEMO_MFA_SECRET) : $factory)->create();
    }

    /**
     * @param  list<string>  $roleKeys
     */
    private function member(Organization $organization, User $user, MembershipKind $kind, array $roleKeys): void
    {
        $membership = new Membership;
        $membership->forceFill([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'kind' => $kind,
            'status' => MembershipStatus::Active,
            'joined_at' => now(),
        ])->save();

        $roleIds = Role::query()->assignableIn($organization)->whereIn('key', $roleKeys)->pluck('id');
        $membership->roles()->attach($roleIds);
    }
}
