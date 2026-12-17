<?php

declare(strict_types=1);

namespace App\Domain\Tickets\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Hash of one QR token version. The token itself is never stored.
 *
 * @property int $id
 * @property int $ticket_id
 * @property int $version
 * @property string $token_hash
 * @property Carbon $issued_at
 * @property Carbon|null $revoked_at
 */
class TicketToken extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'revoked_at' => 'datetime', 'version' => 'integer'];
    }
}
