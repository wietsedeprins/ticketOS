<?php

declare(strict_types=1);

namespace App\Domain\Tickets\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Append-only ticket status trail.
 *
 * @property int $id
 * @property int $ticket_id
 * @property string|null $from_status
 * @property string $to_status
 * @property string $reason
 * @property string $actor_type
 * @property int|null $actor_user_id
 */
class TicketStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ticket_status_history';

    protected $guarded = ['*'];
}
