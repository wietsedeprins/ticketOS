<?php

declare(strict_types=1);

namespace App\Domain\Tickets\Services;

use App\Domain\Orders\Models\Order;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Support\Carbon;

/**
 * One A4 page per active ticket. The QR code holds only the token; the
 * buyer's name is printed as text for convenience but never encoded.
 */
final class TicketPdfRenderer
{
    public function __construct(private readonly TicketTokens $tokens) {}

    public function render(Order $order, string $locale): string
    {
        $order->loadMissing(['event.venue', 'customer', 'tickets.ticketType']);
        $event = $order->event;
        $pdf = new PdfDocument;
        $first = true;

        /** @var Ticket $ticket */
        foreach ($order->tickets->where('status', TicketStatus::Active)->sortBy('id') as $ticket) {
            if (! $first) {
                $pdf->addPage();
            }
            $first = false;

            $start = Carbon::parse($event->starts_at)->setTimezone($event->timezone);
            $pdf->rect(40, 40, PdfDocument::WIDTH - 80, 6, 0.15);
            $pdf->text(40, 80, $event->name, 20, true);
            $pdf->text(40, 104, $start->locale($locale)->isoFormat('LLLL').' ('.$event->timezone.')', 11);
            if ($event->venue !== null) {
                $pdf->text(40, 122, trim($event->venue->name.', '.($event->venue->city ?? ''), ', '), 11);
            }

            $pdf->text(40, 170, __('orders.pdf.ticket_type', [], $locale), 9);
            $pdf->text(40, 186, $ticket->ticketType->name.($ticket->admits > 1 ? ' ('.$ticket->admits.'x)' : ''), 14, true);
            $pdf->text(40, 214, __('orders.pdf.ticket_number', [], $locale), 9);
            $pdf->text(40, 230, $ticket->ticket_number, 14, true);
            $pdf->text(40, 258, __('orders.pdf.order_number', [], $locale), 9);
            $pdf->text(40, 274, $order->order_number, 11);
            $pdf->text(40, 302, __('orders.pdf.holder', [], $locale), 9);
            $pdf->text(40, 318, $order->customer->fullName(), 11);

            $this->qr($pdf, $this->tokens->token($ticket), 330, 160, 220);
            $pdf->text(40, 420, __('orders.pdf.notice', [], $locale), 9);
            $pdf->text(40, 800, 'TicketOS', 8);
        }

        return $pdf->render();
    }

    private function qr(PdfDocument $pdf, string $payload, float $x, float $y, float $size): void
    {
        $matrix = Encoder::encode($payload, ErrorCorrectionLevel::M(), Encoder::DEFAULT_BYTE_MODE_ENCODING, null, false)->getMatrix();
        $modules = $matrix->getWidth();
        $quiet = 4;
        $cell = $size / ($modules + 2 * $quiet);
        for ($row = 0; $row < $modules; $row++) {
            for ($col = 0; $col < $modules; $col++) {
                if ($matrix->get($col, $row) === 1) {
                    $pdf->rect($x + ($col + $quiet) * $cell, $y + ($row + $quiet) * $cell, $cell, $cell);
                }
            }
        }
    }
}
