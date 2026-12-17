<?php

declare(strict_types=1);

namespace App\Domain\Orders\Services;

use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Domain\Tickets\Notifications\OrderConfirmationNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/** Sends order e-mails to the buyer. Called after the order transaction committed. */
final class OrderNotifier
{
    public function confirmed(Order $order): void
    {
        $customer = Customer::query()->withoutGlobalScope('tenant')->find($order->customer_id);
        if ($customer === null) {
            return;
        }

        Notification::route('mail', $customer->email)->notify(new OrderConfirmationNotification($order->id, $order->locale));
        Log::info('order.confirmation_queued', ['organization_id' => $order->organization_id, 'order' => $order->public_id]);
    }
}
