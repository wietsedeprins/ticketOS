<?php

return [
    'verify' => [
        'subject' => 'Verify your e-mail address',
        'intro' => 'Please confirm your e-mail address for TicketOS.',
        'action' => 'Verify e-mail address',
        'outro' => 'If you did not create an account, you can ignore this e-mail.',
    ],
    'reset' => [
        'subject' => 'Reset your password',
        'intro' => 'We received a request to reset your TicketOS password.',
        'action' => 'Reset password',
        'outro' => 'This link expires in :minutes minutes. If you did not request this, no action is needed.',
    ],
    'invitation' => [
        'subject' => 'Invitation to join :organization on TicketOS',
        'intro' => 'You have been invited to join :organization on TicketOS.',
        'action' => 'Accept invitation',
        'outro' => 'This invitation expires in :days days. Log in or register with this e-mail address to accept.',
    ],
];
