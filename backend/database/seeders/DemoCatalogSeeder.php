<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Authorization\Services\PermissionResolver;
use App\Domain\Events\Enums\EventStatus;
use App\Domain\Events\Models\Event;
use App\Domain\Events\Services\AccessZoneService;
use App\Domain\Events\Services\EventLifecycle;
use App\Domain\Events\Services\EventService;
use App\Domain\Events\Services\VenueService;
use App\Domain\Marketing\Services\PromotionService;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Ticketing\Services\PriceRuleService;
use App\Domain\Ticketing\Services\TicketTypeService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Sprint 2 demo catalog, built through the real domain services (as the
 * organization owner) so every rule and audit entry applies. Idempotent:
 * skipped when the demo event already exists. Synthetic data only; the
 * presale code is a public local-development value.
 */
final class DemoCatalogSeeder extends Seeder
{
    public const PRESALE_CODE = 'DEMO-PRESALE';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Refusing to run development seeders in production.');
        }

        $orgA = Organization::query()->where('slug', 'demo-festival-a')->first();
        $orgB = Organization::query()->where('slug', 'demo-club-b')->first();
        if ($orgA === null || $orgB === null) {
            $this->command?->warn('Demo organizations missing; run the DatabaseSeeder first.');

            return;
        }
        if (Event::query()->withoutGlobalScope('tenant')->where('organization_id', $orgA->id)->where('slug', 'demo-summer-festival')->exists()) {
            $this->command?->info('Demo catalog already present; skipping.');

            return;
        }

        $this->festivalA($this->ownerContext($orgA));
        $this->clubNightB($this->ownerContext($orgB));

        $this->command?->info('Seeded demo catalog: "Demo Summer Festival" (A, published), "Demo Winter Club Night" (A, draft), "Demo Club Night B" (B, published).');
    }

    private function festivalA(TenantContext $context): void
    {
        $starts = Carbon::now()->addDays(60)->setTime(14, 0)->utc();
        $ends = $starts->copy()->addDays(2)->setTime(22, 0);

        $venue = app(VenueService::class)->create($context, [
            'name' => 'Demo Arena', 'address_line1' => 'Voorbeeldstraat 1', 'postal_code' => '1000', 'city' => 'Brussel',
            'country_code' => 'BE', 'timezone' => 'Europe/Brussels', 'capacity' => 5000,
        ]);

        $event = app(EventService::class)->create($context, [
            'name' => 'Demo Summer Festival', 'slug' => 'demo-summer-festival', 'description' => 'Synthetic demo event for local testing.',
            'starts_at' => $starts, 'ends_at' => $ends, 'doors_open_at' => $starts->copy()->subHour(), 'capacity' => 4000, 'max_tickets_per_order' => 10,
        ], $venue, [
            'nl' => ['name' => 'Demo Zomerfestival', 'description' => 'Synthetisch demo-evenement.'],
            'fr' => ['name' => "Festival d'été démo", 'description' => 'Événement de démonstration synthétique.'],
            'en' => ['name' => 'Demo Summer Festival', 'description' => 'Synthetic demo event.'],
        ]);

        $zones = app(AccessZoneService::class);
        $main = $zones->create($context, $event, ['code' => 'MAIN', 'name' => 'Main area', 'is_default' => true]);
        $vip = $zones->create($context, $event, ['code' => 'VIP', 'name' => 'VIP deck', 'capacity' => 300]);
        $zones->create($context, $event, ['code' => 'BACKSTAGE', 'name' => 'Backstage', 'capacity' => 50]);

        $types = app(TicketTypeService::class);
        $active = ['status' => 'active'];
        $weekend = $types->create($context, $event, [
            ...$active, 'code' => 'WEEKEND', 'name' => 'Weekend pass', 'category' => 'weekend', 'price_minor' => 8900, 'capacity' => 2000,
            'valid_from' => $starts, 'valid_until' => $ends, 'max_per_order' => 6, 'sort_order' => 1,
        ], null, [$main->public_id], ['nl' => ['name' => 'Weekendpas'], 'fr' => ['name' => 'Pass week-end'], 'en' => ['name' => 'Weekend pass']]);
        $types->create($context, $event, [
            ...$active, 'code' => 'DAY1', 'name' => 'Day ticket Saturday', 'category' => 'day', 'price_minor' => 4900, 'capacity' => 800,
            'valid_from' => $starts, 'valid_until' => $starts->copy()->setTime(23, 59), 'sort_order' => 2,
        ], null, [$main->public_id], []);
        $types->create($context, $event, [
            ...$active, 'code' => 'VIP', 'name' => 'VIP weekend', 'category' => 'vip', 'price_minor' => 19900, 'capacity' => 200, 'max_per_order' => 4,
            'personalization_required' => true, 'sort_order' => 3,
        ], ['marketplace', 'organizer_store', 'partner_api', 'box_office'], [$main->public_id, $vip->public_id], []);
        $types->create($context, $event, [
            ...$active, 'code' => 'GROUP4', 'name' => 'Group of 4', 'category' => 'group', 'price_minor' => 29900, 'capacity' => 50, 'admits' => 4, 'max_per_order' => 2, 'sort_order' => 4,
        ], null, [$main->public_id], []);
        $types->create($context, $event, [
            ...$active, 'code' => 'PRESALE', 'name' => 'Fan presale', 'category' => 'presale', 'price_minor' => 5900, 'capacity' => 100,
            'visibility' => 'hidden', 'access_code' => self::PRESALE_CODE, 'max_per_order' => 2, 'sort_order' => 5,
        ], null, [$main->public_id], []);
        $types->create($context, $event, [
            ...$active, 'code' => 'KIDS', 'name' => 'Kids (free registration)', 'category' => 'free_registration', 'price_minor' => 0, 'capacity' => 100, 'max_per_order' => 2, 'sort_order' => 6,
        ], null, [$main->public_id], []);
        // Small stock on purpose: used by the HTTP burst test in SPRINT_2_LOCAL_TESTING.md.
        $types->create($context, $event, [
            ...$active, 'code' => 'LAST10', 'name' => 'Last tickets', 'category' => 'regular', 'price_minor' => 2500, 'capacity' => 10, 'max_per_order' => 2, 'sort_order' => 7,
        ], null, [$main->public_id], []);

        $rules = app(PriceRuleService::class);
        $rules->create($context, $weekend, ['name' => 'Early bird', 'price_minor' => 6900, 'ends_at' => Carbon::now()->addDays(14), 'priority' => 20]);
        $rules->create($context, $weekend, ['name' => 'Late', 'price_minor' => 9900, 'starts_at' => $starts->copy()->subDays(7), 'priority' => 10]);

        app(PromotionService::class)->create($context, [
            'code' => 'DEMO10', 'name' => 'Demo 10 % off', 'discount_type' => 'percentage', 'discount_value' => 1000, 'usage_limit' => 100,
        ], $event, []);

        app(EventLifecycle::class)->transition($context, $event, EventStatus::Published);

        app(EventService::class)->create($context, [
            'name' => 'Demo Winter Club Night', 'starts_at' => Carbon::now()->addDays(120)->setTime(21, 0), 'ends_at' => Carbon::now()->addDays(121)->setTime(4, 0),
        ], $venue, []);
    }

    private function clubNightB(TenantContext $context): void
    {
        $starts = Carbon::now()->addDays(45)->setTime(21, 0)->utc();
        $event = app(EventService::class)->create($context, [
            'name' => 'Demo Club Night B', 'starts_at' => $starts, 'ends_at' => $starts->copy()->addHours(7), 'timezone' => 'Europe/Brussels',
        ], null, []);
        app(TicketTypeService::class)->create($context, $event, [
            'status' => 'active', 'code' => 'ENTRY', 'name' => 'Entry', 'category' => 'standard', 'price_minor' => 1500, 'capacity' => 300,
        ], null, [], []);
        app(EventLifecycle::class)->transition($context, $event, EventStatus::Published);
    }

    private function ownerContext(Organization $organization): TenantContext
    {
        $owner = Membership::query()->withoutGlobalScope('tenant')->where('organization_id', $organization->id)->orderBy('id')->firstOrFail();
        $context = new TenantContext(app(PermissionResolver::class));
        $context->forMember($organization, $owner->user()->firstOrFail(), $owner);

        return $context;
    }
}
