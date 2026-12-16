<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Events\Models\Event;
use App\Domain\Events\Models\Venue;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Validation\ValidationException;

/**
 * Shared helpers. Public IDs from request bodies are always resolved through
 * the tenant-scoped query, so an ID of another organization is "unknown".
 */
abstract class CatalogController extends Controller
{
    /**
     * Resolved per call: controllers are cached per route, so a constructor-
     * injected (request-scoped) context could be stale in long-running runtimes.
     */
    protected function context(): TenantContext
    {
        return app(TenantContext::class);
    }

    protected function venueFromInput(?string $publicId, string $field = 'venue_id'): ?Venue
    {
        if ($publicId === null) {
            return null;
        }

        return Venue::query()->where('public_id', $publicId)->first()
            ?? throw ValidationException::withMessages([$field => [__('events.unknown_venue')]]);
    }

    protected function eventFromInput(?string $publicId, string $field = 'event_id'): ?Event
    {
        if ($publicId === null) {
            return null;
        }

        return Event::query()->where('public_id', $publicId)->first()
            ?? throw ValidationException::withMessages([$field => [__('events.unknown_event')]]);
    }
}
