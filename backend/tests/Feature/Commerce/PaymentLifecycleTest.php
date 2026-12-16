<?php

declare(strict_types=1);

namespace Tests\Feature\Commerce;

use App\Domain\Events\Models\Event;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Models\PaymentAccount;
use App\Domain\Payments\Models\PaymentWebhookEvent;
use App\Domain\Ticketing\Models\TicketType;
use App\Domain\Tickets\Notifications\OrderConfirmationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\BuildsCommerce;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

final class PaymentLifecycleTest extends TestCase
{
    use BuildsCatalog, BuildsCommerce, BuildsTenants, RefreshDatabase;

    private Organization $org;

    private Event $event;

    private TicketType $ticketType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
        Notification::fake();
        $this->fakeSandboxWebhooks();
        [$this->org] = $this->createOrganization('Org A');
        [$this->event, $this->ticketType] = $this->eventOnSale($this->org, 10);
        $this->platformSandboxAccount();
    }

    public function test_successful_payment_issues_tickets_once_after_the_webhook(): void
    {
        $response = $this->checkout($this->org, $this->event, [$this->ticketType->public_id => 2])
            ->assertCreated()
            ->assertJsonPath('data.order.attributes.status', 'pending_payment')
            ->assertJsonPath('data.order.attributes.total_minor', 5000)
            ->assertJsonPath('data.order.attributes.payment.status', 'open')
            ->assertJsonPath('data.order.attributes.tickets', []);
        $this->assertStringContainsString('/sandbox-psp/checkout/sbx_tr_', (string) $response->json('data.order.attributes.payment.checkout_url'));
        $order = $this->orderOf($response);
        $this->assertSame(['total' => 10, 'reserved' => 2, 'sold' => 0], $this->stock($this->ticketType));

        $this->sandboxOutcome($order, 'paid');
        // The PSP has the money, but nothing is issued before TicketOS hears and verifies it.
        $this->assertSame(0, $this->ticketCount($order));

        $this->deliverWebhooks();

        $order->refresh();
        $this->assertSame('paid', $order->status->value);
        $this->assertSame(2, $this->ticketCount($order));
        $this->assertSame(['total' => 10, 'reserved' => 0, 'sold' => 2], $this->stock($this->ticketType));
        Notification::assertSentOnDemand(OrderConfirmationNotification::class);

        $this->getJson('/api/v1/storefront/orders/'.$order->public_id, ['X-Order-Token' => $response->json('data.access_token')])
            ->assertOk()
            ->assertJsonPath('data.attributes.status', 'paid')
            ->assertJsonCount(2, 'data.attributes.tickets')
            ->assertJsonPath('data.attributes.tickets.0.status', 'active');
    }

    public function test_failed_payment_issues_nothing_and_can_be_retried(): void
    {
        $response = $this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1])->assertCreated();
        $order = $this->orderOf($response);
        $token = $response->json('data.access_token');

        $this->sandboxOutcome($order, 'failed');
        $this->deliverWebhooks();
        $this->assertSame('pending_payment', $order->refresh()->status->value);
        $this->assertSame('failed', $this->latestPayment($order)->status->value);
        $this->assertSame(0, $this->ticketCount($order));

        $this->postJson('/api/v1/storefront/orders/'.$order->public_id.'/payments', [], ['X-Order-Token' => $token])
            ->assertCreated()
            ->assertJsonPath('data.attributes.payment.attempt', 2)
            ->assertJsonPath('data.attributes.payment.status', 'open');

        $this->sandboxOutcome($order, 'paid');
        $this->deliverWebhooks();
        $this->assertSame('paid', $order->refresh()->status->value);
        $this->assertSame(1, $this->ticketCount($order));
    }

    public function test_pending_payment_issues_nothing_until_it_is_paid(): void
    {
        $order = $this->orderOf($this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1])->assertCreated());

        $this->sandboxOutcome($order, 'pending');
        $this->deliverWebhooks();
        $this->assertSame('pending', $this->latestPayment($order)->status->value);
        $this->assertSame(0, $this->ticketCount($order));

        $this->sandboxOutcome($order, 'paid');
        $this->deliverWebhooks();
        $this->assertSame(1, $this->ticketCount($order));
    }

    public function test_browser_return_without_payment_gives_no_ticket(): void
    {
        $response = $this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1])->assertCreated();
        $order = $this->orderOf($response);

        // The buyer comes back from the PSP page without paying; the status poll asks the PSP.
        $this->travel(20)->seconds();
        $this->getJson('/api/v1/storefront/orders/'.$order->public_id, ['X-Order-Token' => $response->json('data.access_token')])
            ->assertOk()
            ->assertJsonPath('data.attributes.status', 'pending_payment')
            ->assertJsonPath('data.attributes.tickets', []);
    }

    public function test_status_poll_confirms_a_payment_whose_webhook_never_arrived(): void
    {
        $response = $this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1])->assertCreated();
        $order = $this->orderOf($response);
        $this->sandboxOutcome($order, 'paid');
        $this->capturedWebhooks = []; // the webhook is lost

        $this->travel(20)->seconds();
        $this->getJson('/api/v1/storefront/orders/'.$order->public_id, ['X-Order-Token' => $response->json('data.access_token')])
            ->assertOk()
            ->assertJsonPath('data.attributes.status', 'paid')
            ->assertJsonCount(1, 'data.attributes.tickets');
    }

    public function test_duplicate_webhook_does_not_issue_twice(): void
    {
        $order = $this->orderOf($this->checkout($this->org, $this->event, [$this->ticketType->public_id => 2])->assertCreated());
        $this->sandboxOutcome($order, 'paid');
        $webhook = $this->capturedWebhooks[0];
        $this->deliverWebhooks();

        $this->postWebhook($webhook['body'], $webhook['signature'])->assertOk()->assertJsonPath('data.duplicate', true);
        $this->postWebhook($webhook['body'], $webhook['signature'])->assertOk()->assertJsonPath('data.duplicate', true);

        $this->assertSame(2, $this->ticketCount($order));
        $this->assertSame(1, PaymentWebhookEvent::query()->where('signature_valid', true)->count());
    }

    public function test_invalid_signature_is_rejected_and_does_not_block_the_real_event(): void
    {
        $order = $this->orderOf($this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1])->assertCreated());
        $this->sandboxOutcome($order, 'paid');
        $webhook = $this->capturedWebhooks[0];

        // Forged: same event ID and account, wrong secret.
        $forged = 't='.time().',v1='.hash_hmac('sha256', time().'.'.$webhook['body'], 'wrong-secret');
        $this->postWebhook($webhook['body'], $forged)->assertStatus(401)->assertJsonPath('error.code', 'webhook_signature_invalid');
        $this->postWebhook($webhook['body'], 'garbage')->assertStatus(401);
        // Replay outside the tolerance window.
        $old = time() - 3600;
        $secret = PaymentAccount::query()->firstOrFail()->webhook_secret;
        $this->postWebhook($webhook['body'], 't='.$old.',v1='.hash_hmac('sha256', $old.'.'.$webhook['body'], $secret))->assertStatus(401);
        $this->assertSame(0, $this->ticketCount($order));

        $this->deliverWebhooks();
        $this->assertSame(1, $this->ticketCount($order));
        $this->assertSame(3, PaymentWebhookEvent::query()->where('signature_valid', false)->whereNull('provider_event_id')->count());
    }

    public function test_out_of_order_webhooks_converge_on_paid(): void
    {
        $order = $this->orderOf($this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1])->assertCreated());
        $this->sandboxOutcome($order, 'pending');
        $this->sandboxOutcome($order, 'paid');
        [$pending, $paid] = $this->capturedWebhooks;
        $this->capturedWebhooks = [];

        $this->postWebhook($paid['body'], $paid['signature'])->assertOk();
        $this->postWebhook($pending['body'], $pending['signature'])->assertOk();

        $this->assertSame('paid', $this->latestPayment($order)->status->value);
        $this->assertSame('paid', $order->refresh()->status->value);
        $this->assertSame(1, $this->ticketCount($order));
    }

    public function test_checkout_retry_with_same_key_returns_same_order(): void
    {
        $key = (string) Str::uuid();
        $first = $this->checkout($this->org, $this->event, [$this->ticketType->public_id => 2], key: $key)->assertCreated();
        $this->checkout($this->org, $this->event, [$this->ticketType->public_id => 2], key: $key)
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.order.id', $first->json('data.order.id'))
            ->assertJsonPath('data.order.attributes.payment.id', $first->json('data.order.attributes.payment.id'));
        $this->checkout($this->org, $this->event, [$this->ticketType->public_id => 3], key: $key)->assertStatus(409);

        $this->assertSame(['total' => 10, 'reserved' => 2, 'sold' => 0], $this->stock($this->ticketType));
    }
}
