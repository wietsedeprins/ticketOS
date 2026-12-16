<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domain\Events\Models\Event;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Ticketing\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/**
 * Organization B (owner and API key) can neither read nor change any
 * catalog resource of organization A, through any URL or body ID.
 */
final class CatalogTenantIsolationTest extends TestCase
{
    use BuildsCatalog, BuildsTenants, RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $ownerB;

    private Event $eventA;

    private TicketType $typeA;

    /** @var array<string, string> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
        [$this->orgA, $ownerA] = $this->createOrganization('Org A');
        [$this->orgB, $this->ownerB] = $this->createOrganization('Org B');
        [$this->eventA, $this->typeA] = $this->eventOnSale($this->orgA, 10);

        $this->actingAsUser($ownerA);
        $this->ids['venue'] = $this->postJson($this->orgUrl($this->orgA, 'venues'), ['name' => 'Venue A', 'country_code' => 'BE', 'timezone' => 'UTC'])->json('data.id');
        $this->ids['zone'] = $this->postJson($this->orgUrl($this->orgA, 'events/'.$this->eventA->public_id.'/access-zones'), ['code' => 'A', 'name' => 'A'])->json('data.id');
        $this->ids['rule'] = $this->postJson($this->orgUrl($this->orgA, 'events/'.$this->eventA->public_id.'/ticket-types/'.$this->typeA->public_id.'/price-rules'), ['name' => 'Rule A', 'price_minor' => 100])->json('data.id');
        $this->ids['promotion'] = $this->postJson($this->orgUrl($this->orgA, 'promotions'), ['code' => 'ACODE', 'name' => 'Promo A', 'discount_type' => 'percentage', 'discount_value' => 100])->json('data.id');
        $this->ids['channel'] = DB::table('sales_channels')->where('organization_id', $this->orgA->id)->value('public_id');
        foreach ($this->ids as $name => $id) {
            $this->assertIsString($id, "Setup failed to create {$name}.");
        }
        $this->app['auth']->forgetGuards();
    }

    /** @return list<array{0: string, 1: string}> [method, path of A's resource] */
    private function resourcesOfA(): array
    {
        $e = 'events/'.$this->eventA->public_id;
        $t = $e.'/ticket-types/'.$this->typeA->public_id;

        return [
            ['get', 'venues/'.$this->ids['venue']], ['patch', 'venues/'.$this->ids['venue']],
            ['get', $e], ['patch', $e], ['post', $e.'/publish'], ['post', $e.'/status'], ['get', $e.'/availability'],
            ['get', $e.'/access-zones'], ['post', $e.'/access-zones'], ['patch', $e.'/access-zones/'.$this->ids['zone']],
            ['get', $e.'/ticket-types'], ['post', $e.'/ticket-types'], ['get', $t], ['patch', $t],
            ['get', $t.'/price-rules'], ['post', $t.'/price-rules'], ['patch', $t.'/price-rules/'.$this->ids['rule']],
            ['patch', 'sales-channels/'.$this->ids['channel']],
            ['get', 'promotions/'.$this->ids['promotion']], ['patch', 'promotions/'.$this->ids['promotion']],
        ];
    }

    public function test_owner_of_b_gets_404_for_every_resource_of_a(): void
    {
        $this->actingAsUser($this->ownerB);

        foreach ($this->resourcesOfA() as [$method, $path]) {
            // Through B's own URL (child IDs of A are invisible) ...
            $b = $this->json($method, $this->orgUrl($this->orgB, $path), ['name' => 'hijack', 'status' => 'cancelled']);
            $this->assertSame(404, $b->status(), "B-url {$method} {$path}: ".$b->getContent());
            // ... and through A's URL (no membership in A).
            $a = $this->json($method, $this->orgUrl($this->orgA, $path), ['name' => 'hijack', 'status' => 'cancelled']);
            $this->assertSame(404, $a->status(), "A-url {$method} {$path}");
        }

        $this->assertSame('Synthetic Festival', Event::query()->withoutGlobalScope('tenant')->whereKey($this->eventA->id)->value('name'));
        $this->assertSame('published', Event::query()->withoutGlobalScope('tenant')->whereKey($this->eventA->id)->value('status')->value);
    }

    public function test_api_key_of_b_gets_404_for_every_resource_of_a(): void
    {
        [$keyB] = $this->apiKey($this->orgB, ['events:read', 'events:write', 'orders:read', 'orders:create']);

        foreach ($this->resourcesOfA() as [$method, $path]) {
            $response = $this->json($method, $this->orgUrl($this->orgB, $path), ['name' => 'hijack'], ['X-API-Key' => $keyB]);
            // Channel and promotion routes refuse API keys before resolving (403); everything else is a 404.
            $this->assertContains($response->status(), [403, 404], "{$method} {$path} answered {$response->status()}");
            $this->assertSame(404, $this->json($method, $this->orgUrl($this->orgA, $path), [], ['X-API-Key' => $keyB])->status());
        }
    }

    public function test_lists_of_b_do_not_contain_a(): void
    {
        $this->actingAsUser($this->ownerB);

        foreach (['venues', 'events', 'promotions', 'sales-channels'] as $path) {
            $body = $this->getJson($this->orgUrl($this->orgB, $path))->assertOk()->getContent();
            foreach ($this->ids + ['event' => $this->eventA->public_id] as $id) {
                $this->assertStringNotContainsString($id, $body, "{$path} of B leaks {$id}");
            }
        }
    }

    public function test_ids_of_a_in_bodies_of_b_are_unknown(): void
    {
        $this->actingAsUser($this->ownerB);
        [$eventB] = $this->eventOnSale($this->orgB);

        $this->postJson($this->orgUrl($this->orgB, 'events'), ['name' => 'Event B', 'starts_at' => '2027-08-01T10:00:00Z', 'ends_at' => '2027-08-02T10:00:00Z', 'venue_id' => $this->ids['venue']])
            ->assertStatus(422)->assertJsonValidationErrorFor('venue_id', 'error.details.fields');
        $this->postJson($this->orgUrl($this->orgB, 'promotions'), ['code' => 'BCODE', 'name' => 'Promo B', 'discount_type' => 'percentage', 'discount_value' => 100, 'event_id' => $this->eventA->public_id])
            ->assertStatus(422)->assertJsonValidationErrorFor('event_id', 'error.details.fields');
        $this->postJson($this->orgUrl($this->orgB, 'promotions'), ['code' => 'BCODE2', 'name' => 'Promo B2', 'discount_type' => 'percentage', 'discount_value' => 100, 'event_id' => $eventB->public_id, 'ticket_type_ids' => [$this->typeA->public_id]])
            ->assertStatus(422)->assertJsonValidationErrorFor('ticket_type_ids', 'error.details.fields');
        $this->postJson($this->orgUrl($this->orgB, 'events/'.$eventB->public_id.'/ticket-types'), ['code' => 'X', 'name' => 'X', 'category' => 'regular', 'price_minor' => 100, 'capacity' => 1, 'access_zone_ids' => [$this->ids['zone']]])
            ->assertStatus(422)->assertJsonValidationErrorFor('access_zone_ids', 'error.details.fields');
        $this->assertSame(0, $this->stock($this->typeA)['reserved']);
    }
}
