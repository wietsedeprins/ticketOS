<?php

declare(strict_types=1);

namespace App\Domain\Orders\Services;

use App\Domain\Audit\ActorType;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderStatusHistory;
use Illuminate\Support\Carbon;

/**
 * Status changes go through here so the append-only history can never be
 * skipped. Callers hold the order row lock.
 */
final class OrderHistory
{
    /**
     * @param  array<string, mixed>  $attributes  extra columns to set with the status
     */
    public function transition(Order $order, OrderStatus $to, string $reason, ActorType $actor = ActorType::System, ?int $userId = null, array $attributes = []): void
    {
        $from = $order->status ?? null;
        $order->forceFill(['status' => $to, ...$attributes])->save();
        $this->record($order, $from, $to, $reason, $actor, $userId);
    }

    public function record(Order $order, ?OrderStatus $from, OrderStatus $to, string $reason, ActorType $actor = ActorType::System, ?int $userId = null): void
    {
        $entry = new OrderStatusHistory;
        $entry->forceFill([
            'order_id' => $order->id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'reason' => $reason,
            'actor_type' => $actor->value,
            'actor_user_id' => $userId,
            'created_at' => Carbon::now(),
        ])->save();
    }
}
