<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Events\Models\Event;
use App\Domain\Orders\Models\Order;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Enums\SettlementModel;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentAccount;
use App\Domain\Payments\Sandbox\SandboxPsp;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Storefront checkout and the sandbox PSP in tests. Webhooks the sandbox
 * PSP sends over HTTP are captured (real signed bodies) and delivered to
 * the real webhook endpoint by deliverWebhooks(), so tests control timing,
 * duplicates and order. Requires BuildsTenants and BuildsCatalog.
 */
trait BuildsCommerce
{
    /** @var list<array{body: string, signature: string}> */
    protected array $capturedWebhooks = [];

    protected function fakeSandboxWebhooks(): void
    {
        Http::fake(function (HttpRequest $request) {
            $this->capturedWebhooks[] = ['body' => $request->body(), 'signature' => $request->header('X-Sandbox-Signature')[0] ?? ''];

            return Http::response(['data' => ['received' => true]], 200);
        });
    }

    protected function platformSandboxAccount(): PaymentAccount
    {
        return $this->sandboxAccount(null);
    }

    protected function sandboxAccount(?Organization $organization): PaymentAccount
    {
        $account = new PaymentAccount;
        $account->forceFill([
            'organization_id' => $organization?->id,
            'provider' => 'sandbox',
            'settlement_model' => $organization === null ? SettlementModel::Platform : SettlementModel::Organizer,
            'mode' => PaymentAccount::MODE_TEST,
            'display_name' => 'Test sandbox',
            'provider_account_ref' => 'sbx_acc_'.Str::lower(Str::random(16)),
            'webhook_secret' => 'test-webhook-secret-'.Str::random(20),
            'status' => PaymentAccount::STATUS_ACTIVE,
        ])->save();

        return $account;
    }

    /**
     * @param  array<string, int>  $items
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function checkoutPayload(Organization $organization, Event $event, array $items, array $extra = []): array
    {
        return [
            'organization' => $organization->slug,
            'event_id' => $event->public_id,
            'channel' => 'organizer_store',
            'items' => array_map(static fn (string $id, int $qty): array => ['ticket_type_id' => $id, 'quantity' => $qty], array_keys($items), array_values($items)),
            'buyer' => ['email' => 'buyer@example.test', 'first_name' => 'Test', 'last_name' => 'Buyer'],
            'locale' => 'en',
            'terms_accepted' => true,
            ...$extra,
        ];
    }

    /**
     * @param  array<string, int>  $items
     * @param  array<string, mixed>  $extra
     */
    protected function checkout(Organization $organization, Event $event, array $items, array $extra = [], ?string $key = null): TestResponse
    {
        return $this->postJson('/api/v1/storefront/checkout', $this->checkoutPayload($organization, $event, $items, $extra), ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    protected function orderOf(TestResponse $response): Order
    {
        return Order::query()->withoutGlobalScope('tenant')->where('public_id', $response->json('data.order.id'))->firstOrFail();
    }

    protected function latestPayment(Order $order): Payment
    {
        return Payment::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->orderByDesc('attempt')->firstOrFail();
    }

    /** The buyer's choice on the sandbox checkout page. */
    protected function sandboxOutcome(Order $order, string $outcome): void
    {
        app(SandboxPsp::class)->complete((string) $this->latestPayment($order)->provider_payment_ref, $outcome);
    }

    protected function postWebhook(string $body, string $signature): TestResponse
    {
        return $this->call('POST', '/api/v1/webhooks/payments/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SANDBOX_SIGNATURE' => $signature,
        ], $body);
    }

    /** Delivers (and forgets) every captured webhook, in order. */
    protected function deliverWebhooks(): void
    {
        $webhooks = $this->capturedWebhooks;
        $this->capturedWebhooks = [];
        foreach ($webhooks as $webhook) {
            $this->postWebhook($webhook['body'], $webhook['signature'])->assertOk();
        }
    }

    protected function ticketCount(Order $order): int
    {
        return $order->tickets()->withoutGlobalScope('tenant')->count();
    }
}
