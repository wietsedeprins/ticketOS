<?php

declare(strict_types=1);

namespace App\Domain\Storefront\Models;

use App\Domain\Storefront\DomainStatus;
use App\Domain\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property string $domain
 * @property string $verification_token
 * @property DomainStatus $status
 * @property Carbon|null $verified_at
 * @property Carbon|null $last_checked_at
 * @property string|null $last_check_result
 */
class OrganizationDomain extends Model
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
            'status' => DomainStatus::class,
            'verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    /** DNS record the organizer must publish: TXT _ticketos.<domain>. */
    public function verificationRecordName(): string
    {
        return '_ticketos.'.$this->domain;
    }

    public function verificationRecordValue(): string
    {
        return 'ticketos-verify='.$this->verification_token;
    }
}
