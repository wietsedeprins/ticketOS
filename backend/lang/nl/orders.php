<?php

return [
    'errors' => [
        'idempotency_key_not_uuid' => 'De Idempotency-Key van een bestelling moet een UUID zijn (bijvoorbeeld 3f2b8c1e-6a4d-4f7e-9b21-0c5d8e7a1f42).',
        'idempotency_conflict' => 'Deze Idempotency-Key werd al gebruikt voor een andere bestelling.',
        'checkout_expired' => 'Je reservatie is verlopen. Begin opnieuw.',
        'free_orders_disabled' => 'Gratis bestellingen zijn niet beschikbaar.',
        'currency_not_supported' => 'Deze munteenheid wordt niet ondersteund.',
    ],
    'mail' => [
        'confirmation' => [
            'subject' => 'Je tickets voor :event (bestelling :number)',
            'intro' => 'Bedankt voor je bestelling voor :event.',
            'order_number' => 'Bestelnummer: :number',
            'action' => 'Bekijk je bestelling',
            'download' => 'Je tickets zitten als pdf in bijlage. Je kunt ze ook hier downloaden: :url',
            'outro' => 'Toon de QR-code van elk ticket aan de ingang. Deel je tickets niet: elke QR-code is maar één keer geldig.',
        ],
    ],
    'pdf' => [
        'ticket_type' => 'Ticket',
        'ticket_number' => 'Ticketnummer',
        'order_number' => 'Bestelling',
        'holder' => 'Naam',
        'notice' => 'Deze QR-code geeft één keer toegang. Deel of publiceer hem niet.',
    ],
];
