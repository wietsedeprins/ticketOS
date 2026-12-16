<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Domain\Audit\ActorType;
use App\Domain\Events\Enums\EventStatus;
use App\Domain\Events\Models\Event;
use App\Domain\Events\Services\EventLifecycle;
use App\Domain\Inventory\Data\ReservationActor;
use App\Domain\Inventory\Data\ReservationRequest;
use App\Domain\Inventory\Models\Reservation;
use App\Domain\Inventory\Services\ReservationService;
use App\Domain\Marketing\Services\PromotionService;
use App\Domain\Organizations\Enums\OrganizationStatus;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Ticketing\Enums\SalesChannelType;
use App\Domain\Ticketing\Enums\TicketCategory;
use App\Domain\Ticketing\Enums\TicketTypeStatus;
use App\Domain\Ticketing\Models\TicketType;
use App\Domain\Ticketing\Services\PriceRuleService;
use App\Domain\Ticketing\Services\SalesChannelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/**
 * Business rules of the reservation engine: sales windows, event status,
 * order limits, access codes, channels, price phases and promotions.
 */
final class ReservationRulesTest extends TestCase
{
    use BuildsCatalog, BuildsTenants, RefreshDatabase;

    private Organization $org;

    private string $key;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
        [$this->org] = $this->createOrganization('Org A');
        [$this->key] = $this->apiKey($this->org, ['orders:create', 'orders:read']);
    }

    /**
     * @param  array<string, int>  $items
     * @param  array<string, mixed>  $extra
     */
    private function reserve(Event $event, array $items, array $extra = []): TestResponse
    {
        return $this->postJson(
            $this->orgUrl($this->org, 'reservations'),
            $this->reservationPayload($event, $items, $extra),
            ['X-API-Key' => $this->key, 'Idempotency-Key' => 'rules-key-'.(++$this->sequence)],
        );
    }

    private function assertNothingHeld(TicketType ...$types): void
    {
        foreach ($types as $type) {
            $this->assertSame(0, $this->stock($type)['reserved'], "Stock of {$type->code} must be untouched.");
        }
        $this->assertSame(0, Reservation::query()->withoutGlobalScope('tenant')->count());
    }

    public function test_draft_and_paused_events_are_not_on_sale(): void
    {
        $event = $this->makeEvent($this->org);
        $type = $this->makeTicketType($this->org, $event);
        $this->reserve($event, [$type->public_id => 1])->assertStatus(409)->assertJsonPath('error.code', 'event_not_on_sale');

        $this->publish($this->org, $event);
        app(EventLifecycle::class)->transition($this->ownerContext($this->org), $event, EventStatus::SalesPaused);
        $this->reserve($event, [$type->public_id => 1])->assertStatus(409)->assertJsonPath('error.code', 'event_not_on_sale');

        app(EventLifecycle::class)->transition($this->ownerContext($this->org), $event, EventStatus::Published);
        $this->reserve($event, [$type->public_id => 1])->assertCreated();
    }

    public function test_event_sales_window_is_enforced(): void
    {
        $event = $this->makeEvent($this->org, ['sales_starts_at' => Carbon::now()->addDay(), 'sales_ends_at' => Carbon::now()->addDays(2)]);
        $type = $this->makeTicketType($this->org, $event);
        $this->publish($this->org, $event);

        $this->reserve($event, [$type->public_id => 1])->assertStatus(409)->assertJsonPath('error.code', 'sales_window_closed');

        $this->travel(1)->days();
        $this->travel(1)->minutes();
        $this->reserve($event, [$type->public_id => 1])->assertCreated();

        $this->travel(2)->days();
        $this->reserve($event, [$type->public_id => 1])->assertStatus(409)->assertJsonPath('error.code', 'sales_window_closed');
    }

    public function test_ticket_type_sales_window_is_enforced(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 10, ['sales_starts_at' => Carbon::now()->subDays(5), 'sales_ends_at' => Carbon::now()->subDay()]);

        $this->reserve($event, [$type->public_id => 1])->assertStatus(409)->assertJsonPath('error.code', 'sales_window_closed');
        $this->assertNothingHeld($type);
    }

    public function test_ended_event_refuses_reservations(): void
    {
        [$event, $type] = $this->eventOnSale($this->org);
        $this->travel(32)->days();

        $this->reserve($event, [$type->public_id => 1])->assertStatus(409)->assertJsonPath('error.code', 'sales_window_closed');
    }

    public function test_suspended_organization_cannot_sell(): void
    {
        [$event, $type] = $this->eventOnSale($this->org);
        $this->org->forceFill(['status' => OrganizationStatus::Suspended])->save();

        // Suspended tenants lose API access entirely (Sprint 1), so test the engine directly.
        $this->expectExceptionMessage(__('inventory.organization_not_active'));
        app(ReservationService::class)->reserve(new ReservationRequest(
            $event,
            app(SalesChannelService::class)->resolveForActor($this->org->id, [SalesChannelType::PartnerApi], null),
            [$type->public_id => 1],
            new ReservationActor(ActorType::System),
            'suspended-key-1',
        ));
    }

    public function test_per_ticket_type_minimum_and_maximum(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 50, ['min_per_order' => 2, 'max_per_order' => 4]);

        $this->reserve($event, [$type->public_id => 1])->assertStatus(422)->assertJsonPath('error.code', 'quantity_below_minimum');
        $this->reserve($event, [$type->public_id => 5])->assertStatus(422)->assertJsonPath('error.code', 'quantity_above_maximum');
        $this->assertNothingHeld($type);

        $this->reserve($event, [$type->public_id => 4])->assertCreated();
    }

    public function test_event_order_limit_counts_all_items(): void
    {
        $event = $this->makeEvent($this->org, ['max_tickets_per_order' => 5]);
        $a = $this->makeTicketType($this->org, $event, ['max_per_order' => 5]);
        $b = $this->makeTicketType($this->org, $event, ['max_per_order' => 5]);
        $this->publish($this->org, $event);

        $this->reserve($event, [$a->public_id => 3, $b->public_id => 3])
            ->assertStatus(422)->assertJsonPath('error.code', 'order_limit_exceeded');
        $this->assertNothingHeld($a, $b);

        $this->reserve($event, [$a->public_id => 3, $b->public_id => 2])->assertCreated();
    }

    public function test_quantity_above_global_cap_is_a_validation_error(): void
    {
        [$event, $type] = $this->eventOnSale($this->org);

        $this->reserve($event, [$type->public_id => 101])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->reserve($event, [$type->public_id => 0])->assertStatus(422);
        $this->reserve($event, [$type->public_id => -3])->assertStatus(422);
        $this->assertNothingHeld($type);
    }

    public function test_draft_and_paused_ticket_types(): void
    {
        $event = $this->makeEvent($this->org);
        $active = $this->makeTicketType($this->org, $event);
        $draft = $this->makeTicketType($this->org, $event, ['status' => TicketTypeStatus::Draft->value]);
        $paused = $this->makeTicketType($this->org, $event, ['status' => TicketTypeStatus::Paused->value]);
        $this->publish($this->org, $event);

        $this->reserve($event, [$draft->public_id => 1])->assertStatus(422)->assertJsonPath('error.code', 'ticket_type_unavailable');
        $this->reserve($event, [$paused->public_id => 1])->assertStatus(409)->assertJsonPath('error.code', 'ticket_type_not_on_sale');
        // All-or-nothing: one bad line holds nothing.
        $this->reserve($event, [$active->public_id => 1, $paused->public_id => 1])->assertStatus(409);
        $this->assertNothingHeld($active, $paused, $draft);
    }

    public function test_presale_access_code_unlocks_ticket_type(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 10, ['category' => TicketCategory::Presale->value, 'visibility' => 'hidden', 'access_code' => 'Early-Fans']);

        $this->reserve($event, [$type->public_id => 1])->assertStatus(422)->assertJsonPath('error.code', 'ticket_type_unavailable');
        $this->reserve($event, [$type->public_id => 1], ['access_code' => 'wrong-code'])->assertStatus(422)->assertJsonPath('error.code', 'ticket_type_unavailable');
        $this->assertNothingHeld($type);

        // Case-insensitive and trimmed.
        $this->reserve($event, [$type->public_id => 1], ['access_code' => '  early-fans '])->assertCreated();
        $this->assertNotSame('Early-Fans', DB::table('ticket_types')->where('id', $type->id)->value('access_code_hash'));
    }

    public function test_membership_requires_its_code(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 10, ['category' => TicketCategory::Membership->value, 'access_code' => 'MEMBER2027']);

        $this->reserve($event, [$type->public_id => 1])->assertStatus(422);
        $this->reserve($event, [$type->public_id => 1], ['access_code' => 'member2027'])->assertCreated();
    }

    public function test_ticket_type_limited_to_other_channels(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 10);
        $storeOnly = $this->makeTicketType($this->org, $event, [], ['organizer_store']);

        $this->reserve($event, [$storeOnly->public_id => 1])->assertStatus(422)->assertJsonPath('error.code', 'ticket_type_not_in_channel');
        $this->reserve($event, [$type->public_id => 1])->assertCreated()->assertJsonPath('data.attributes.sales_channel', 'partner_api');
        // An API key cannot pick a storefront channel.
        $this->reserve($event, [$type->public_id => 1], ['sales_channel' => 'organizer_store'])
            ->assertForbidden()->assertJsonPath('error.code', 'sales_channel_not_allowed');
        $this->reserve($event, [$type->public_id => 1], ['sales_channel' => 'does_not_exist'])
            ->assertForbidden()->assertJsonPath('error.code', 'sales_channel_not_allowed');
    }

    public function test_inactive_channel_refuses_sales(): void
    {
        [$event, $type] = $this->eventOnSale($this->org);
        DB::table('sales_channels')->where('organization_id', $this->org->id)->where('key', 'partner_api')->update(['status' => 'inactive']);

        $this->reserve($event, [$type->public_id => 1], ['sales_channel' => 'partner_api'])
            ->assertStatus(409)->assertJsonPath('error.code', 'sales_channel_inactive');
        $this->assertNothingHeld($type);
    }

    public function test_price_phases_set_the_unit_price(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 100, ['price_minor' => 3000]);
        $context = $this->ownerContext($this->org);
        app(PriceRuleService::class)->create($context, $type, ['name' => 'Early bird', 'price_minor' => 2000, 'ends_at' => Carbon::now()->addDays(2), 'priority' => 10]);
        app(PriceRuleService::class)->create($context, $type, ['name' => 'Late', 'price_minor' => 3500, 'starts_at' => Carbon::now()->addDays(20), 'priority' => 5]);

        $this->reserve($event, [$type->public_id => 2])->assertCreated()
            ->assertJsonPath('data.attributes.items.0.unit_price_minor', 2000)->assertJsonPath('data.attributes.total_minor', 4000);

        $this->travel(5)->days();
        $this->reserve($event, [$type->public_id => 1])->assertCreated()->assertJsonPath('data.attributes.items.0.unit_price_minor', 3000);

        $this->travel(20)->days();
        $this->reserve($event, [$type->public_id => 1])->assertCreated()->assertJsonPath('data.attributes.items.0.unit_price_minor', 3500);
    }

    public function test_free_registration_costs_nothing(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 10, ['category' => TicketCategory::FreeRegistration->value, 'price_minor' => 0]);

        $this->reserve($event, [$type->public_id => 2])->assertCreated()->assertJsonPath('data.attributes.total_minor', 0);
    }

    public function test_percentage_promotion_rounds_half_up_per_line(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 100, ['price_minor' => 1999]);
        app(PromotionService::class)->create($this->ownerContext($this->org), [
            'code' => 'save12', 'name' => 'Twelve and a half', 'discount_type' => 'percentage', 'discount_value' => 1250,
        ], null, []);

        // 3 × 1999 = 5997; 12.5 % = 749.625 → 750.
        $this->reserve($event, [$type->public_id => 3], ['promotion_code' => 'SAVE12'])->assertCreated()
            ->assertJsonPath('data.attributes.subtotal_minor', 5997)
            ->assertJsonPath('data.attributes.discount_minor', 750)
            ->assertJsonPath('data.attributes.total_minor', 5247)
            ->assertJsonPath('data.attributes.promotion_code', 'SAVE12');
    }

    public function test_fixed_promotion_never_exceeds_the_price(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 100, ['price_minor' => 500]);
        app(PromotionService::class)->create($this->ownerContext($this->org), [
            'code' => 'BIGFIX', 'name' => 'Big fixed', 'discount_type' => 'fixed_per_ticket', 'discount_value' => 800,
        ], $event, []);

        $this->reserve($event, [$type->public_id => 2], ['promotion_code' => 'bigfix'])->assertCreated()
            ->assertJsonPath('data.attributes.discount_minor', 1000)
            ->assertJsonPath('data.attributes.total_minor', 0);
    }

    public function test_promotion_limited_to_some_ticket_types(): void
    {
        $event = $this->makeEvent($this->org);
        $regular = $this->makeTicketType($this->org, $event, ['price_minor' => 1000]);
        $vip = $this->makeTicketType($this->org, $event, ['price_minor' => 5000, 'category' => TicketCategory::Vip->value]);
        $this->publish($this->org, $event);
        app(PromotionService::class)->create($this->ownerContext($this->org), [
            'code' => 'VIPONLY', 'name' => 'VIP', 'discount_type' => 'percentage', 'discount_value' => 1000,
        ], $event, [$vip->public_id]);

        $this->reserve($event, [$regular->public_id => 1], ['promotion_code' => 'VIPONLY'])->assertStatus(422)->assertJsonPath('error.code', 'promotion_invalid');
        $this->reserve($event, [$regular->public_id => 1, $vip->public_id => 1], ['promotion_code' => 'VIPONLY'])->assertCreated()
            ->assertJsonPath('data.attributes.discount_minor', 500)
            ->assertJsonPath('data.attributes.total_minor', 5500);
    }

    public function test_invalid_expired_and_exhausted_promotions(): void
    {
        [$event, $type] = $this->eventOnSale($this->org);
        $service = app(PromotionService::class);
        $context = $this->ownerContext($this->org);
        $service->create($context, ['code' => 'ONCE', 'name' => 'Once', 'discount_type' => 'percentage', 'discount_value' => 500, 'usage_limit' => 1], null, []);
        $service->create($context, ['code' => 'OLD', 'name' => 'Old', 'discount_type' => 'percentage', 'discount_value' => 500, 'ends_at' => Carbon::now()->subDay(), 'starts_at' => Carbon::now()->subDays(3)], null, []);
        $service->create($context, ['code' => 'OFF', 'name' => 'Off', 'discount_type' => 'percentage', 'discount_value' => 500, 'status' => 'inactive'], null, []);

        foreach (['NOPE', 'OLD', 'OFF'] as $code) {
            $this->reserve($event, [$type->public_id => 1], ['promotion_code' => $code])->assertStatus(422)->assertJsonPath('error.code', 'promotion_invalid');
        }
        $this->assertNothingHeld($type);

        $first = $this->reserve($event, [$type->public_id => 1], ['promotion_code' => 'ONCE'])->assertCreated()->json('data.id');
        $this->reserve($event, [$type->public_id => 1], ['promotion_code' => 'ONCE'])->assertStatus(409)->assertJsonPath('error.code', 'promotion_exhausted');
        $this->assertSame(1, $this->stock($type)['reserved']);

        // Releasing gives the use back.
        $this->deleteJson($this->orgUrl($this->org, 'reservations/'.$first), [], ['X-API-Key' => $this->key])->assertOk();
        $this->assertSame(0, (int) DB::table('promotions')->where('code', 'ONCE')->value('usage_count'));
        $this->reserve($event, [$type->public_id => 1], ['promotion_code' => 'ONCE'])->assertCreated();
    }

    public function test_promotion_of_another_organization_is_unknown(): void
    {
        [$orgB] = $this->createOrganization('Org B');
        app(PromotionService::class)->create($this->ownerContext($orgB), ['code' => 'BCODE', 'name' => 'B', 'discount_type' => 'percentage', 'discount_value' => 5000], null, []);
        [$event, $type] = $this->eventOnSale($this->org);

        $this->reserve($event, [$type->public_id => 1], ['promotion_code' => 'BCODE'])->assertStatus(422)->assertJsonPath('error.code', 'promotion_invalid');
    }

    public function test_cancelling_an_event_releases_its_reservations(): void
    {
        [$event, $type] = $this->eventOnSale($this->org);
        $this->reserve($event, [$type->public_id => 3])->assertCreated();
        $this->reserve($event, [$type->public_id => 2])->assertCreated();
        $this->assertSame(5, $this->stock($type)['reserved']);

        app(EventLifecycle::class)->transition($this->ownerContext($this->org), $event, EventStatus::Cancelled);

        $this->assertSame(0, $this->stock($type)['reserved']);
        $this->assertSame(2, Reservation::query()->withoutGlobalScope('tenant')->where('status', 'released')->count());
        $this->reserve($event, [$type->public_id => 1])->assertStatus(409)->assertJsonPath('error.code', 'event_not_on_sale');
    }

    public function test_sold_out_tickets_cannot_be_reserved_and_invariant_holds(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 3);
        $this->reserve($event, [$type->public_id => 3])->assertCreated();
        $this->reserve($event, [$type->public_id => 1])->assertStatus(409)->assertJsonPath('error.code', 'inventory_unavailable');

        $row = DB::table('inventory')->where('ticket_type_id', $type->id)->first();
        $this->assertLessThanOrEqual($row->total_quantity, $row->reserved_quantity + $row->sold_quantity);
    }
}
