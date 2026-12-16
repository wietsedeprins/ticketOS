<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domain\Authorization\Models\Role;
use App\Domain\Events\Models\Event;
use App\Domain\Organizations\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

final class EventApiTest extends TestCase
{
    use BuildsCatalog, BuildsTenants, RefreshDatabase;

    private Organization $org;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
        [$this->org, $this->owner] = $this->createOrganization('Org A');
    }

    /** @return array<string, mixed> */
    private function eventInput(array $overrides = []): array
    {
        return [
            'name' => 'Synthetic Summer Fest',
            'starts_at' => '2027-07-10T18:00:00+02:00',
            'ends_at' => '2027-07-12T23:00:00+02:00',
            'timezone' => 'Europe/Brussels',
            ...$overrides,
        ];
    }

    public function test_owner_creates_an_event_with_venue_translations_and_utc_times(): void
    {
        $this->actingAsUser($this->owner);
        $venue = $this->postJson($this->orgUrl($this->org, 'venues'), ['name' => 'Synthetic Arena', 'country_code' => 'BE', 'timezone' => 'Europe/Brussels', 'capacity' => 5000])
            ->assertCreated()->assertJsonPath('data.type', 'venue')->json('data.id');

        $response = $this->postJson($this->orgUrl($this->org, 'events'), $this->eventInput([
            'venue_id' => $venue,
            'translations' => ['nl' => ['name' => 'Zomerfeest'], 'fr' => ['name' => "Fête d'été", 'terms_text' => 'Conditions']],
        ]))->assertCreated()
            ->assertJsonPath('data.attributes.status', 'draft')
            ->assertJsonPath('data.attributes.slug', 'synthetic-summer-fest')
            ->assertJsonPath('data.attributes.currency', 'EUR')
            ->assertJsonPath('data.attributes.starts_at', '2027-07-10T16:00:00+00:00')
            ->assertJsonPath('data.attributes.timezone', 'Europe/Brussels')
            ->assertJsonPath('data.attributes.venue.id', $venue)
            ->assertJsonPath('data.attributes.translations.nl.name', 'Zomerfeest')
            ->assertJsonPath('data.attributes.max_tickets_per_order', 20);

        $this->assertSame('2027-07-10 16:00:00', DB::table('events')->value('starts_at'));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'event.created')->where('target_id', $response->json('data.id'))->count());

        // Slugs stay unique within the organization.
        $this->postJson($this->orgUrl($this->org, 'events'), $this->eventInput())->assertCreated()->assertJsonPath('data.attributes.slug', 'synthetic-summer-fest-2');
    }

    public function test_times_without_offset_are_local_to_the_event_timezone(): void
    {
        $this->actingAsUser($this->owner);
        $id = $this->postJson($this->orgUrl($this->org, 'events'), [
            'name' => 'Local time', 'starts_at' => '2027-07-10T18:00', 'ends_at' => '2027-07-10T23:30', 'timezone' => 'Europe/Brussels',
        ])->assertCreated()->assertJsonPath('data.attributes.starts_at', '2027-07-10T16:00:00+00:00')->json('data.id');

        // Ticket type windows follow the event's zone (winter time: UTC+1).
        $this->postJson($this->orgUrl($this->org, 'events/'.$id.'/ticket-types'), [
            'code' => 'GA', 'name' => 'GA', 'category' => 'regular', 'price_minor' => 1000, 'capacity' => 10, 'sales_starts_at' => '2027-01-15T10:00',
        ])->assertCreated()->assertJsonPath('data.attributes.sales_starts_at', '2027-01-15T09:00:00+00:00');

        // An explicit offset always wins.
        $this->patchJson($this->orgUrl($this->org, 'events/'.$id), ['starts_at' => '2027-07-10T18:00:00Z'])
            ->assertOk()->assertJsonPath('data.attributes.starts_at', '2027-07-10T18:00:00+00:00');
    }

    public function test_event_validation(): void
    {
        $this->actingAsUser($this->owner);
        $url = $this->orgUrl($this->org, 'events');

        $this->postJson($url, $this->eventInput(['timezone' => 'Mars/Olympus']))->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->postJson($url, $this->eventInput(['ends_at' => '2027-07-09T10:00:00Z']))->assertStatus(422);
        $this->postJson($url, $this->eventInput(['currency' => 'USD']))->assertStatus(422);
        $this->postJson($url, $this->eventInput(['translations' => ['de' => ['name' => 'Sommerfest']]]))->assertStatus(422);
        $this->postJson($url, $this->eventInput(['max_tickets_per_order' => 101]))->assertStatus(422);
        $this->postJson($url, $this->eventInput(['status' => 'published']))->assertCreated()->assertJsonPath('data.attributes.status', 'draft');
        $this->postJson($url, $this->eventInput(['venue_id' => '01aaaaaaaaaaaaaaaaaaaaaaaa']))->assertStatus(422);
    }

    public function test_lifecycle_publish_pause_and_final_states(): void
    {
        $event = $this->makeEvent($this->org);
        $this->actingAsUser($this->owner);
        $base = $this->orgUrl($this->org, 'events/'.$event->public_id);

        $this->postJson($base.'/publish')->assertStatus(409)->assertJsonPath('error.code', 'event_without_ticket_types');
        $this->makeTicketType($this->org, $event);
        $this->postJson($base.'/publish')->assertOk()->assertJsonPath('data.attributes.status', 'published');
        $this->assertNotNull($event->refresh()->published_at);

        // Locked once public.
        $this->patchJson($base, ['currency' => 'EUR', 'slug' => 'new-slug'])->assertStatus(409)->assertJsonPath('error.code', 'event_field_locked');
        $this->patchJson($base, ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.attributes.name', 'Renamed');

        $this->postJson($base.'/status', ['status' => 'sales_paused'])->assertOk()->assertJsonPath('data.attributes.status', 'sales_paused');
        $this->postJson($base.'/status', ['status' => 'draft'])->assertStatus(409)
            ->assertJsonPath('error.code', 'invalid_status_transition')
            ->assertJsonPath('error.details.from', 'sales_paused');
        $this->postJson($base.'/status', ['status' => 'scheduled'])->assertStatus(422);
        $this->postJson($base.'/status', ['status' => 'cancelled'])->assertOk();

        $this->postJson($base.'/status', ['status' => 'published'])->assertStatus(409);
        $this->patchJson($base, ['name' => 'Too late'])->assertStatus(409)->assertJsonPath('error.code', 'event_not_editable');
        $this->assertSame(3, DB::table('audit_logs')->where('action', 'event.status_changed')->count());
    }

    public function test_scheduled_publication_is_published_by_the_scheduler(): void
    {
        $event = $this->makeEvent($this->org);
        $this->makeTicketType($this->org, $event);
        $this->actingAsUser($this->owner);

        $this->postJson($this->orgUrl($this->org, 'events/'.$event->public_id.'/publish'), ['publish_at' => Carbon::now()->addHour()->toIso8601String()])
            ->assertOk()->assertJsonPath('data.attributes.status', 'scheduled');
        $this->postJson($this->orgUrl($this->org, 'events/'.$event->public_id.'/publish'), ['publish_at' => Carbon::now()->subHour()->toIso8601String()])->assertStatus(422);

        $this->artisan('ticketos:events-publish-scheduled')->assertSuccessful();
        $this->assertSame('scheduled', $event->refresh()->status->value);

        $this->travel(61)->minutes();
        $this->artisan('ticketos:events-publish-scheduled')->assertSuccessful();
        $this->assertSame('published', $event->refresh()->status->value);
    }

    public function test_publishing_an_ended_event_is_refused(): void
    {
        $event = $this->makeEvent($this->org, ['starts_at' => Carbon::now()->addDay(), 'ends_at' => Carbon::now()->addDays(2)]);
        $this->makeTicketType($this->org, $event);
        $this->travel(3)->days();

        $this->actingAsUser($this->owner)->postJson($this->orgUrl($this->org, 'events/'.$event->public_id.'/publish'))
            ->assertStatus(409)->assertJsonPath('error.code', 'event_already_ended');
    }

    public function test_availability_reports_shared_stock_and_current_price(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 12);
        [$key] = $this->apiKey($this->org, ['events:read', 'orders:create']);
        $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($event, [$type->public_id => 5]), ['X-API-Key' => $key, 'Idempotency-Key' => 'avail-key-01'])->assertCreated();

        $this->getJson($this->orgUrl($this->org, 'events/'.$event->public_id.'/availability'), ['X-API-Key' => $key])
            ->assertOk()
            ->assertJsonPath('data.ticket_types.0.ticket_type_id', $type->public_id)
            ->assertJsonPath('data.ticket_types.0.total', 12)
            ->assertJsonPath('data.ticket_types.0.reserved', 5)
            ->assertJsonPath('data.ticket_types.0.available', 7)
            ->assertJsonPath('data.ticket_types.0.current_price_minor', 2500)
            ->assertJsonPath('data.ticket_types.0.on_sale', true);
    }

    public function test_event_scoped_manager_sees_and_manages_only_their_event(): void
    {
        $mine = $this->makeEvent($this->org, ['name' => 'Mine']);
        $other = $this->makeEvent($this->org, ['name' => 'Other']);
        [$manager, $membership] = $this->addMember($this->org, []);
        $membership->roles()->attach(Role::query()->where('key', 'event_manager')->value('id'), ['event_id' => $mine->id]);

        $this->actingAsUser($manager);
        $this->getJson($this->orgUrl($this->org, 'events'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->public_id);
        $this->getJson($this->orgUrl($this->org, 'events/'.$mine->public_id))->assertOk();
        $this->getJson($this->orgUrl($this->org, 'events/'.$other->public_id))->assertForbidden();
        $this->patchJson($this->orgUrl($this->org, 'events/'.$mine->public_id), ['name' => 'Mine, renamed'])->assertOk();
        $this->patchJson($this->orgUrl($this->org, 'events/'.$other->public_id), ['name' => 'Nope'])->assertForbidden();
        $this->postJson($this->orgUrl($this->org, 'events/'.$mine->public_id.'/ticket-types'), ['code' => 'GA', 'name' => 'GA', 'category' => 'regular', 'price_minor' => 1000, 'capacity' => 10])->assertCreated();
        $this->postJson($this->orgUrl($this->org, 'events/'.$other->public_id.'/ticket-types'), ['code' => 'GA', 'name' => 'GA', 'category' => 'regular', 'price_minor' => 1000, 'capacity' => 10])->assertForbidden();
        // Creating events needs the organization-wide permission.
        $this->postJson($this->orgUrl($this->org, 'events'), $this->eventInput())->assertForbidden();
    }

    public function test_roles_without_events_manage_cannot_change_events(): void
    {
        $event = $this->makeEvent($this->org);
        [$scanner] = $this->addMember($this->org, ['scanner']);
        [$noEvents] = $this->addMember($this->org, ['finance_manager']);

        $this->actingAsUser($scanner);
        $this->getJson($this->orgUrl($this->org, 'events/'.$event->public_id))->assertOk();
        $this->patchJson($this->orgUrl($this->org, 'events/'.$event->public_id), ['name' => 'x'])->assertForbidden();
        $this->postJson($this->orgUrl($this->org, 'events'), $this->eventInput())->assertForbidden();
        $this->postJson($this->orgUrl($this->org, 'venues'), ['name' => 'V', 'country_code' => 'BE', 'timezone' => 'UTC'])->assertForbidden();

        $this->actingAsUser($noEvents);
        $this->getJson($this->orgUrl($this->org, 'events'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->orgUrl($this->org, 'events/'.$event->public_id))->assertForbidden();
    }

    public function test_api_key_scopes_for_events(): void
    {
        $event = $this->makeEvent($this->org);
        [$read] = $this->apiKey($this->org, ['events:read']);
        [$write] = $this->apiKey($this->org, ['events:write']);

        $this->getJson($this->orgUrl($this->org, 'events'), ['X-API-Key' => $read])->assertOk()->assertJsonCount(1, 'data');
        $this->postJson($this->orgUrl($this->org, 'events'), $this->eventInput(), ['X-API-Key' => $read])->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
        $this->postJson($this->orgUrl($this->org, 'events'), $this->eventInput(), ['X-API-Key' => $write])->assertCreated();
        $this->getJson($this->orgUrl($this->org, 'events/'.$event->public_id), ['X-API-Key' => $write])->assertForbidden();
        // Promotions and channel configuration are not open to API keys.
        $this->getJson($this->orgUrl($this->org, 'promotions'), ['X-API-Key' => $read])->assertForbidden();
        $this->postJson($this->orgUrl($this->org, 'sales-channels'), ['key' => 'kiosk', 'name' => 'Kiosk', 'channel_type' => 'pos'], ['X-API-Key' => $write])->assertForbidden();
    }

    public function test_support_read_only_can_view_but_not_change_events(): void
    {
        $event = $this->makeEvent($this->org);
        $agent = $this->platformUser('support_agent');
        $this->actingAsUser($agent);
        $session = $this->postJson('/api/v1/platform/support-sessions', [
            'organization_id' => $this->org->public_id, 'reason' => 'Synthetic support case 1234: event setup', 'access_level' => 'read_only',
        ])->assertCreated()->json('data.id');
        $headers = ['X-Support-Session' => $session];

        $this->getJson($this->orgUrl($this->org, 'events'), $headers)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($this->orgUrl($this->org, 'events/'.$event->public_id), $headers)->assertOk();
        $this->patchJson($this->orgUrl($this->org, 'events/'.$event->public_id), ['name' => 'x'], $headers)->assertForbidden();
        $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($event, []), $headers + ['Idempotency-Key' => 'support-key-1'])->assertStatus(422);
        $this->assertGreaterThan(0, DB::table('audit_logs')->where('action', 'support.request')->count());
    }

    public function test_organization_id_in_body_query_or_header_is_ignored(): void
    {
        [$orgB] = $this->createOrganization('Org B');
        $this->actingAsUser($this->owner);

        $id = $this->withHeaders(['X-Organization-Id' => (string) $orgB->id])
            ->postJson($this->orgUrl($this->org, 'events').'?organization_id='.$orgB->id, $this->eventInput(['organization_id' => $orgB->id]))
            ->assertCreated()->json('data.id');

        $this->assertSame($this->org->id, Event::query()->withoutGlobalScope('tenant')->where('public_id', $id)->value('organization_id'));
    }
}
