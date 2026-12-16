<?php

declare(strict_types=1);

namespace App\Domain\Storefront\Models;

use App\Domain\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/**
 * Public look of an organizer's webshop. Colors are validated hex values;
 * there is deliberately no free CSS (DB doc §3: "sterk beperkt").
 *
 * @property int $id
 * @property int $organization_id
 * @property string|null $display_name
 * @property string|null $tagline
 * @property string|null $primary_color
 * @property string|null $accent_color
 * @property string|null $support_email
 */
class OrganizationBranding extends Model
{
    use BelongsToOrganization;

    protected $table = 'organization_branding';

    protected $guarded = ['*'];
}
