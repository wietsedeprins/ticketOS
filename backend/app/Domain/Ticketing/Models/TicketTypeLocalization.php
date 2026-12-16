<?php

declare(strict_types=1);

namespace App\Domain\Ticketing\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $ticket_type_id
 * @property string $locale
 * @property string $name
 * @property string|null $description
 */
class TicketTypeLocalization extends Model
{
    protected $guarded = ['*'];
}
