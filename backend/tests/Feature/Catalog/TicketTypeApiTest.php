<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domain\Events\Models\Event;
use App\Domain\Organizations\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

final class TicketTypeApiTest extends TestCase
{
    use BuildsCatalog, BuildsTenants, RefreshDatabase;

    private Organization $org;

    private User $owner;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
        [$this->org, $this->owner] = $this->createOrganization('Org A');
        $this->event = $this->makeEvent($this->org, ['capacity' => 1000]);
        $this->actingAsUser($this->owner);
    }

    /** @param array<string, mixed> $input */
    private function create(array $input): TestResponse
    {
        return $this->postJson($this->orgUrl($this->org, 'events/'.$this->event->public_id.'/ticket-types'), [
            'code' => 'GA', 'name' => 'General admission', 'category' => 'regular', 'price_minor' => 3500, 'capacity' => 100, ...$input,
        ]);
    }

    private function zone(string $code): string
    {
        return $this->postJson($this->orgUrl($this->org, 'events/'.$this->event->public_id.'/access-zones'), ['code' => $code, 'name' => 'Zone '.$code])
            ->assertCreated()->json('data.id');
    }

    public function test_creates_ticket_type_with_inventory_channels_zones_and_translations(): void
    {
        $zone = $this->zone('MAIN');

        $this->create([
            'access_zone_ids' => [$zone],
            'sales_channels' => ['marketplace', 'organizer_store'],
            'translations' => ['nl' => ['name' => 'Algemene toegang'], 'en' => ['name' => 'General admission']],
            'max_per_order' => 8,
        ])->assertCreated()
            ->assertJsonPath('data.type', 'ticket_type')
            ->assertJsonPath('data.attributes.inventory', ['total' => 100, 'reserved' => 0, 'sold' => 0, 'available' => 100])
            ->assertJsonPath('data.attributes.access_zone_ids', [$zone])
            ->assertJsonPath('data.attributes.sales_channels', ['marketplace', 'organizer_store'])
            ->assertJsonPath('data.attributes.translations.nl.name', 'Algemene toegang')
            ->assertJsonPath('data.attributes.currency', 'EUR')
            ->assertJsonPath('data.attributes.min_per_order', 1)
            ->assertJsonPath('data.attributes.admits', 1)
            ->assertJsonPath('data.attributes.status', 'draft');

        // Without explicit channels: every channel of the organization.
        $this->create(['code' => 'ALL'])->assertCreated()->assertJsonCount(4, 'data.attributes.sales_channels');
        $this->create(['code' => 'GA'])->assertStatus(409)->assertJsonPath('error.code', 'ticket_type_code_taken');
    }

    public function test_category_rules_are_enforced_server_side(): void
    {
        $this->create(['code' => 'F1', 'category' => 'free_registration', 'price_minor' => 100])->assertStatus(422);
        $this->create(['code' => 'R0', 'category' => 'regular', 'price_minor' => 0])->assertStatus(422);
        $this->create(['code' => 'G1', 'category' => 'group', 'admits' => 1])->assertStatus(422);
        $this->create(['code' => 'C1', 'category' => 'combi', 'access_zone_ids' => [$this->zone('A')]])->assertStatus(422);
        $this->create(['code' => 'D1', 'category' => 'day'])->assertStatus(422);
        $this->create(['code' => 'D2', 'category' => 'day', 'valid_from' => '2027-07-11T08:00:00Z', 'valid_until' => '2027-07-11T06:00:00Z'])->assertStatus(422);
        $this->create(['code' => 'M1', 'category' => 'membership'])->assertStatus(422);
        $this->create(['code' => 'MX', 'min_per_order' => 5, 'max_per_order' => 2])->assertStatus(422);

        $this->create(['code' => 'F2', 'category' => 'free_registration', 'price_minor' => 0])->assertCreated();
        $this->create(['code' => 'G2', 'category' => 'group', 'admits' => 4, 'capacity' => 10])->assertCreated()->assertJsonPath('data.attributes.admits', 4);
        $this->create(['code' => 'C2', 'category' => 'combi', 'access_zone_ids' => [$this->zone('B'), $this->zone('C')]])->assertCreated();
        $this->create(['code' => 'W1', 'category' => 'weekend', 'valid_from' => '2027-07-10T08:00:00Z', 'valid_until' => '2027-07-12T22:00:00Z'])->assertCreated();
        $this->create(['code' => 'SUB', 'category' => 'subscription', 'valid_from' => '2027-01-01T00:00:00Z', 'valid_until' => '2027-12-31T23:00:00Z'])->assertCreated();
        $this->create(['code' => 'S1', 'category' => 'season', 'valid_from' => '2027-01-01T00:00:00Z', 'valid_until' => '2027-12-31T23:00:00Z'])->assertCreated();
        $this->create(['code' => 'M2', 'category' => 'membership', 'access_code' => 'MEMBERS-ONLY'])->assertCreated();
        foreach (['standard', 'early_bird', 'late_bird', 'vip', 'backstage', 'premium', 'presale'] as $category) {
            $this->create(['code' => strtoupper(substr($category, 0, 6)), 'category' => $category, 'capacity' => 10])->assertCreated();
        }
    }

    public function test_access_code_is_never_returned(): void
    {
        $response = $this->create(['category' => 'presale', 'visibility' => 'hidden', 'access_code' => 'SECRET-PRESALE'])->assertCreated()
            ->assertJsonPath('data.attributes.has_access_code', true);

        $this->assertStringNotContainsString('SECRET-PRESALE', $response->getContent());
        $hash = (string) DB::table('ticket_types')->value('access_code_hash');
        $this->assertStringNotContainsString($hash, $response->getContent());
        $this->assertStringNotContainsString($hash, $this->getJson($this->orgUrl($this->org, 'events/'.$this->event->public_id.'/ticket-types'))->getContent());
        $this->assertStringNotContainsString('SECRET-PRESALE', (string) DB::table('audit_logs')->where('action', 'ticket_type.created')->value('after_json'));
    }

    public function test_capacity_changes_respect_allocated_stock(): void
    {
        $id = $this->create(['status' => 'active'])->assertCreated()->json('data.id');
        DB::table('inventory')->update(['reserved_quantity' => 30, 'sold_quantity' => 20]);
        $url = $this->orgUrl($this->org, 'events/'.$this->event->public_id.'/ticket-types/'.$id);

        $this->patchJson($url, ['capacity' => 49])->assertStatus(409)->assertJsonPath('error.code', 'capacity_below_allocated');
        $this->patchJson($url, ['capacity' => 50])->assertOk()->assertJsonPath('data.attributes.inventory.available', 0);
        $this->patchJson($url, ['capacity' => 250])->assertOk()->assertJsonPath('data.attributes.inventory.total', 250);
        $this->patchJson($url, ['code' => 'NEW'])->assertStatus(422);
    }

    public function test_event_capacity_cannot_be_exceeded(): void
    {
        $this->create(['code' => 'A', 'capacity' => 600])->assertCreated();
        $this->create(['code' => 'B', 'capacity' => 401])->assertStatus(409)->assertJsonPath('error.code', 'event_capacity_exceeded');
        // Group tickets count every admitted person.
        $this->create(['code' => 'G', 'category' => 'group', 'admits' => 5, 'capacity' => 81])->assertStatus(409);
        $this->create(['code' => 'G', 'category' => 'group', 'admits' => 5, 'capacity' => 80])->assertCreated();
    }

    public function test_unknown_zones_and_channels_are_rejected(): void
    {
        $otherEvent = $this->makeEvent($this->org);
        $foreignZone = $this->postJson($this->orgUrl($this->org, 'events/'.$otherEvent->public_id.'/access-zones'), ['code' => 'X', 'name' => 'X'])->json('data.id');

        $this->create(['access_zone_ids' => [$foreignZone]])->assertStatus(422)->assertJsonValidationErrorFor('access_zone_ids', 'error.details.fields');
        $this->create(['sales_channels' => ['no_such_channel']])->assertStatus(422)->assertJsonValidationErrorFor('sales_channels', 'error.details.fields');
    }

    public function test_price_rules_lifecycle(): void
    {
        $id = $this->create([])->assertCreated()->json('data.id');
        $base = $this->orgUrl($this->org, 'events/'.$this->event->public_id.'/ticket-types/'.$id.'/price-rules');

        $rule = $this->postJson($base, ['name' => 'Early bird', 'price_minor' => 2500, 'ends_at' => '2027-03-01T00:00:00+01:00', 'priority' => 10])
            ->assertCreated()->assertJsonPath('data.attributes.ends_at', '2027-02-28T23:00:00+00:00')->json('data.id');
        $this->postJson($base, ['name' => 'Bad window', 'price_minor' => 2500, 'starts_at' => '2027-03-01T00:00:00Z', 'ends_at' => '2027-02-01T00:00:00Z'])->assertStatus(422);
        $this->postJson($base, ['name' => 'Zero', 'price_minor' => 0])->assertStatus(422);
        $this->getJson($base)->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson($base.'/'.$rule, ['status' => 'inactive'])->assertOk()->assertJsonPath('data.attributes.status', 'inactive');

        $free = $this->create(['code' => 'FREE', 'category' => 'free_registration', 'price_minor' => 0])->json('data.id');
        $this->postJson($this->orgUrl($this->org, 'events/'.$this->event->public_id.'/ticket-types/'.$free.'/price-rules'), ['name' => 'x', 'price_minor' => 100])->assertStatus(422);
    }

    public function test_child_resources_are_bound_to_their_event(): void
    {
        $id = $this->create([])->assertCreated()->json('data.id');
        $otherEvent = $this->makeEvent($this->org);

        $this->getJson($this->orgUrl($this->org, 'events/'.$otherEvent->public_id.'/ticket-types/'.$id))->assertNotFound();
        $this->patchJson($this->orgUrl($this->org, 'events/'.$otherEvent->public_id.'/ticket-types/'.$id), ['name' => 'x'])->assertNotFound();
        $this->getJson($this->orgUrl($this->org, 'events/'.$otherEvent->public_id.'/ticket-types/'.$id.'/price-rules'))->assertNotFound();
    }

    public function test_sales_channels_and_promotions_management(): void
    {
        $this->getJson($this->orgUrl($this->org, 'sales-channels'))->assertOk()->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.attributes.key', 'marketplace');
        $kiosk = $this->postJson($this->orgUrl($this->org, 'sales-channels'), ['key' => 'kiosk', 'name' => 'Kiosk', 'channel_type' => 'pos'])->assertCreated()->json('data.id');
        $this->postJson($this->orgUrl($this->org, 'sales-channels'), ['key' => 'kiosk', 'name' => 'Kiosk 2', 'channel_type' => 'pos'])->assertStatus(409);
        $this->patchJson($this->orgUrl($this->org, 'sales-channels/'.$kiosk), ['status' => 'inactive'])->assertOk()->assertJsonPath('data.attributes.status', 'inactive');

        $promo = $this->postJson($this->orgUrl($this->org, 'promotions'), [
            'code' => 'spring25', 'name' => 'Spring', 'discount_type' => 'percentage', 'discount_value' => 2500, 'event_id' => $this->event->public_id, 'usage_limit' => 10,
        ])->assertCreated()->assertJsonPath('data.attributes.code', 'SPRING25')->assertJsonPath('data.attributes.event_id', $this->event->public_id)->json('data.id');
        $this->postJson($this->orgUrl($this->org, 'promotions'), ['code' => 'SPRING25', 'name' => 'Dup', 'discount_type' => 'percentage', 'discount_value' => 10])->assertStatus(409);
        $this->postJson($this->orgUrl($this->org, 'promotions'), ['code' => 'TOOMUCH', 'name' => 'Too much', 'discount_type' => 'percentage', 'discount_value' => 10001])->assertStatus(422);
        DB::table('promotions')->where('public_id', $promo)->update(['usage_count' => 4]);
        $this->patchJson($this->orgUrl($this->org, 'promotions/'.$promo), ['usage_limit' => 3])->assertStatus(422);
        $this->patchJson($this->orgUrl($this->org, 'promotions/'.$promo), ['usage_limit' => 4, 'discount_value' => 9999])->assertOk()
            ->assertJsonPath('data.attributes.usage_limit', 4)->assertJsonPath('data.attributes.discount_value', 2500);

        [$eventManager] = $this->addMember($this->org, ['event_manager']);
        $this->actingAsUser($eventManager);
        $this->getJson($this->orgUrl($this->org, 'promotions'))->assertForbidden();
        $this->postJson($this->orgUrl($this->org, 'sales-channels'), ['key' => 'other', 'name' => 'Other', 'channel_type' => 'pos'])->assertForbidden();

        [$marketer] = $this->addMember($this->org, ['marketing_manager']);
        $this->actingAsUser($marketer);
        $this->getJson($this->orgUrl($this->org, 'promotions'))->assertOk()->assertJsonCount(1, 'data');
    }
}
