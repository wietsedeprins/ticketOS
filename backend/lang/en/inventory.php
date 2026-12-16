<?php

return [
    'unavailable' => 'Not enough tickets are available for this request.',
    'organization_not_active' => 'This organization cannot sell tickets until it is activated.',
    'event_not_on_sale' => 'This event is not on sale.',
    'sales_window_closed' => 'Sales are not open at this moment.',
    'sales_channel_inactive' => 'This sales channel is not active.',
    'sales_channel_not_allowed' => 'You cannot sell through this sales channel.',
    'ticket_type_unavailable' => 'This ticket type is not available.',
    'ticket_type_not_on_sale' => 'This ticket type is not on sale.',
    'ticket_type_not_in_channel' => 'This ticket type is not sold through this channel.',
    'quantity_below_minimum' => 'Order at least :min tickets of this type.',
    'quantity_above_maximum' => 'Order at most :max tickets of this type.',
    'order_limit_exceeded' => 'An order can contain at most :max tickets.',
    'promotion_invalid' => 'This promotion code is not valid for this order.',
    'promotion_exhausted' => 'This promotion code has been used up.',
    'idempotency_key_required' => 'An Idempotency-Key header is required.',
    'idempotency_key_invalid' => 'The Idempotency-Key must be 8 to 128 letters, digits, dashes, underscores, dots or colons.',
    'idempotency_key_conflict' => 'This Idempotency-Key was already used for a different request.',
    'reservation_not_active' => 'This reservation is no longer active.',
    'capacity_below_allocated' => 'The capacity cannot be lower than the :allocated tickets already reserved or sold.',
    'event_capacity_exceeded' => 'The ticket types together would exceed the event capacity of :capacity.',
];
