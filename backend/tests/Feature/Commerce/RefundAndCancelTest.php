<?php

declare(strict_types=1);

namespace Tests\Feature\Commerce;

use App\Domain\Events\Models\Event;
use App\Domain\Orders\Models\Order;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Sandbox\SandboxPayment;
use App\Domain\Ticketing\Models\TicketType;
use App\Domain\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\BuildsCommerce;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

final class RefundAndCancelTest extends TestCase
{
    use BuildsCatalog, BuildsCommerce, BuildsTenants, RefreshDatabase;

    private Organization $org;

    private User $owner;

    private Event $event;

    private TicketType $ticketType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
        Notification::fake();
        $this->fakeSandboxWebhooks();
        [$this->org, $this->owner] = $this->createOrganization('Org A');
        [$this->event, $this->ticketType] = $this->eventOnSale($this->org, 10);
        $this->platformSandboxAccount();
    }

    private function paidOrder(int $quantity): Order
    {
        $order = $this->orderOf($this->checkout($this->org, $this->event, [$this->ticketType->public_id => $quantity])->assertCreated());
        $this->sandboxOutcome($order, 'paid');
        $this->deliverWebhooks();

        return $order->refresh();
    }

    private function refund(Order $order, array $payload, string $key = 'refund-key-001', ?User $as = null): TestResponse
    {
        return $this->actingAsUser($as ?? $this->owner)
            ->postJson($this->orgUrl($this->org, 'orders/'.$order->public_id.'/refunds'), $payload, ['Idempotency-Key' => $key]);
    }

    public function test_full_sandbox_refund(): void
    {
        $order = $this->paidOrder(2);

        $this->refund($order, ['reason' => 'Customer request'])->assertCreated()
            ->assertJsonPath('data.attributes.amount_minor', 5000)
            ->assertJsonPath('data.attributes.kind', 'order');

        // Tickets are revoked as soon as the refund is requested.
        $this->assertSame(2, Ticket::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->where('status', 'refunded')->count());
        $this->assertSame(0, DB::table('ticket_tokens')->whereNull('revoked_at')->count());
        $this->assertSame('paid', $order->refresh()->status->value); // money not back yet

        $this->deliverWebhooks(); // PSP confirms the refund

        $order->refresh();
        $this->assertSame('refunded', $order->status->value);
        $this->assertSame(5000, $order->refunded_minor);
        $this->assertSame(5000, SandboxPayment::query()->sole()->refunded_minor);
        $this->assertSame(['total' => 10, 'reserved' => 0, 'sold' => 0], $this->stock($this->ticketType));
    }

    public function test_partial_refund_by_ticket_then_by_amount(): void
    {
        $order = $this->paidOrder(3);
        $ticket = Ticket::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->orderBy('id')->firstOrFail();

        $this->refund($order, ['ticket_ids' => [$ticket->public_id]], 'refund-key-001')->assertCreated()->assertJsonPath('data.attributes.amount_minor', 2500);
        $this->deliverWebhooks();
        $order->refresh();
        $this->assertSame('partially_refunded', $order->status->value);
        $this->assertSame(2500, $order->refunded_minor);
        $this->assertSame(2, Ticket::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->where('status', 'active')->count());
        $this->assertSame(2, $this->stock($this->ticketType)['sold']);

        // Goodwill amount: tickets stay valid.
        $this->refund($order, ['amount_minor' => 1000], 'refund-key-002')->assertCreated();
        $this->deliverWebhooks();
        $this->assertSame(3500, $order->refresh()->refunded_minor);
        $this->assertSame(2, Ticket::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->where('status', 'active')->count());

        // Beyond what is left: refused, nothing changes.
        $this->refund($order, ['amount_minor' => 4001], 'refund-key-003')->assertStatus(422)->assertJsonPath('error.code', 'refund_exceeds_balance');
        // The same ticket twice: refused.
        $this->refund($order, ['ticket_ids' => [$ticket->public_id]], 'refund-key-004')->assertStatus(422)->assertJsonPath('error.code', 'ticket_not_refundable');
        $this->assertSame(3500, $order->refresh()->refunded_minor);
    }

    public function test_refund_is_idempotent_per_key(): void
    {
        $order = $this->paidOrder(2);

        $first = $this->refund($order, ['amount_minor' => 1000])->assertCreated();
        $this->refund($order, ['amount_minor' => 1000])->assertOk()->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.id', $first->json('data.id'));
        $this->refund($order, ['amount_minor' => 2000])->assertStatus(409);
        $this->deliverWebhooks();

        $this->assertSame(1, Refund::query()->withoutGlobalScope('tenant')->count());
        $this->assertSame(1000, $order->refresh()->refunded_minor);
    }

    public function test_cancel_pending_order_releases_stock(): void
    {
        $order = $this->orderOf($this->checkout($this->org, $this->event, [$this->ticketType->public_id => 2])->assertCreated());

        $this->actingAsUser($this->owner)->postJson($this->orgUrl($this->org, 'orders/'.$order->public_id.'/cancel'))
            ->assertOk()->assertJsonPath('data.attributes.status', 'cancelled');

        $this->assertSame(['total' => 10, 'reserved' => 0, 'sold' => 0], $this->stock($this->ticketType));
        $this->assertSame('canceled', $this->latestPayment($order)->status->value);
    }

    public function test_cancel_paid_order_refunds_everything_once(): void
    {
        $order = $this->paidOrder(2);
        $url = $this->orgUrl($this->org, 'orders/'.$order->public_id.'/cancel');

        $this->actingAsUser($this->owner)->postJson($url, ['reason' => 'Event moved'])->assertOk()->assertJsonPath('data.attributes.status', 'cancelled');
        $this->actingAsUser($this->owner)->postJson($url)->assertOk();
        $this->deliverWebhooks();

        $order->refresh();
        $this->assertSame('cancelled', $order->status->value);
        $this->assertSame(5000, $order->refunded_minor);
        $this->assertSame(1, Refund::query()->withoutGlobalScope('tenant')->count());
        $this->assertSame(0, Ticket::query()->withoutGlobalScope('tenant')->where('status', 'active')->count());
    }

    public function test_unpaid_order_cannot_be_refunded(): void
    {
        $order = $this->orderOf($this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1])->assertCreated());

        $this->refund($order, [])->assertStatus(409)->assertJsonPath('error.code', 'order_not_refundable');
    }

    public function test_permissions_for_refund_and_cancel(): void
    {
        $order = $this->paidOrder(1);
        [$eventManager] = $this->addMember($this->org, ['event_manager']);
        [$finance] = $this->addMember($this->org, ['finance_manager']);
        [$seller] = $this->addMember($this->org, ['ticket_seller']);

        // Event manager sees orders but cannot move money.
        $this->actingAsUser($eventManager)->getJson($this->orgUrl($this->org, 'orders/'.$order->public_id))->assertOk();
        $this->refund($order, [], 'refund-key-em1', $eventManager)->assertForbidden();
        $this->actingAsUser($eventManager)->postJson($this->orgUrl($this->org, 'orders/'.$order->public_id.'/cancel'))->assertForbidden();
        $this->actingAsUser($seller)->postJson($this->orgUrl($this->org, 'orders/'.$order->public_id.'/resend-confirmation'))->assertForbidden();

        // Finance manager may refund and cancel.
        $this->refund($order, ['amount_minor' => 100], 'refund-key-fin', $finance)->assertCreated();
        $this->actingAsUser($finance)->postJson($this->orgUrl($this->org, 'orders/'.$order->public_id.'/resend-confirmation'))->assertStatus(202);
    }

    public function test_api_key_can_read_but_not_refund(): void
    {
        $order = $this->paidOrder(1);
        [$key] = $this->apiKey($this->org, ['orders:read']);

        $this->getJson($this->orgUrl($this->org, 'orders/'.$order->public_id), ['X-API-Key' => $key])->assertOk()
            ->assertJsonMissingPath('data.attributes.tickets.0.qr_token');
        $this->postJson($this->orgUrl($this->org, 'orders/'.$order->public_id.'/refunds'), [], ['X-API-Key' => $key, 'Idempotency-Key' => 'refund-key-api'])->assertForbidden();
        $this->assertSame(0, Refund::query()->withoutGlobalScope('tenant')->count());
    }
}
