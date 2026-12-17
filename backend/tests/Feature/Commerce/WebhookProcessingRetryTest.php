<?php

declare(strict_types=1);

namespace Tests\Feature\Commerce;

use App\Domain\Events\Models\Event;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Contracts\PaymentProvider;
use App\Domain\Payments\Data\CreatePaymentRequest;
use App\Domain\Payments\Data\ProviderPayment;
use App\Domain\Payments\Data\ProviderRefund;
use App\Domain\Payments\Data\WebhookNotification;
use App\Domain\Payments\Exceptions\ProviderUnavailable;
use App\Domain\Payments\Jobs\ProcessPaymentWebhook;
use App\Domain\Payments\Models\PaymentAccount;
use App\Domain\Payments\Models\PaymentWebhookEvent;
use App\Domain\Payments\Sandbox\SandboxProvider;
use App\Domain\Ticketing\Models\TicketType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\BuildsCommerce;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Webhook processing failures are retried safely; oversized bodies are refused. */
final class WebhookProcessingRetryTest extends TestCase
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

    public function test_failed_processing_is_retried_and_issues_tickets_once(): void
    {
        $order = $this->orderOf($this->checkout($this->org, $this->event, [$this->ticketType->public_id => 2])->assertCreated());
        $this->sandboxOutcome($order, 'paid');

        // The webhook is accepted and queued; the status fetch then fails.
        Queue::fake([ProcessPaymentWebhook::class]);
        $this->deliverWebhooks();
        $event = PaymentWebhookEvent::query()->where('signature_valid', true)->sole();

        $real = $this->app->make(SandboxProvider::class);
        $this->app->bind(SandboxProvider::class, static fn (): PaymentProvider => new StatusFetchFails($real));
        try {
            $this->app->call([new ProcessPaymentWebhook($event->id), 'handle']);
            $this->fail('Expected the job to fail so the queue retries it.');
        } catch (ProviderUnavailable) {
        }
        $this->assertSame(PaymentWebhookEvent::FAILED, $event->refresh()->processing_status);
        $this->assertSame(0, $this->ticketCount($order));
        $this->assertSame('pending_payment', $order->refresh()->status->value);

        // Provider reachable again: the retry processes the same event, twice is harmless.
        $this->app->offsetUnset(SandboxProvider::class);
        $this->app->call([new ProcessPaymentWebhook($event->id), 'handle']);
        $this->app->call([new ProcessPaymentWebhook($event->id), 'handle']);

        $this->assertSame(PaymentWebhookEvent::PROCESSED, $event->refresh()->processing_status);
        $this->assertSame(2, $event->attempts);
        $this->assertSame(2, $this->ticketCount($order));
        $this->assertSame('paid', $order->refresh()->status->value);
    }

    public function test_oversized_webhook_body_is_refused(): void
    {
        $this->postWebhook(str_repeat('x', 64 * 1024 + 1), 't=1,v1=00')
            ->assertStatus(413)->assertJsonPath('error.code', 'payload_too_large');
        $this->assertSame(0, PaymentWebhookEvent::query()->count());
    }

    public function test_unknown_provider_is_not_found(): void
    {
        $this->call('POST', '/api/v1/webhooks/payments/nope', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], '{}')
            ->assertNotFound();
    }
}

/** Delegates to the sandbox but cannot fetch payment status (provider outage). */
final class StatusFetchFails implements PaymentProvider
{
    public function __construct(private readonly PaymentProvider $inner) {}

    public function key(): string
    {
        return $this->inner->key();
    }

    public function createPayment(PaymentAccount $account, CreatePaymentRequest $request): ProviderPayment
    {
        return $this->inner->createPayment($account, $request);
    }

    public function retrievePayment(PaymentAccount $account, string $paymentRef): ProviderPayment
    {
        throw new ProviderUnavailable('timeout');
    }

    public function cancelPayment(PaymentAccount $account, string $paymentRef): ProviderPayment
    {
        return $this->inner->cancelPayment($account, $paymentRef);
    }

    public function createRefund(PaymentAccount $account, string $paymentRef, int $amountMinor, string $currency, string $merchantReference): ProviderRefund
    {
        return $this->inner->createRefund($account, $paymentRef, $amountMinor, $currency, $merchantReference);
    }

    public function retrieveRefund(PaymentAccount $account, string $paymentRef, string $refundRef): ProviderRefund
    {
        return $this->inner->retrieveRefund($account, $paymentRef, $refundRef);
    }

    public function webhookAccountRef(string $rawBody): ?string
    {
        return $this->inner->webhookAccountRef($rawBody);
    }

    public function verifyWebhook(PaymentAccount $account, string $rawBody, array $headers): WebhookNotification
    {
        return $this->inner->verifyWebhook($account, $rawBody, $headers);
    }
}
