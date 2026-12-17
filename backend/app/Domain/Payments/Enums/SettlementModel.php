<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

/**
 * Who receives the buyer's money (PRD §4.7, ADR-0013 §4).
 *
 * Platform (model A): a TicketOS PSP account with the provider's platform /
 * split-settlement product. Only allowed once the PSP and legal structure
 * are approved (ticketos.payments.allow_live stays false until then).
 * Organizer (model B): the organizer's own PSP account.
 */
enum SettlementModel: string
{
    case Platform = 'platform';
    case Organizer = 'organizer';
}
