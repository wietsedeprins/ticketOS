<?php

declare(strict_types=1);

namespace Tests\Feature\Commerce;

use App\Domain\Events\Enums\EventVisibility;
use App\Domain\Organizations\Enums\OrganizationStatus;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Storefront\Models\OrganizationDomain;
use App\Domain\Storefront\Services\DnsTxtResolver;
use App\Domain\Ticketing\Enums\TicketVisibility;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\BuildsCommerce;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

final class StorefrontCatalogTest extends TestCase
{
    use BuildsCatalog, BuildsCommerce, BuildsTenants, RefreshDatabase;

    private Organization $org;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
        Notification::fake();
        $this->fakeSandboxWebhooks();
        $this->platformSandboxAccount();
        [$this->org, $this->owner] = $this->createOrganization('Org A');
    }

    public function test_event_page_shows_server_prices_and_availability_buckets_only(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 12);
        $hidden = $this->makeTicketType($this->org, $event, ['visibility' => TicketVisibility::Hidden->value, 'capacity' => 5]);

        $response = $this->getJson('/api/v1/storefront/organizations/'.$this->org->slug.'/events/'.$event->slug)
            ->assertOk()
            ->assertJsonPath('data.event.attributes.name', 'Synthetic Festival')
            ->assertJsonPath('data.channel', 'organizer_store')
            ->assertJsonCount(1, 'data.ticket_types')
            ->assertJsonPath('data.ticket_types.0.id', $type->public_id)
            ->assertJsonPath('data.ticket_types.0.price_minor', 2500)
            ->assertJsonPath('data.ticket_types.0.on_sale', true)
            ->assertJsonPath('data.ticket_types.0.availability', 'available');
        $this->assertStringNotContainsString($hidden->public_id, (string) $response->getContent());
        foreach (['capacity', 'total_quantity', 'reserved', 'sold', 'organization_id'] as $field) {
            $this->assertStringNotContainsString('"'.$field, (string) $response->getContent());
        }

        // Down to 10 left: shown as "limited", never as a number.
        $this->checkout($this->org, $event, [$type->public_id => 2])->assertCreated();
        $this->getJson('/api/v1/storefront/organizations/'.$this->org->slug.'/events/'.$event->slug)
            ->assertJsonPath('data.ticket_types.0.availability', 'limited');
    }

    public function test_only_visible_events_of_active_organizations_are_listed(): void
    {
        [$public] = $this->eventOnSale($this->org);
        $unlisted = $this->makeEvent($this->org, ['name' => 'Unlisted show', 'visibility' => EventVisibility::Unlisted->value]);
        $this->makeTicketType($this->org, $unlisted);
        $unlisted = $this->publish($this->org, $unlisted);
        $draft = $this->makeEvent($this->org, ['name' => 'Draft show']);
        $this->makeTicketType($this->org, $draft);

        $this->getJson('/api/v1/storefront/events')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $public->public_id);
        $this->getJson('/api/v1/storefront/organizations/'.$this->org->slug)->assertOk()->assertJsonCount(1, 'data.events');
        // Unlisted: reachable by link, not listed. Draft: not reachable.
        $this->getJson('/api/v1/storefront/organizations/'.$this->org->slug.'/events/'.$unlisted->slug)->assertOk();
        $this->getJson('/api/v1/storefront/organizations/'.$this->org->slug.'/events/'.$draft->slug)->assertNotFound();
        $this->checkout($this->org, $draft, [])->assertStatus(422);

        $this->org->forceFill(['status' => OrganizationStatus::Suspended])->save();
        $this->getJson('/api/v1/storefront/events')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/storefront/organizations/'.$this->org->slug)->assertNotFound();
    }

    public function test_branding_is_shown_on_the_organizer_shop(): void
    {
        $this->actingAsUser($this->owner)->putJson($this->orgUrl($this->org, 'branding'), [
            'display_name' => 'Synthetic Events', 'primary_color' => '#1A2B3C', 'tagline' => 'Live',
        ])->assertOk()->assertJsonPath('data.primary_color', '#1a2b3c');
        $this->actingAsUser($this->owner)->putJson($this->orgUrl($this->org, 'branding'), ['primary_color' => 'red'])->assertStatus(422);

        $this->getJson('/api/v1/storefront/organizations/'.$this->org->slug)->assertOk()
            ->assertJsonPath('data.organization.name', 'Synthetic Events')
            ->assertJsonPath('data.organization.branding.primary_color', '#1a2b3c');

        [$member] = $this->addMember($this->org, ['ticket_seller']);
        $this->actingAsUser($member)->putJson($this->orgUrl($this->org, 'branding'), ['tagline' => 'x'])->assertForbidden();
    }

    public function test_custom_domain_is_only_served_after_dns_verification(): void
    {
        $dns = new class implements DnsTxtResolver
        {
            /** @var array<string, list<string>> */
            public array $records = [];

            public function txt(string $name): array
            {
                return $this->records[$name] ?? [];
            }
        };
        $this->app->instance(DnsTxtResolver::class, $dns);

        $created = $this->actingAsUser($this->owner)->postJson($this->orgUrl($this->org, 'domains'), ['domain' => 'Tickets.Synthetic-Events.example'])
            ->assertCreated()
            ->assertJsonPath('data.attributes.domain', 'tickets.synthetic-events.example')
            ->assertJsonPath('data.attributes.status', 'pending');
        $txt = $created->json('data.attributes.dns.txt');

        $this->getJson('/api/v1/storefront/domains/resolve?host=tickets.synthetic-events.example')->assertNotFound();
        $this->get('/api/v1/storefront/domains/tls-allowed?domain=tickets.synthetic-events.example')->assertNotFound();

        $verify = $this->orgUrl($this->org, 'domains/'.$created->json('data.id').'/verify');
        $this->actingAsUser($this->owner)->postJson($verify)->assertOk()->assertJsonPath('data.attributes.status', 'pending');

        $dns->records[$txt['name']] = [$txt['value']];
        $this->actingAsUser($this->owner)->postJson($verify)->assertOk()->assertJsonPath('data.attributes.status', 'verified');
        $this->getJson('/api/v1/storefront/domains/resolve?host=TICKETS.synthetic-events.example')->assertOk()->assertJsonPath('data.organization', $this->org->slug);
        $this->get('/api/v1/storefront/domains/tls-allowed?domain=tickets.synthetic-events.example')->assertOk();

        // Record removed: the scheduled re-check takes the domain offline again.
        $dns->records = [];
        $this->travel(11)->minutes();
        $this->artisan('ticketos:domains-verify')->assertSuccessful();
        $this->assertSame('failed', OrganizationDomain::query()->withoutGlobalScope('tenant')->sole()->status->value);
        $this->get('/api/v1/storefront/domains/tls-allowed?domain=tickets.synthetic-events.example')->assertNotFound();
    }

    public function test_platform_hosts_cannot_be_claimed_and_input_is_validated(): void
    {
        config(['ticketos.storefront.cname_target' => 'shops.ticketos.example']);
        foreach (['shops.ticketos.example', 'evil.shops.ticketos.example', 'localhost'] as $reserved) {
            $this->actingAsUser($this->owner)->postJson($this->orgUrl($this->org, 'domains'), ['domain' => $reserved])->assertStatus(422);
        }
        foreach (['https://x.example', '*.x.example', '10.0.0.1', 'x.example/path'] as $invalid) {
            $this->actingAsUser($this->owner)->postJson($this->orgUrl($this->org, 'domains'), ['domain' => $invalid])->assertStatus(422);
        }
    }

    public function test_sandbox_checkout_page_completes_payment_and_redirects_without_status(): void
    {
        [$event, $type] = $this->eventOnSale($this->org);
        $order = $this->orderOf($this->checkout($this->org, $event, [$type->public_id => 1])->assertCreated());
        $ref = (string) $this->latestPayment($order)->provider_payment_ref;

        $this->get('/sandbox-psp/checkout/'.$ref)->assertOk()->assertSee('no real payment', false);
        $this->withoutMiddleware(ValidateCsrfToken::class)
            ->post('/sandbox-psp/checkout/'.$ref, ['outcome' => 'paid'])
            ->assertRedirect(config('ticketos.frontend.storefront_url').'/orders/'.$order->public_id.'/return');

        $this->assertSame(0, $this->ticketCount($order)); // the redirect alone is no proof
        $this->deliverWebhooks();
        $this->assertSame(1, $this->ticketCount($order));
    }

    public function test_sandbox_pages_do_not_exist_when_sandbox_is_disabled(): void
    {
        config(['ticketos.payments.sandbox_enabled' => false]);
        $this->get('/sandbox-psp/checkout/sbx_tr_aaaaaaaaaaaaaaaaaaaa')->assertNotFound();
    }
}
