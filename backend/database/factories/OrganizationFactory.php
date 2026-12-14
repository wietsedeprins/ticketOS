<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Organizations\Enums\OrganizationStatus;
use App\Domain\Organizations\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Bare organizations without members. Tests that need an owner use
 * OrganizationService::create (or the CreatesTenants test helper).
 *
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    protected $model = Organization::class;

    public function definition(): array
    {
        $name = fake()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'country_code' => 'BE',
            'default_locale' => 'nl',
            'timezone' => 'Europe/Brussels',
            'status' => OrganizationStatus::Active,
            'settings_json' => ['security' => ['require_mfa' => false]],
        ];
    }
}
