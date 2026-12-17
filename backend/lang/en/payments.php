<?php

return [
    'unavailable' => 'Online payment is not available for this organizer at the moment.',
    'provider_unavailable' => 'The payment provider could not be reached. Please try again.',
    'order_not_payable' => 'This order cannot be paid (any more).',
    'attempts_exceeded' => 'Too many payment attempts for this order.',
    'not_refundable' => 'This order has no payment that can be refunded.',
    'refund_exceeds_balance' => 'The refund is larger than the amount still refundable.',
    'ticket_not_refundable' => 'This ticket is not part of the order or is no longer active.',
    'idempotency_conflict' => 'This Idempotency-Key was already used for a different request.',
    'refund_not_retryable' => 'Only failed refunds can be retried.',
    'order_not_cancellable' => 'This order cannot be cancelled.',
];
