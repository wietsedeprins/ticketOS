<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Domain\Events\Models\Event;
use App\Domain\Inventory\Models\Reservation;
use App\Domain\Inventory\Services\ReservationService;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Ticketing\Models\TicketType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

final class ReservationApiTest extends TestCase
{
    use BuildsCatalog, BuildsTenants, RefreshDatabase;

    private Organization $org;

    private Event $event;

    private TicketType $ticketType;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
        [$this->org] = $this->createOrganization('Org A');
        [$this->event, $this->ticketType] = $this->eventOnSale($this->org, 10);
        [$this->key] = $this->apiKey($this->org, ['orders:create', 'orders:read', 'events:read']);
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $idempotencyKey = 'res-key-0001', ?string $apiKey = null): array
    {
        return ['X-API-Key' => $apiKey ?? $this->key, 'Idempotency-Key' => $idempotencyKey];
    }

    public function test_reserves_with_server_side_prices_and_holds_stock(): void
    {
        $response = $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$this->ticketType->public_id => 3]), $this->headers())
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'false')
            ->assertJsonPath('data.type', 'reservation')
            ->assertJsonPath('data.attributes.status', 'active')
            ->assertJsonPath('data.attributes.sales_channel', 'partner_api')
            ->assertJsonPath('data.attributes.currency', 'EUR')
            ->assertJsonPath('data.attributes.subtotal_minor', 7500)
            ->assertJsonPath('data.attributes.total_minor', 7500)
            ->assertJsonPath('data.attributes.items.0.unit_price_minor', 2500)
            ->assertJsonPath('data.attributes.items.0.quantity', 3);

        $this->assertSame(['total' => 10, 'reserved' => 3, 'sold' => 0], $this->stock($this->ticketType));
        $expires = Carbon::parse($response->json('data.attributes.expires_at'));
        $this->assertEqualsWithDelta(now()->addMinutes(15)->timestamp, $expires->timestamp, 5);
    }

    public function test_client_price_fields_are_ignored(): void
    {
        $payload = $this->reservationPayload($this->event, [$this->ticketType->public_id => 2]);
        $payload['items'][0]['unit_price_minor'] = 1;
        $payload['total_minor'] = 1;
        $payload['discount_minor'] = 999999;
        $payload['currency'] = 'USD';

        $this->postJson($this->orgUrl($this->org, 'reservations'), $payload, $this->headers())
            ->assertCreated()
            ->assertJsonPath('data.attributes.items.0.unit_price_minor', 2500)
            ->assertJsonPath('data.attributes.discount_minor', 0)
            ->assertJsonPath('data.attributes.total_minor', 5000)
            ->assertJsonPath('data.attributes.currency', 'EUR');
    }

    public function test_insufficient_stock_is_refused_without_partial_hold(): void
    {
        $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$this->ticketType->public_id => 11]), $this->headers())
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'inventory_unavailable')
            ->assertJsonPath('error.details.items.0.available', 10);

        $this->assertSame(0, $this->stock($this->ticketType)['reserved']);
        $this->assertSame(0, Reservation::query()->withoutGlobalScope('tenant')->count());
    }

    public function test_idempotent_retry_returns_the_same_reservation_once(): void
    {
        $payload = $this->reservationPayload($this->event, [$this->ticketType->public_id => 2]);
        $first = $this->postJson($this->orgUrl($this->org, 'reservations'), $payload, $this->headers('retry-key-1'))->assertCreated();
        $second = $this->postJson($this->orgUrl($this->org, 'reservations'), $payload, $this->headers('retry-key-1'))
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(2, $this->stock($this->ticketType)['reserved']);
        $this->assertSame(1, Reservation::query()->withoutGlobalScope('tenant')->count());
    }

    public function test_same_key_with_other_payload_is_a_conflict(): void
    {
        $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$this->ticketType->public_id => 2]), $this->headers('conflict-1'))->assertCreated();

        $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$this->ticketType->public_id => 3]), $this->headers('conflict-1'))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'idempotency_key_conflict');

        $this->assertSame(2, $this->stock($this->ticketType)['reserved']);
    }

    public function test_idempotency_key_is_required_and_validated(): void
    {
        $payload = $this->reservationPayload($this->event, [$this->ticketType->public_id => 1]);

        $this->postJson($this->orgUrl($this->org, 'reservations'), $payload, ['X-API-Key' => $this->key])
            ->assertStatus(400)->assertJsonPath('error.code', 'idempotency_key_required');
        $this->postJson($this->orgUrl($this->org, 'reservations'), $payload, $this->headers('short'))
            ->assertStatus(400)->assertJsonPath('error.code', 'idempotency_key_invalid');
        $this->postJson($this->orgUrl($this->org, 'reservations'), $payload, $this->headers('bad key with spaces'))
            ->assertStatus(400)->assertJsonPath('error.code', 'idempotency_key_invalid');

        $this->assertSame(0, $this->stock($this->ticketType)['reserved']);
    }

    public function test_release_returns_stock_exactly_once(): void
    {
        $id = $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$this->ticketType->public_id => 4]), $this->headers())
            ->assertCreated()->json('data.id');

        $this->deleteJson($this->orgUrl($this->org, 'reservations/'.$id), [], ['X-API-Key' => $this->key])
            ->assertOk()->assertJsonPath('data.attributes.status', 'released');
        $this->assertSame(0, $this->stock($this->ticketType)['reserved']);

        // DELETE is retry-safe: a repeated release returns the same state and never frees stock twice.
        $this->deleteJson($this->orgUrl($this->org, 'reservations/'.$id), [], ['X-API-Key' => $this->key])
            ->assertOk()->assertJsonPath('data.attributes.status', 'released');
        $this->assertSame(['total' => 10, 'reserved' => 0, 'sold' => 0], $this->stock($this->ticketType));
    }

    public function test_a_converted_reservation_cannot_be_released(): void
    {
        $id = $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$this->ticketType->public_id => 2]), $this->headers())
            ->assertCreated()->json('data.id');
        app(ReservationService::class)
            ->convert(Reservation::query()->withoutGlobalScope('tenant')->where('public_id', $id)->firstOrFail());
        $this->assertSame(['total' => 10, 'reserved' => 0, 'sold' => 2], $this->stock($this->ticketType));

        $this->deleteJson($this->orgUrl($this->org, 'reservations/'.$id), [], ['X-API-Key' => $this->key])
            ->assertStatus(409)->assertJsonPath('error.code', 'reservation_not_active');
        $this->assertSame(['total' => 10, 'reserved' => 0, 'sold' => 2], $this->stock($this->ticketType));
    }

    public function test_reading_an_overdue_reservation_expires_it(): void
    {
        $id = $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$this->ticketType->public_id => 4]), $this->headers())
            ->assertCreated()->json('data.id');

        $this->travel(16)->minutes();

        $this->getJson($this->orgUrl($this->org, 'reservations/'.$id), ['X-API-Key' => $this->key])
            ->assertOk()->assertJsonPath('data.attributes.status', 'expired');
        $this->assertSame(0, $this->stock($this->ticketType)['reserved']);
    }

    public function test_box_office_member_sells_through_pos_channel_only(): void
    {
        [$seller] = $this->addMember($this->org, ['ticket_seller']);
        $this->actingAsUser($seller);

        $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$this->ticketType->public_id => 1]), ['Idempotency-Key' => 'pos-key-001'])
            ->assertCreated()->assertJsonPath('data.attributes.sales_channel', 'box_office');

        $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$this->ticketType->public_id => 1], ['sales_channel' => 'marketplace']), ['Idempotency-Key' => 'pos-key-002'])
            ->assertForbidden()->assertJsonPath('error.code', 'sales_channel_not_allowed');
    }

    public function test_api_key_without_orders_create_scope_is_refused(): void
    {
        [$readOnly] = $this->apiKey($this->org, ['events:read', 'orders:read']);

        $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$this->ticketType->public_id => 1]), $this->headers('scope-key-01', $readOnly))
            ->assertForbidden();
        $this->assertSame(0, $this->stock($this->ticketType)['reserved']);
    }

    public function test_member_without_sell_permission_is_refused(): void
    {
        [$marketer] = $this->addMember($this->org, ['marketing_manager']);
        $this->actingAsUser($marketer);

        $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$this->ticketType->public_id => 1]), ['Idempotency-Key' => 'nosell-0001'])
            ->assertForbidden();
    }

    public function test_seller_cannot_see_reservations_of_others(): void
    {
        $id = $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$this->ticketType->public_id => 1]), $this->headers())
            ->assertCreated()->json('data.id');

        [$seller] = $this->addMember($this->org, ['ticket_seller']);
        // ticket_seller has orders.view: it may see all reservations of its events.
        $this->actingAsUser($seller)->getJson($this->orgUrl($this->org, 'reservations/'.$id))->assertOk();
        // ...but cannot release someone else's (needs orders.manage).
        $this->deleteJson($this->orgUrl($this->org, 'reservations/'.$id))->assertForbidden();

        [$otherKey] = $this->apiKey($this->org, ['orders:create', 'orders:read']);
        $this->app['auth']->forgetGuards();
        $this->getJson($this->orgUrl($this->org, 'reservations/'.$id), ['X-API-Key' => $otherKey])->assertForbidden();
        $this->deleteJson($this->orgUrl($this->org, 'reservations/'.$id), [], ['X-API-Key' => $otherKey])->assertForbidden();
        $this->assertSame(1, $this->stock($this->ticketType)['reserved']);
    }

    public function test_tenant_isolation_for_reservations(): void
    {
        [$orgB, $ownerB] = $this->createOrganization('Org B');
        [$eventB, $typeB] = $this->eventOnSale($orgB, 5);

        // Key of A cannot reserve B's event through A's URL (tenant-scoped lookup = 404)...
        $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($eventB, [$typeB->public_id => 1]), $this->headers('xt-0000001'))
            ->assertNotFound();
        // ...nor through B's URL.
        $this->postJson($this->orgUrl($orgB, 'reservations'), $this->reservationPayload($eventB, [$typeB->public_id => 1]), $this->headers('xt-0000002'))
            ->assertNotFound();
        // A's event with B's ticket type: unknown ticket type for this event.
        $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$typeB->public_id => 1]), $this->headers('xt-0000003'))
            ->assertStatus(422)->assertJsonPath('error.code', 'ticket_type_unavailable');
        $this->assertSame(0, $this->stock($typeB)['reserved']);

        // B's owner cannot read A's reservation, also not via organization_id in query/body.
        $id = $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$this->ticketType->public_id => 1]), $this->headers('xt-0000004'))
            ->assertCreated()->json('data.id');
        $this->app['auth']->forgetGuards();
        $this->actingAsUser($ownerB)->getJson($this->orgUrl($orgB, 'reservations/'.$id).'?organization_id='.$this->org->id)->assertNotFound();
        $this->actingAsUser($ownerB)->getJson($this->orgUrl($this->org, 'reservations/'.$id))->assertNotFound();
        $this->deleteJson($this->orgUrl($orgB, 'reservations/'.$id), ['organization_id' => $this->org->id])->assertNotFound();
        $this->assertSame(1, $this->stock($this->ticketType)['reserved']);
    }

    public function test_reservation_rows_record_the_actor_but_no_personal_data(): void
    {
        $this->postJson($this->orgUrl($this->org, 'reservations'), $this->reservationPayload($this->event, [$this->ticketType->public_id => 1]), $this->headers())->assertCreated();

        $row = DB::table('reservations')->first();
        $this->assertSame('api_credential', $row->actor_type);
        $this->assertNotNull($row->api_credential_id);
        $this->assertNull($row->created_by_user_id);
        $this->assertSame(64, strlen((string) $row->request_hash));
    }
}
