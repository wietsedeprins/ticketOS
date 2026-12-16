<?php

declare(strict_types=1);

namespace App\Domain\Customers\Models;

use App\Domain\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Evidence of a consent (CLAUDE.md §9: purpose, source, policy version,
 * time). Withdrawal sets withdrawn_at; records are never deleted.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $customer_id
 * @property string $purpose
 * @property string $status
 * @property string $source
 * @property string $policy_version
 * @property Carbon $captured_at
 * @property Carbon|null $withdrawn_at
 * @property array<string, mixed>|null $evidence_json
 */
class CustomerConsent extends Model
{
    use BelongsToOrganization;

    public const PURPOSE_ORGANIZER_MARKETING = 'organizer_marketing';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'evidence_json' => 'array',
        ];
    }
}
