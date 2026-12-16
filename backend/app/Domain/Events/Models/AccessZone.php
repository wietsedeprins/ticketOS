<?php

declare(strict_types=1);

namespace App\Domain\Events\Models;

use App\Domain\Events\Enums\RecordStatus;
use App\Domain\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An access/scan zone of an event (entrance area, backstage, day 2, ...).
 * Ticket types grant access to one or more zones; scanners are bound to
 * zones in Sprint 4.
 *
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $event_id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property int|null $capacity
 * @property bool $is_default
 * @property RecordStatus $status
 */
class AccessZone extends Model
{
    use BelongsToOrganization, HasUlids;

    protected $guarded = ['*'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function casts(): array
    {
        return [
            'status' => RecordStatus::class,
            'is_default' => 'boolean',
            'capacity' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
