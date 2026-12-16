<?php

return [
    'unavailable' => 'Il n’y a pas assez de billets disponibles pour cette demande.',
    'organization_not_active' => 'Cette organisation ne peut vendre des billets qu’après son activation.',
    'event_not_on_sale' => 'Cet événement n’est pas en vente.',
    'sales_window_closed' => 'La vente n’est pas ouverte en ce moment.',
    'sales_channel_inactive' => 'Ce canal de vente n’est pas actif.',
    'sales_channel_not_allowed' => 'Vous ne pouvez pas vendre via ce canal de vente.',
    'ticket_type_unavailable' => 'Ce type de billet n’est pas disponible.',
    'ticket_type_not_on_sale' => 'Ce type de billet n’est pas en vente.',
    'ticket_type_not_in_channel' => 'Ce type de billet n’est pas vendu via ce canal.',
    'quantity_below_minimum' => 'Commandez au moins :min billets de ce type.',
    'quantity_above_maximum' => 'Commandez au maximum :max billets de ce type.',
    'order_limit_exceeded' => 'Une commande peut contenir au maximum :max billets.',
    'promotion_invalid' => 'Ce code promotionnel n’est pas valable pour cette commande.',
    'promotion_exhausted' => 'Ce code promotionnel a été épuisé.',
    'idempotency_key_required' => 'Un en-tête Idempotency-Key est obligatoire.',
    'idempotency_key_invalid' => 'L’Idempotency-Key doit contenir de 8 à 128 lettres, chiffres, tirets, traits de soulignement, points ou deux-points.',
    'idempotency_key_conflict' => 'Cette Idempotency-Key a déjà été utilisée pour une autre demande.',
    'reservation_not_active' => 'Cette réservation n’est plus active.',
    'capacity_below_allocated' => 'La capacité ne peut pas être inférieure aux :allocated billets déjà réservés ou vendus.',
    'event_capacity_exceeded' => 'Les types de billets dépasseraient ensemble la capacité de l’événement (:capacity).',
];
