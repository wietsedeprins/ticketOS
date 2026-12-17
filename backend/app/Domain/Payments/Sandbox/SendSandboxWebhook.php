<?php

declare(strict_types=1);

namespace App\Domain\Payments\Sandbox;

use App\Domain\Payments\Models\PaymentAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The sandbox PSP delivering a webhook over real HTTP, with the retry
 * behaviour of a real PSP: same event ID on every attempt, backoff, and a
 * delivery only counts as done on a 2xx answer.
 */
final class SendSandboxWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 6;

    public function __construct(
        public readonly string $url,
        public readonly string $eventId,
        public readonly string $type,
        public readonly string $accountRef,
        public readonly string $resourceRef,
        public readonly ?string $paymentRef,
    ) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 15, 60, 300, 900];
    }

    public function handle(SandboxWebhookSigner $signer): void
    {
        $account = PaymentAccount::query()->where('provider', 'sandbox')->where('provider_account_ref', $this->accountRef)->first();
        if ($account === null) {
            return;
        }

        $request = $signer->build($account->webhook_secret, $this->eventId, $this->type, $this->accountRef, $this->resourceRef, $this->paymentRef);
        $response = Http::timeout(10)->withHeaders($request['headers'])->withBody($request['body'], 'application/json')->post($this->url);

        if (! $response->successful()) {
            throw new RuntimeException('Sandbox webhook delivery failed with HTTP '.$response->status());
        }
    }
}
