<?php

declare(strict_types=1);

namespace Tests\Unit\Commerce;

use App\Domain\Payments\Enums\PaymentStatus as S;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** ADR-0013 §6: local status only moves forward; "paid" always wins. */
final class PaymentStatusTest extends TestCase
{
    /** @return iterable<string, array{S, S, bool}> */
    public static function transitions(): iterable
    {
        yield 'created → open' => [S::Created, S::Open, true];
        yield 'open → pending' => [S::Open, S::Pending, true];
        yield 'pending → paid' => [S::Pending, S::Paid, true];
        yield 'open → failed' => [S::Open, S::Failed, true];
        yield 'created → expired' => [S::Created, S::Expired, true];
        yield 'late open after pending' => [S::Pending, S::Open, false];
        yield 'late open after paid' => [S::Paid, S::Open, false];
        yield 'failed after paid' => [S::Paid, S::Failed, false];
        yield 'paid → paid (no-op)' => [S::Paid, S::Paid, false];
        yield 'expired → paid (money arrived late)' => [S::Expired, S::Paid, true];
        yield 'canceled → paid' => [S::Canceled, S::Paid, true];
        yield 'creation_failed → paid' => [S::CreationFailed, S::Paid, true];
        yield 'failed → expired' => [S::Failed, S::Expired, false];
        yield 'expired → open' => [S::Expired, S::Open, false];
    }

    #[DataProvider('transitions')]
    public function test_can_move_to(S $from, S $to, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canMoveTo($to));
    }

    public function test_in_progress_and_final_are_disjoint(): void
    {
        foreach (S::cases() as $status) {
            $this->assertNotSame($status->isInProgress(), $status->isFinal(), $status->value);
            $this->assertSame($status->isInProgress(), in_array($status->value, S::inProgress(), true));
        }
    }
}
