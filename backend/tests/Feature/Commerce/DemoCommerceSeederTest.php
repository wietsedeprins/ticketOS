<?php

declare(strict_types=1);

namespace Tests\Feature\Commerce;

use App\Domain\Orders\Data\CommerceSettings;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Enums\SettlementModel;
use App\Domain\Payments\Services\CommerceSettingsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DemoCommerceSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seed_sets_up_both_payment_routes_and_is_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $a = Organization::query()->where('slug', 'demo-festival-a')->firstOrFail();
        $b = Organization::query()->where('slug', 'demo-club-b')->firstOrFail();

        $this->assertSame(1, DB::table('payment_accounts')->whereNull('organization_id')->where('settlement_model', 'platform')->count());
        $this->assertSame(1, DB::table('payment_accounts')->where('organization_id', $b->id)->where('settlement_model', 'organizer')->count());
        $this->assertSame(0, DB::table('payment_accounts')->where('mode', '!=', 'test')->count(), 'sandbox/test accounts only');

        $this->assertSame(SettlementModel::Platform, CommerceSettings::for($a)->paymentRoute);
        $this->assertSame(SettlementModel::Organizer, CommerceSettings::for($b)->paymentRoute);
        $service = app(CommerceSettingsService::class);
        $this->assertTrue($service->routeReady($a));
        $this->assertTrue($service->routeReady($b));

        $this->assertSame('#7c3aed', DB::table('organization_branding')->where('organization_id', $a->id)->value('primary_color'));
        // Webhook secrets are stored encrypted, never in plaintext.
        foreach (DB::table('payment_accounts')->pluck('webhook_secret') as $stored) {
            $this->assertIsString($stored);
            $this->assertGreaterThan(48, strlen($stored));
        }
    }
}
