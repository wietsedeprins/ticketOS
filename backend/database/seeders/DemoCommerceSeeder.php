<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Authorization\Services\PermissionResolver;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Models\PaymentAccount;
use App\Domain\Payments\Services\CommerceSettingsService;
use App\Domain\Storefront\Services\BrandingService;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Sprint 3 demo commerce setup, through the real services:
 *  - the platform sandbox PSP account (route A, "platform");
 *  - organization A sells through the platform route, with demo fee and tax
 *    values and webshop branding;
 *  - organization B sells through its own sandbox account (route B,
 *    "organizer").
 * Only the built-in sandbox provider: no real PSP, no real money. The tax
 * and fee numbers are illustrative demo values, not tax advice. Idempotent.
 */
final class DemoCommerceSeeder extends Seeder
{
    /** Demo values only; production values are configured per organization. */
    public const DEMO_SETTINGS_A = [
        'payment_route' => 'platform',
        'ticket_tax_rate_bp' => 600,
        'service_fee_fixed_minor' => 100,
        'service_fee_rate_bp' => 200,
        'service_fee_tax_rate_bp' => 2100,
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Refusing to run development seeders in production.');
        }
        if (! config('ticketos.payments.sandbox_enabled')) {
            $this->command?->warn('Sandbox PSP disabled; skipping demo commerce setup.');

            return;
        }

        $orgA = Organization::query()->where('slug', 'demo-festival-a')->first();
        $orgB = Organization::query()->where('slug', 'demo-club-b')->first();
        if ($orgA === null || $orgB === null) {
            $this->command?->warn('Demo organizations missing; run the DatabaseSeeder first.');

            return;
        }

        // Platform account (idempotent command).
        Artisan::call('ticketos:payments-sandbox-setup');

        $settings = app(CommerceSettingsService::class);
        if (($orgA->setting('commerce') ?? null) === null) {
            $contextA = $this->ownerContext($orgA);
            $settings->update($contextA, self::DEMO_SETTINGS_A);
            app(BrandingService::class)->update($contextA, [
                'display_name' => 'Demo Festival A',
                'tagline' => 'Synthetic demo webshop for local testing.',
                'primary_color' => '#7c3aed',
                'accent_color' => '#f59e0b',
                'support_email' => 'support.a@example.test',
            ]);
        }

        $hasAccountB = PaymentAccount::query()->withoutGlobalScope('tenant')
            ->where('organization_id', $orgB->id)->where('status', PaymentAccount::STATUS_ACTIVE)->exists();
        if (! $hasAccountB) {
            $contextB = $this->ownerContext($orgB);
            $settings->createSandboxAccount($contextB);
            $settings->update($contextB, ['payment_route' => 'organizer']);
        }

        $this->command?->info('Seeded demo commerce: platform sandbox account, A on the platform route (branding, demo fees), B on its own sandbox account.');
    }

    private function ownerContext(Organization $organization): TenantContext
    {
        $owner = Membership::query()->withoutGlobalScope('tenant')->where('organization_id', $organization->id)->orderBy('id')->firstOrFail();
        $context = new TenantContext(app(PermissionResolver::class));
        $context->forMember($organization, $owner->user()->firstOrFail(), $owner);

        return $context;
    }
}
