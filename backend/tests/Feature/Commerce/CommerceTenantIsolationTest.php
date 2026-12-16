<?php

declare(strict_types=1);

namespace Tests\Feature\Commerce;

use App\Domain\Orders\Models\Order;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentAccount;
use App\Domain\Payments\Models\Refund;
use App\Domain\Storefront\Models\OrganizationDomain;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\BuildsCommerce;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Organizer A can never read or change commerce data of organizer B. */
final class CommerceTenantIsolationTest extends TestCase
{
    use BuildsCatalog, BuildsCommerce, BuildsTenants, RefreshDatabase;

    private Organization $a;

    private User $ownerA;

    private Organization $b;

    private Order $orderB;

    private Refund $refundB;

    private OrganizationDomain $domainB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
        Notification::fake();
        $this->fakeSandboxWebhooks();
        $this->platformSandboxAccount();
        [$this->a, $this->ownerA] = $this->createOrganization('Org A');
        [$this->b, $ownerB] = $this->createOrganization('Org B');

        [$event, $type] = $this->eventOnSale($this->b, 10);
        $this->orderB = $this->orderOf($this->checkout($this->b, $event, [$type->public_id => 2])->assertCreated());
        $this->sandboxOutcome($this->orderB, 'paid');
        $this->deliverWebhooks();
        $this->actingAsUser($ownerB)->postJson($this->orgUrl($this->b, 'orders/'.$this->orderB->public_id.'/refunds'), ['amount_minor' => 100], ['Idempotency-Key' => 'b-refund-01'])->assertCreated();
        $this->refundB = Refund::query()->withoutGlobalScope('tenant')->sole();
        $this->actingAsUser($ownerB)->postJson($this->orgUrl($this->b, 'domains'), ['domain' => 'tickets.org-b.example'])->assertCreated();
        $this->domainB = OrganizationDomain::query()->withoutGlobalScope('tenant')->sole();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function foreignResources(): array
    {
        return [
            'show order' => ['GET', 'orders/{order}'],
            'refund order' => ['POST', 'orders/{order}/refunds'],
            'cancel order' => ['POST', 'orders/{order}/cancel'],
            'resend confirmation' => ['POST', 'orders/{order}/resend-confirmation'],
            'retry refund' => ['POST', 'refunds/{refund}/retry'],
            'verify domain' => ['POST', 'domains/{domain}/verify'],
            'delete domain' => ['DELETE', 'domains/{domain}'],
        ];
    }

    #[DataProvider('foreignResources')]
    public function test_ids_of_b_inside_a_url_are_not_found(string $method, string $path): void
    {
        $path = str_replace(['{order}', '{refund}', '{domain}'], [$this->orderB->public_id, $this->refundB->public_id, $this->domainB->public_id], $path);

        $this->actingAsUser($this->ownerA)->json($method, $this->orgUrl($this->a, $path), [], ['Idempotency-Key' => 'a-key-0001'])->assertNotFound();

        $this->assertSame('paid', $this->orderB->refresh()->status->value);
        $this->assertSame(1, Refund::query()->withoutGlobalScope('tenant')->count());
        $this->assertNotNull($this->domainB->fresh());
    }

    public function test_b_is_not_reachable_through_a_tenant_route_of_b(): void
    {
        // Same convention as Sprint 1: another tenant does not exist for you (404, no enumeration).
        $this->actingAsUser($this->ownerA)->getJson($this->orgUrl($this->b, 'orders'))->assertNotFound();
        $this->actingAsUser($this->ownerA)->getJson($this->orgUrl($this->b, 'commerce-settings'))->assertNotFound();
    }

    public function test_listings_only_contain_own_data(): void
    {
        $this->actingAsUser($this->ownerA)->getJson($this->orgUrl($this->a, 'orders'))->assertOk()->assertJsonCount(0, 'data');
        $this->actingAsUser($this->ownerA)->getJson($this->orgUrl($this->a, 'orders?event_id='.$this->orderB->event()->withoutGlobalScope('tenant')->value('public_id')))->assertOk()->assertJsonCount(0, 'data');
        $this->actingAsUser($this->ownerA)->getJson($this->orgUrl($this->a, 'domains'))->assertOk()->assertJsonCount(0, 'data');
        $this->actingAsUser($this->ownerA)->getJson($this->orgUrl($this->a, 'commerce-settings'))->assertOk()->assertJsonCount(0, 'data.accounts');
    }

    public function test_api_key_of_a_cannot_read_orders_of_b(): void
    {
        [$key] = $this->apiKey($this->a, ['orders:read']);

        $this->getJson($this->orgUrl($this->a, 'orders/'.$this->orderB->public_id), ['X-API-Key' => $key])->assertNotFound();
        $this->getJson($this->orgUrl($this->b, 'orders'), ['X-API-Key' => $key])->assertNotFound();
    }

    public function test_organization_route_settings_cannot_select_another_tenants_account(): void
    {
        $accountB = $this->sandboxAccount($this->b);
        // A switches to its own-PSP route but owns no account: payment refused, B's account never used.
        $this->actingAsUser($this->ownerA)->putJson($this->orgUrl($this->a, 'commerce-settings'), ['payment_route' => 'organizer', 'organization_id' => $this->b->id])
            ->assertOk()->assertJsonPath('data.route_ready', false);

        [$event, $type] = $this->eventOnSale($this->a, 5);
        $response = $this->checkout($this->a, $event, [$type->public_id => 1])->assertCreated()
            ->assertJsonPath('data.payment_error', 'payment_method_unavailable');
        $this->assertSame(0, Payment::query()->withoutGlobalScope('tenant')->where('payment_account_id', $accountB->id)->count());
        $this->assertSame(0, $this->ticketCount($this->orderOf($response)));
    }

    public function test_storefront_order_needs_its_own_token(): void
    {
        [$event, $type] = $this->eventOnSale($this->a, 5);
        $tokenA = $this->checkout($this->a, $event, [$type->public_id => 1])->assertCreated()->json('data.access_token');

        $this->getJson('/api/v1/storefront/orders/'.$this->orderB->public_id, ['X-Order-Token' => $tokenA])->assertNotFound();
        $this->getJson('/api/v1/storefront/orders/'.$this->orderB->public_id)->assertNotFound();
        $this->postJson('/api/v1/storefront/orders/'.$this->orderB->public_id.'/payments', [], ['X-Order-Token' => $tokenA])->assertNotFound();
    }

    public function test_ticket_pdf_requires_a_valid_signature(): void
    {
        $this->get('/api/v1/storefront/orders/'.$this->orderB->public_id.'/tickets.pdf')->assertForbidden();

        $url = URL::temporarySignedRoute('api.v1.storefront.orders.tickets-pdf', now()->addMinutes(5), ['order' => $this->orderB->public_id]);
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', (string) $response->getContent());
        $this->assertStringNotContainsString('buyer@example.test', (string) $response->getContent());

        $this->travel(10)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_domain_is_unique_across_tenants_without_leaking_owner(): void
    {
        $this->actingAsUser($this->ownerA)->postJson($this->orgUrl($this->a, 'domains'), ['domain' => 'TICKETS.org-b.example'])
            ->assertStatus(409)->assertJsonPath('error.code', 'domain_taken')->assertJsonMissingPath('error.details.organization');
    }

    public function test_payment_accounts_never_expose_secrets(): void
    {
        $this->actingAsUser($this->ownerA)->postJson($this->orgUrl($this->a, 'payment-accounts/sandbox'))->assertCreated();
        $response = $this->actingAsUser($this->ownerA)->getJson($this->orgUrl($this->a, 'commerce-settings'))->assertOk();

        $this->assertStringNotContainsString('webhook_secret', (string) $response->getContent());
        $this->assertStringNotContainsString(PaymentAccount::query()->where('organization_id', $this->a->id)->sole()->webhook_secret, (string) $response->getContent());
    }
}
