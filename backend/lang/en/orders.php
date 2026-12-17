<?php

return [
    'errors' => [
        'idempotency_key_not_uuid' => 'The Idempotency-Key for a checkout must be a UUID (for example 3f2b8c1e-6a4d-4f7e-9b21-0c5d8e7a1f42).',
        'idempotency_conflict' => 'This Idempotency-Key was already used for a different checkout.',
        'checkout_expired' => 'Your reservation has expired. Please start again.',
        'free_orders_disabled' => 'Free orders are not available.',
        'currency_not_supported' => 'This currency is not supported.',
    ],
    'mail' => [
        'confirmation' => [
            'subject' => 'Your tickets for :event (order :number)',
            'intro' => 'Thank you for your order for :event.',
            'order_number' => 'Order number: :number',
            'action' => 'View your order',
            'download' => 'Your tickets are attached as a PDF. You can also download them here: :url',
            'outro' => 'Show the QR code of each ticket at the entrance. Do not share your tickets: every QR code can be used only once.',
        ],
    ],
    'pdf' => [
        'ticket_type' => 'Ticket',
        'ticket_number' => 'Ticket number',
        'order_number' => 'Order',
        'holder' => 'Name',
        'notice' => 'This QR code gives access once. Do not share or publish it.',
    ],
];
