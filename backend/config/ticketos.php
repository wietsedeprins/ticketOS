<?php

return [
    /*
    | TicketOS application settings. Business values (fees, VAT rates, roles)
    | never belong here as hard-coded constants; they come from tenant/platform
    | settings in later sprints.
    */

    'rate_limits' => [
        'api_per_minute' => (int) env('TICKETOS_RATE_LIMIT_API_PER_MINUTE', 120),
        'health_per_minute' => (int) env('TICKETOS_RATE_LIMIT_HEALTH_PER_MINUTE', 300),
    ],
];
