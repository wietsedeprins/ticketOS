<?php

declare(strict_types=1);

namespace Tests\Feature\Commerce;

use App\Domain\Events\Models\Event;
use App\Domain\Orders\Models\Order;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Contracts\PaymentProvider;
use App\Domain\Payments\Data\CreatePaymentRequest;
use App\Domain\Payments\Data\ProviderPayment;
use App\Domain\Payments\Data\ProviderRefund;
use App\Domain\Payments\Data\WebhookNotification;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Exceptions\InvalidWebhook;
use App\Domain\Payments\Exceptions\ProviderUnavailable;
use App\Domain\Payments\Models\PaymentAccount;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Sandbox\SandboxPayment;
use App\Domain\Payments\Sandbox\SandboxProvider;
use App\Domain\Payments\Sandbox\SandboxPsp;
use App\Domain\Payments\Services\OrderPayments;
use App\Domain\Ticketing\Models\TicketType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\BuildsCommerce;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

final class PaymentEdgeCasesTest extends TestCase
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
        [$this->event, $this->ticketType] = $this->eventOnSale($this->org, 2);
        $this->platformSandboxAccount();
    }

    public function test_provider_timeout_keeps_order_and_retry_starts_payment(): void
    {
        $this->app->bind(SandboxProvider::class, static fn (): PaymentProvider => new UnreachableProvider);
        $key = (string) Str::uuid();

        $response = $this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1], key: $key)
            ->assertCreated()
            ->assertJsonPath('data.payment_error', 'payment_provider_unavailable')
            ->assertJsonPath('data.order.attributes.payment.status', 'creation_failed');
        $order = $this->orderOf($response);
        $this->assertSame(0, $this->ticketCount($order));

        // Provider back: the same checkout retry starts the payment, no second order or reservation.
        $this->app->offsetUnset(SandboxProvider::class);
        $this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1], key: $key)
            ->assertOk()
            ->assertJsonPath('data.order.id', $order->public_id)
            ->assertJsonPath('data.order.attributes.payment.attempt', 2)
            ->assertJsonPath('data.order.attributes.payment.status', 'open');
        $this->assertSame(1, $this->stock($this->ticketType)['reserved']);
    }

    public function test_checkout_requires_a_uuid_idempotency_key_and_says_so(): void
    {
        $payload = $this->checkoutPayload($this->org, $this->event, [$this->ticketType->public_id => 1]);

        $this->postJson('/api/v1/storefront/checkout', $payload)
            ->assertStatus(400)->assertJsonPath('error.code', 'idempotency_key_required');
        $this->postJson('/api/v1/storefront/checkout', $payload, ['Idempotency-Key' => 'demo-checkout-001', 'Accept-Language' => 'en'])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'idempotency_key_invalid')
            ->assertJsonPath('error.message', __('orders.errors.idempotency_key_not_uuid', [], 'en'));
        $this->assertSame(0, Order::query()->withoutGlobalScope('tenant')->count());
        $this->assertSame(0, $this->stock($this->ticketType)['reserved']);
    }

    public function test_unpaid_order_expires_releases_stock_and_cancels_the_psp_payment(): void
    {
        $order = $this->orderOf($this->checkout($this->org, $this->event, [$this->ticketType->public_id => 2])->assertCreated());
        $this->travel(16)->minutes();

        $this->artisan('ticketos:orders-expire')->assertSuccessful();

        $this->assertSame('expired', $order->refresh()->status->value);
        $this->assertSame('canceled', $this->latestPayment($order)->status->value);
        $this->assertSame(['total' => 2, 'reserved' => 0, 'sold' => 0], $this->stock($this->ticketType));
        $this->assertSame(0, $this->ticketCount($order));
    }

    public function test_payment_after_reservation_expiry_is_accepted_when_stock_is_left(): void
    {
        $order = $this->orderOf($this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1])->assertCreated());
        $this->travel(16)->minutes();
        $this->artisan('ticketos:reservations-expire')->assertSuccessful();
        $this->assertSame(0, $this->stock($this->ticketType)['reserved']);

        $this->forceSandboxPaid($order);
        $this->deliverWebhooks();

        $this->assertSame('paid', $order->refresh()->status->value);
        $this->assertSame(1, $this->ticketCount($order));
        $this->assertSame(['total' => 2, 'reserved' => 0, 'sold' => 1], $this->stock($this->ticketType));
    }

    public function test_payment_after_expiry_without_stock_is_refunded_automatically(): void
    {
        $late = $this->orderOf($this->checkout($this->org, $this->event, [$this->ticketType->public_id => 2])->assertCreated());
        $this->travel(16)->minutes();
        $this->artisan('ticketos:reservations-expire')->assertSuccessful();

        // Meanwhile someone else buys the last tickets.
        $other = $this->orderOf($this->checkout($this->org, $this->event, [$this->ticketType->public_id => 2], ['buyer' => ['email' => 'other@example.test', 'first_name' => 'O', 'last_name' => 'B']])->assertCreated());
        $this->sandboxOutcome($other, 'paid');
        $this->deliverWebhooks();

        $this->forceSandboxPaid($late);
        $this->deliverWebhooks();
        $this->deliverWebhooks(); // the refund.updated webhook from the PSP

        $late->refresh();
        $this->assertSame('expired', $late->status->value);
        $this->assertSame(0, $this->ticketCount($late));
        $refund = Refund::query()->withoutGlobalScope('tenant')->where('order_id', $late->id)->sole();
        $this->assertSame(Refund::KIND_UNALLOCATED, $refund->kind);
        $this->assertSame(5000, $refund->amount_minor);
        $this->assertSame('refunded', $refund->status->value);
        $this->assertSame(['total' => 2, 'reserved' => 0, 'sold' => 2], $this->stock($this->ticketType));
    }

    public function test_second_successful_payment_is_refunded_and_issues_nothing_extra(): void
    {
        $order = $this->orderOf($this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1])->assertCreated());
        $first = $this->latestPayment($order);
        // Locally the first attempt looked abandoned, so the buyer started a second one...
        $first->forceFill(['status' => PaymentStatus::Canceled])->save();
        app(OrderPayments::class)->start($order);
        $second = $this->latestPayment($order);
        $this->assertSame(2, $second->attempt);

        // ...and both end up paid at the PSP.
        app(SandboxPsp::class)->complete((string) $first->provider_payment_ref, 'paid');
        app(SandboxPsp::class)->complete((string) $second->provider_payment_ref, 'paid');
        $this->deliverWebhooks();
        $this->deliverWebhooks();

        $this->assertSame('paid', $order->refresh()->status->value);
        $this->assertSame(1, $this->ticketCount($order));
        $this->assertSame($first->id, $order->accepted_payment_id);
        $refund = Refund::query()->withoutGlobalScope('tenant')->where('payment_id', $second->id)->sole();
        $this->assertSame('refunded', $refund->status->value);
        $this->assertSame(0, $order->refunded_minor);
    }

    public function test_client_cannot_set_prices_totals_or_fees(): void
    {
        $response = $this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1], [
            'total_minor' => 1,
            'subtotal_minor' => 1,
            'service_fee_minor' => 0,
            'price_minor' => 1,
            'items' => [['ticket_type_id' => $this->ticketType->public_id, 'quantity' => 1, 'unit_price_minor' => 1, 'price_minor' => 1]],
        ])->assertCreated();

        $response->assertJsonPath('data.order.attributes.total_minor', 2500)
            ->assertJsonPath('data.order.attributes.items.0.unit_price_minor', 2500);
        $this->assertSame(2500, SandboxPayment::query()->sole()->amount_minor);
    }

    public function test_discount_cannot_be_forged_and_invalid_codes_are_refused(): void
    {
        $this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1], ['promotion_code' => 'FREE100', 'discount_minor' => 2500])
            ->assertStatus(422);
        $this->assertSame(0, Order::query()->withoutGlobalScope('tenant')->count());
        $this->assertSame(0, $this->stock($this->ticketType)['reserved']);
    }

    public function test_service_fee_and_included_tax_come_from_commerce_settings(): void
    {
        $this->org->forceFill(['settings_json' => ['commerce' => [
            'ticket_tax_rate_bp' => 600, 'service_fee_fixed_minor' => 100, 'service_fee_rate_bp' => 200, 'service_fee_tax_rate_bp' => 2100,
        ]]])->save();

        // 2 × 25.00 = 50.00; fee = 2 × 1.00 + 2 % of 50.00 = 3.00; total 53.00.
        // Tax included: 50.00 × 6/106 = 2.83 and 3.00 × 21/121 = 0.52 → 3.35.
        $this->checkout($this->org, $this->event, [$this->ticketType->public_id => 2])->assertCreated()
            ->assertJsonPath('data.order.attributes.subtotal_minor', 5000)
            ->assertJsonPath('data.order.attributes.service_fee_minor', 300)
            ->assertJsonPath('data.order.attributes.tax_minor', 335)
            ->assertJsonPath('data.order.attributes.total_minor', 5300);
    }

    public function test_free_order_is_confirmed_without_payment(): void
    {
        $free = $this->makeTicketType($this->org, $this->event, ['price_minor' => 0, 'capacity' => 5, 'category' => 'free_registration']);
        $response = $this->checkout($this->org, $this->event, [$free->public_id => 2])
            ->assertCreated()
            ->assertJsonPath('data.order.attributes.status', 'paid')
            ->assertJsonPath('data.order.attributes.is_free', true)
            ->assertJsonPath('data.order.attributes.payment', null)
            ->assertJsonCount(2, 'data.order.attributes.tickets');
        $this->assertSame(0, SandboxPayment::query()->count());
        $this->assertSame(['total' => 5, 'reserved' => 0, 'sold' => 2], $this->stock($free));
        $this->assertStringStartsWith('T1.', (string) $response->json('data.order.attributes.tickets.0.qr_token'));
    }

    public function test_free_orders_can_be_switched_off(): void
    {
        config(['ticketos.commerce.free_orders_enabled' => false]);
        $free = $this->makeTicketType($this->org, $this->event, ['price_minor' => 0, 'capacity' => 5, 'category' => 'free_registration']);

        $this->checkout($this->org, $this->event, [$free->public_id => 1])->assertStatus(409)->assertJsonPath('error.code', 'free_orders_disabled');
        $this->assertSame(['total' => 5, 'reserved' => 0, 'sold' => 0], $this->stock($free));
    }

    public function test_missing_payment_account_refuses_payment_but_never_issues(): void
    {
        PaymentAccount::query()->update(['status' => PaymentAccount::STATUS_DISABLED]);

        $response = $this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1])
            ->assertCreated()
            ->assertJsonPath('data.payment_error', 'payment_method_unavailable')
            ->assertJsonPath('data.order.attributes.payment', null);
        $this->assertSame(0, $this->ticketCount($this->orderOf($response)));
    }

    public function test_live_accounts_are_never_used_while_live_payments_are_off(): void
    {
        PaymentAccount::query()->update(['mode' => PaymentAccount::MODE_LIVE]);

        $this->checkout($this->org, $this->event, [$this->ticketType->public_id => 1])
            ->assertCreated()->assertJsonPath('data.payment_error', 'payment_method_unavailable');
        $this->assertSame(0, SandboxPayment::query()->count());
    }

    /** The PSP accepts the payment even though TicketOS already gave up on the reservation. */
    private function forceSandboxPaid(Order $order): void
    {
        SandboxPayment::query()->where('ref', $this->latestPayment($order)->provider_payment_ref)->update(['expires_at' => now()->addHour()]);
        $this->sandboxOutcome($order, 'paid');
    }
}

/** A PSP that cannot be reached (timeouts, DNS, 5xx). */
final class UnreachableProvider implements PaymentProvider
{
    public function key(): string
    {
        return 'sandbox';
    }

    public function createPayment(PaymentAccount $account, CreatePaymentRequest $request): ProviderPayment
    {
        throw new ProviderUnavailable('timeout');
    }

    public function retrievePayment(PaymentAccount $account, string $paymentRef): ProviderPayment
    {
        throw new ProviderUnavailable('timeout');
    }

    public function cancelPayment(PaymentAccount $account, string $paymentRef): ProviderPayment
    {
        throw new ProviderUnavailable('timeout');
    }

    public function createRefund(PaymentAccount $account, string $paymentRef, int $amountMinor, string $currency, string $merchantReference): ProviderRefund
    {
        throw new ProviderUnavailable('timeout');
    }

    public function retrieveRefund(PaymentAccount $account, string $paymentRef, string $refundRef): ProviderRefund
    {
        throw new ProviderUnavailable('timeout');
    }

    public function webhookAccountRef(string $rawBody): ?string
    {
        return null;
    }

    public function verifyWebhook(PaymentAccount $account, string $rawBody, array $headers): WebhookNotification
    {
        throw new InvalidWebhook('unreachable');
    }
}
