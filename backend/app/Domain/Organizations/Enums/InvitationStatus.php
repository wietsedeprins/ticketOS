<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Enums;

enum InvitationStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Revoked = 'revoked';
}
