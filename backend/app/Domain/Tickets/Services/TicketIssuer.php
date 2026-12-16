<?php

declare(strict_types=1);

namespace App\Domain\Tickets\Services;

use App\Domain\Audit\ActorType;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\Models\TicketStatusHistory;
use App\Domain\Tickets\Models\TicketToken;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Creates the tickets of a paid order (CLAUDE.md §6).
 *
 * Idempotent: every (order line, sequence) can exist once, enforced by a
 * unique index, and missing sequences are the only ones created. Callers
 * must hold the order row lock inside a transaction and must only call this
 * for a paid order or an explicitly free one; it refuses anything else.
 */
final class TicketIssuer
{
    private const NUMBER_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function __construct(private readonly TicketTokens $tokens) {}

    /** @return int number of tickets created now (0 on a repeat call) */
    public function issue(Order $order): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Tickets are issued inside the transaction that holds the order lock.');
        }
        if (! $order->status->isPaid()) {
            throw new LogicException('Tickets are only issued for paid or explicitly free orders.');
        }

        $created = 0;
        $now = Carbon::now();
        $items = OrderItem::query()->where('order_id', $order->id)->with('ticketType')->orderBy('id')->get();

        foreach ($items as $item) {
            $existing = Ticket::query()->withoutGlobalScope('tenant')
                ->where('order_item_id', $item->id)->pluck('sequence')->all();

            for ($sequence = 1; $sequence <= $item->quantity; $sequence++) {
                if (in_array($sequence, $existing, true)) {
                    continue;
                }
                $this->create($order, $item, $sequence, $now);
                $created++;
            }
        }

        return $created;
    }

    private function create(Order $order, OrderItem $item, int $sequence, Carbon $now): void
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                // A savepoint, so a ticket-number collision only rolls back this insert.
                DB::transaction(function () use ($order, $item, $sequence, $now): void {
                    $ticket = new Ticket;
                    $ticket->forceFill([
                        'organization_id' => $order->organization_id,
                        'event_id' => $order->event_id,
                        'order_id' => $order->id,
                        'order_item_id' => $item->id,
                        'ticket_type_id' => $item->ticket_type_id,
                        'customer_id' => $order->customer_id,
                        'sequence' => $sequence,
                        'ticket_number' => $this->number(),
                        'status' => TicketStatus::Active,
                        'admits' => $item->admits,
                        'current_token_version' => 1,
                        'valid_from' => $item->ticketType->valid_from,
                        'valid_until' => $item->ticketType->valid_until,
                        'issued_at' => $now,
                    ])->save();

                    $token = new TicketToken;
                    $token->forceFill([
                        'ticket_id' => $ticket->id,
                        'version' => 1,
                        'token_hash' => $this->tokens->hash($this->tokens->token($ticket, 1)),
                        'issued_at' => $now,
                    ])->save();

                    $history = new TicketStatusHistory;
                    $history->forceFill([
                        'ticket_id' => $ticket->id,
                        'from_status' => null,
                        'to_status' => TicketStatus::Active->value,
                        'reason' => $order->is_free ? 'free_order' : 'payment_confirmed',
                        'actor_type' => ActorType::System->value,
                    ])->save();
                });

                return;
            } catch (UniqueConstraintViolationException $e) {
                // Another process issued this seat: that is the idempotent outcome.
                if (Ticket::query()->withoutGlobalScope('tenant')->where('order_item_id', $item->id)->where('sequence', $sequence)->exists()) {
                    return;
                }
                if ($attempt >= 5) {
                    throw $e;
                }
            }
        }
    }

    /** 12 random characters from an unambiguous alphabet, e.g. "K7Q2-M9XA-P3RT". */
    private function number(): string
    {
        $chars = '';
        for ($i = 0; $i < 12; $i++) {
            $chars .= self::NUMBER_ALPHABET[random_int(0, strlen(self::NUMBER_ALPHABET) - 1)];
        }

        return implode('-', str_split($chars, 4));
    }
}
