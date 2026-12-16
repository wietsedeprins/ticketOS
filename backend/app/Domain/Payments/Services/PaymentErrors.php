<?php

declare(strict_types=1);

namespace App\Domain\Payments\Services;

use App\Exceptions\ApiException;

final class PaymentErrors
{
    public static function unavailable(): ApiException
    {
        return new ApiException('payment_method_unavailable', __('payments.unavailable'), 409);
    }

    public static function providerUnavailable(): ApiException
    {
        return new ApiException('payment_provider_unavailable', __('payments.provider_unavailable'), 502);
    }

    public static function orderNotPayable(string $status): ApiException
    {
        return new ApiException('order_not_payable', __('payments.order_not_payable'), 409, ['status' => $status]);
    }

    public static function tooManyAttempts(): ApiException
    {
        return new ApiException('payment_attempts_exceeded', __('payments.attempts_exceeded'), 409);
    }

    public static function notRefundable(): ApiException
    {
        return new ApiException('order_not_refundable', __('payments.not_refundable'), 409);
    }

    public static function refundExceedsBalance(int $refundable): ApiException
    {
        return new ApiException('refund_exceeds_balance', __('payments.refund_exceeds_balance'), 422, ['refundable_minor' => $refundable]);
    }

    public static function ticketNotRefundable(string $ticketId): ApiException
    {
        return new ApiException('ticket_not_refundable', __('payments.ticket_not_refundable'), 422, ['ticket_id' => $ticketId]);
    }

    public static function idempotencyConflict(): ApiException
    {
        return new ApiException('idempotency_key_conflict', __('payments.idempotency_conflict'), 409);
    }

    public static function refundNotRetryable(string $status): ApiException
    {
        return new ApiException('refund_not_retryable', __('payments.refund_not_retryable'), 409, ['status' => $status]);
    }

    public static function orderNotCancellable(string $status): ApiException
    {
        return new ApiException('order_not_cancellable', __('payments.order_not_cancellable'), 409, ['status' => $status]);
    }
}
