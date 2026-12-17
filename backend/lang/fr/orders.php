<?php

return [
    'errors' => [
        'idempotency_key_not_uuid' => 'L’Idempotency-Key d’une commande doit être un UUID (par exemple 3f2b8c1e-6a4d-4f7e-9b21-0c5d8e7a1f42).',
        'idempotency_conflict' => 'Cette Idempotency-Key a déjà été utilisée pour une autre commande.',
        'checkout_expired' => 'Votre réservation a expiré. Veuillez recommencer.',
        'free_orders_disabled' => 'Les commandes gratuites ne sont pas disponibles.',
        'currency_not_supported' => 'Cette devise n’est pas prise en charge.',
    ],
    'mail' => [
        'confirmation' => [
            'subject' => 'Vos billets pour :event (commande :number)',
            'intro' => 'Merci pour votre commande pour :event.',
            'order_number' => 'Numéro de commande : :number',
            'action' => 'Voir votre commande',
            'download' => 'Vos billets sont joints en PDF. Vous pouvez aussi les télécharger ici : :url',
            'outro' => 'Présentez le code QR de chaque billet à l’entrée. Ne partagez pas vos billets : chaque code QR n’est valable qu’une fois.',
        ],
    ],
    'pdf' => [
        'ticket_type' => 'Billet',
        'ticket_number' => 'Numéro de billet',
        'order_number' => 'Commande',
        'holder' => 'Nom',
        'notice' => 'Ce code QR donne accès une seule fois. Ne le partagez pas et ne le publiez pas.',
    ],
];
