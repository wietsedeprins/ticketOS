<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Domain\Audit\ActorType;
use App\Domain\Events\Models\Event;
use App\Domain\Inventory\Data\ReservationActor;
use App\Domain\Inventory\Data\ReservationRequest;
use App\Domain\Inventory\Enums\ReservationStatus;
use App\Domain\Inventory\Models\Reservation;
use App\Domain\Inventory\Services\ReservationService;
use App\Domain\Marketing\Services\PromotionService;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Ticketing\Enums\SalesChannelType;
use App\Domain\Ticketing\Models\TicketType;
use App\Domain\Ticketing\Services\SalesChannelService;
use App\Exceptions\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/**
 * Expired reservations give their stock back exactly once, whichever path
 * (scheduler command, lazy read, client release, conversion) gets there first.
 * Real cross-process races are covered by tests/Concurrency.
 */
final class ReservationExpiryTest extends TestCase
{
    use BuildsCatalog, BuildsTenants, RefreshDatabase;

    private Organization $org;

    private Event $event;

    private TicketType $type;

    private ReservationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
        [$this->org] = $this->createOrganization();
        [$this->event, $this->type] = $this->eventOnSale($this->org, 20);
        $this->service = app(ReservationService::class);
    }

    private function hold(int $quantity, string $key, ?string $promotion = null): Reservation
    {
        $channel = app(SalesChannelService::class)->resolveForActor($this->org->id, [SalesChannelType::PartnerApi], null);

        return $this->service->reserve(new ReservationRequest(
            $this->event, $channel, [$this->type->public_id => $quantity], new ReservationActor(ActorType::System), $key, $promotion,
        ))->reservation;
    }

    public function test_command_expires_due_reservations_once(): void
    {
        $this->hold(3, 'exp-key-0001');
        $this->hold(4, 'exp-key-0002');
        $this->travel(5)->minutes();
        $fresh = $this->hold(2, 'exp-key-0003');
        $this->assertSame(9, $this->stock($this->type)['reserved']);

        $this->travel(11)->minutes();
        $this->artisan('ticketos:reservations-expire')->expectsOutput('Expired 2 reservation(s).')->assertSuccessful();
        $this->assertSame(2, $this->stock($this->type)['reserved']);

        // A second run (or an overlapping scheduler run) changes nothing.
        $this->artisan('ticketos:reservations-expire')->expectsOutput('Expired 0 reservation(s).')->assertSuccessful();
        $this->assertSame(2, $this->stock($this->type)['reserved']);
        $this->assertSame(ReservationStatus::Active, $fresh->refresh()->status);

        $this->travel(5)->minutes();
        $this->artisan('ticketos:reservations-expire --limit=1')->expectsOutput('Expired 1 reservation(s).')->assertSuccessful();
        $this->assertSame(['total' => 20, 'reserved' => 0, 'sold' => 0], $this->stock($this->type));
        $this->assertSame(3, Reservation::query()->withoutGlobalScope('tenant')->whereNotNull('expired_at')->where('status', 'expired')->count());
    }

    public function test_command_drains_a_backlog_in_batches(): void
    {
        foreach (range(1, 7) as $i) {
            $this->hold(1, 'backlog-key-'.$i);
        }
        $this->travel(16)->minutes();

        $this->artisan('ticketos:reservations-expire --limit=2')->expectsOutput('Expired 7 reservation(s).')->assertSuccessful();
        $this->assertSame(0, $this->stock($this->type)['reserved']);

        $this->artisan('ticketos:reservations-expire --limit=0')->expectsOutput('Expired 0 reservation(s).')->assertSuccessful();
    }

    public function test_not_yet_due_reservations_are_kept(): void
    {
        $reservation = $this->hold(2, 'early-key-01');
        $this->travel(14)->minutes();

        $this->assertSame(0, $this->service->expireDue());
        $this->assertSame(ReservationStatus::Active, $this->service->expireIfDue($reservation)->status);
        $this->assertSame(2, $this->stock($this->type)['reserved']);
    }

    public function test_every_path_after_expiry_frees_stock_only_once(): void
    {
        $reservation = $this->hold(5, 'paths-key-01');
        $this->travel(16)->minutes();

        // Lazy expiry, the command and a late client release all race for it.
        $this->assertSame(ReservationStatus::Expired, $this->service->expireIfDue($reservation)->status);
        $this->assertSame(0, $this->service->expireDue());
        $this->assertSame(ReservationStatus::Expired, $this->service->release($reservation)->status);
        $this->assertSame(ReservationStatus::Expired, $this->service->expireIfDue($reservation->refresh())->status);
        $this->assertSame(['total' => 20, 'reserved' => 0, 'sold' => 0], $this->stock($this->type));
    }

    public function test_release_after_the_deadline_is_recorded_as_expiry(): void
    {
        $reservation = $this->hold(2, 'late-key-001');
        $this->travel(16)->minutes();

        $released = $this->service->release($reservation);
        $this->assertSame(ReservationStatus::Expired, $released->status);
        $this->assertNull($released->released_at);
        $this->assertSame(0, $this->stock($this->type)['reserved']);
    }

    public function test_expired_reservation_cannot_be_converted(): void
    {
        $reservation = $this->hold(2, 'conv-key-001');
        $this->travel(16)->minutes();

        try {
            $this->service->convert($reservation);
            $this->fail('An expired reservation must not convert.');
        } catch (ApiException $e) {
            $this->assertSame('reservation_not_active', $e->errorCode);
        }
        // Even before the scheduler ran, nothing was sold.
        $this->assertSame(0, $this->stock($this->type)['sold']);
    }

    public function test_conversion_moves_reserved_to_sold_once(): void
    {
        $reservation = $this->hold(3, 'conv-key-002');
        $this->service->convert($reservation);

        $this->assertSame(['total' => 20, 'reserved' => 0, 'sold' => 3], $this->stock($this->type));
        $this->travel(16)->minutes();
        $this->assertSame(0, $this->service->expireDue());
        $this->assertSame(ReservationStatus::Converted, $this->service->expireIfDue($reservation->refresh())->status);
        $this->assertSame(['total' => 20, 'reserved' => 0, 'sold' => 3], $this->stock($this->type));

        $this->expectException(ApiException::class);
        $this->service->convert($reservation);
    }

    public function test_expiry_gives_promotion_use_back(): void
    {
        app(PromotionService::class)->create($this->ownerContext($this->org), [
            'code' => 'LIMITED', 'name' => 'Limited', 'discount_type' => 'percentage', 'discount_value' => 1000, 'usage_limit' => 1,
        ], null, []);
        $this->hold(1, 'promo-key-01', 'LIMITED');
        $this->assertSame(1, (int) DB::table('promotions')->value('usage_count'));

        $this->travel(16)->minutes();
        $this->service->expireDue();

        $this->assertSame(0, (int) DB::table('promotions')->value('usage_count'));
        $this->hold(1, 'promo-key-02', 'LIMITED');
        $this->assertSame(1, (int) DB::table('promotions')->value('usage_count'));
    }

    public function test_ttl_comes_from_configuration(): void
    {
        config(['ticketos.inventory.reservation_ttl_minutes' => 7]);
        $reservation = $this->hold(1, 'ttl-key-0001');

        $this->assertEqualsWithDelta(now()->addMinutes(7)->timestamp, $reservation->expires_at->timestamp, 2);
    }
}
