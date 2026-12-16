<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use App\Domain\Events\Enums\EventStatus;
use PHPUnit\Framework\TestCase;

final class EventStatusTest extends TestCase
{
    public function test_transition_table(): void
    {
        $expected = [
            'draft' => ['scheduled', 'published', 'cancelled'],
            'scheduled' => ['draft', 'published', 'cancelled'],
            'published' => ['sales_paused', 'sold_out', 'completed', 'cancelled'],
            'sales_paused' => ['published', 'sold_out', 'completed', 'cancelled'],
            'sold_out' => ['published', 'sales_paused', 'completed', 'cancelled'],
            'completed' => [],
            'cancelled' => [],
        ];

        foreach (EventStatus::cases() as $from) {
            $allowed = array_map(static fn (EventStatus $s): string => $s->value, $from->allowedTransitions());
            sort($allowed);
            $want = $expected[$from->value];
            sort($want);
            $this->assertSame($want, $allowed, "Transitions from {$from->value}");

            foreach (EventStatus::cases() as $to) {
                $this->assertSame(in_array($to->value, $want, true), $from->canTransitionTo($to), "{$from->value} → {$to->value}");
            }
        }
    }

    public function test_only_published_accepts_reservations_and_final_states(): void
    {
        foreach (EventStatus::cases() as $status) {
            $this->assertSame($status === EventStatus::Published, $status->acceptsReservations(), $status->value);
            $this->assertSame(in_array($status, [EventStatus::Completed, EventStatus::Cancelled], true), $status->isFinal(), $status->value);
        }
    }
}
