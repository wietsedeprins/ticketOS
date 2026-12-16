<?php

declare(strict_types=1);

namespace App\Domain\Payments\Sandbox;

use App\Domain\Payments\Data\CreatePaymentRequest;
use App\Domain\Payments\Exceptions\ProviderRejected;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The built-in test PSP ("the provider" in sandbox mode). It keeps its own
 * state, shows a checkout page where the tester chooses the outcome, and
 * notifies TicketOS with signed webhooks. No money moves, ever.
 */
final class SandboxPsp
{
    public const OUTCOMES = ['paid', 'failed', 'canceled', 'pending'];

    private const IN_PROGRESS = ['open', 'pending'];

    public function assertEnabled(): void
    {
        if (! config('ticketos.payments.sandbox_enabled')) {
            throw new RuntimeException('The sandbox PSP is disabled in this environment.');
        }
    }

    public function createPayment(string $accountRef, CreatePaymentRequest $request): SandboxPayment
    {
        $this->assertEnabled();

        $payment = new SandboxPayment;
        $payment->forceFill([
            'ref' => 'sbx_tr_'.Str::lower(Str::random(20)),
            'account_ref' => $accountRef,
            'amount_minor' => $request->amountMinor,
            'currency' => $request->currency,
            'description' => mb_substr($request->description, 0, 200),
            'status' => 'open',
            'redirect_url' => $request->redirectUrl,
            'webhook_url' => $request->webhookUrl,
            'merchant_reference' => $request->merchantReference,
            'expires_at' => $request->expiresAt,
        ])->save();

        return $payment;
    }

    public function find(string $ref): SandboxPayment
    {
        $this->assertEnabled();

        return SandboxPayment::query()->where('ref', $ref)->first() ?? throw new ProviderRejected('not_found');
    }

    public function checkoutUrl(SandboxPayment $payment): string
    {
        return config('ticketos.payments.sandbox_public_url').'/sandbox-psp/checkout/'.$payment->ref;
    }

    /** The tester's choice on the checkout page (or the CLI). */
    public function complete(string $ref, string $outcome): SandboxPayment
    {
        if (! in_array($outcome, self::OUTCOMES, true)) {
            throw new ProviderRejected('invalid_outcome');
        }

        return $this->changeStatus($ref, function (SandboxPayment $payment) use ($outcome): ?string {
            if ($payment->expires_at->isPast()) {
                return 'expired';
            }

            return $outcome;
        });
    }

    public function cancel(string $ref): SandboxPayment
    {
        return $this->changeStatus($ref, static fn (): string => 'canceled');
    }

    public function expireDue(): int
    {
        $refs = SandboxPayment::query()->whereIn('status', self::IN_PROGRESS)->where('expires_at', '<=', Carbon::now())->pluck('ref');
        foreach ($refs as $ref) {
            $this->changeStatus($ref, static fn (): string => 'expired');
        }

        return $refs->count();
    }

    public function createRefund(string $paymentRef, int $amountMinor, string $merchantReference): SandboxRefund
    {
        $this->assertEnabled();

        $refund = DB::transaction(function () use ($paymentRef, $amountMinor, $merchantReference): SandboxRefund {
            /** @var SandboxPayment|null $payment */
            $payment = SandboxPayment::query()->where('ref', $paymentRef)->lockForUpdate()->first();
            if ($payment === null) {
                throw new ProviderRejected('not_found');
            }

            $existing = SandboxRefund::query()->where('payment_ref', $paymentRef)->where('merchant_reference', $merchantReference)->first();
            if ($existing !== null) {
                return $existing;
            }
            if ($payment->status !== 'paid') {
                throw new ProviderRejected('payment_not_paid');
            }
            if ($amountMinor < 1 || $payment->refunded_minor + $amountMinor > $payment->amount_minor) {
                throw new ProviderRejected('amount_exceeds_refundable');
            }

            $payment->forceFill(['refunded_minor' => $payment->refunded_minor + $amountMinor])->save();
            $refund = new SandboxRefund;
            $refund->forceFill([
                'ref' => 'sbx_re_'.Str::lower(Str::random(20)),
                'payment_ref' => $paymentRef,
                'amount_minor' => $amountMinor,
                'status' => 'pending',
                'merchant_reference' => $merchantReference,
            ])->save();

            return $refund;
        });

        if ($refund->status === 'pending') {
            // Like a real PSP, the refund completes asynchronously.
            ProcessSandboxRefund::dispatch($refund->ref)->afterCommit();
        }

        return $refund;
    }

    public function completeRefund(string $refundRef): void
    {
        $refund = DB::transaction(function () use ($refundRef): ?SandboxRefund {
            $refund = SandboxRefund::query()->where('ref', $refundRef)->lockForUpdate()->first();
            if ($refund === null || $refund->status !== 'pending') {
                return null;
            }
            $refund->forceFill(['status' => 'refunded'])->save();

            return $refund;
        });

        if ($refund !== null) {
            $payment = $this->find($refund->payment_ref);
            $this->notify($payment, 'refund.updated', $refund->ref, $payment->ref);
        }
    }

    public function findRefund(string $refundRef): SandboxRefund
    {
        $this->assertEnabled();

        return SandboxRefund::query()->where('ref', $refundRef)->first() ?? throw new ProviderRejected('not_found');
    }

    /**
     * @param  callable(SandboxPayment): ?string  $decide
     */
    private function changeStatus(string $ref, callable $decide): SandboxPayment
    {
        $this->assertEnabled();

        [$payment, $changed] = DB::transaction(function () use ($ref, $decide): array {
            /** @var SandboxPayment|null $payment */
            $payment = SandboxPayment::query()->where('ref', $ref)->lockForUpdate()->first();
            if ($payment === null) {
                throw new ProviderRejected('not_found');
            }
            if (! in_array($payment->status, self::IN_PROGRESS, true)) {
                return [$payment, false];
            }
            $status = $decide($payment);
            if ($status === null || $status === $payment->status) {
                return [$payment, false];
            }
            $payment->forceFill(['status' => $status, 'paid_at' => $status === 'paid' ? Carbon::now() : null])->save();

            return [$payment, true];
        });

        if ($changed) {
            $this->notify($payment, 'payment.updated', $payment->ref, null);
        }

        return $payment;
    }

    private function notify(SandboxPayment $payment, string $type, string $resourceRef, ?string $paymentRef): void
    {
        SendSandboxWebhook::dispatch(
            $payment->webhook_url,
            'evt_'.Str::lower(Str::random(24)),
            $type,
            $payment->account_ref,
            $resourceRef,
            $paymentRef,
        )->afterCommit();
    }
}
