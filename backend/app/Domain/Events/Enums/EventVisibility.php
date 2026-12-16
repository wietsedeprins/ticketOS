<?php

declare(strict_types=1);

namespace App\Domain\Events\Enums;

/**
 * public: listed on the marketplace and the organizer webshop.
 * unlisted: only reachable by direct link.
 * private: never shown publicly (e.g. sold only through partners or the box office).
 */
enum EventVisibility: string
{
    case Public = 'public';
    case Unlisted = 'unlisted';
    case Private = 'private';
}
