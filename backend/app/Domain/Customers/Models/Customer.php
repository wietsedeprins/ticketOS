<?php

declare(strict_types=1);

namespace App\Domain\Customers\Models;

use App\Domain\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A buyer of one organization (the organizer is controller, PRD §7).
 *
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property string $email
 * @property string $email_normalized
 * @property string $first_name
 * @property string $last_name
 * @property string $locale
 */
class Customer extends Model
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

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * @return HasMany<CustomerConsent, $this>
     */
    public function consents(): HasMany
    {
        return $this->hasMany(CustomerConsent::class);
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
