<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domain\Events\Models\Event;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seed_builds_a_valid_catalog_and_is_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $events = Event::query()->withoutGlobalScope('tenant')->orderBy('id')->get();
        $this->assertSame(['published', 'draft', 'published'], $events->map(fn (Event $e): string => $e->status->value)->all());
        $this->assertSame(8, DB::table('ticket_types')->count());
        $this->assertSame(8, DB::table('inventory')->count());
        $this->assertSame(0, (int) DB::table('inventory')->sum('reserved_quantity'));
        $this->assertSame(1, DB::table('promotions')->count());
        // Every organization got the four default sales channels.
        $this->assertSame(8, DB::table('sales_channels')->count());
        $this->assertSame(0, DB::table('users')->where('email', 'not like', '%@example.test')->count());
    }
}
