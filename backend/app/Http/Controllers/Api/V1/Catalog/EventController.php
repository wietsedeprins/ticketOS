<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Authorization\Permission;
use App\Domain\Events\Enums\EventStatus;
use App\Domain\Events\Models\Event;
use App\Domain\Events\Services\EventLifecycle;
use App\Domain\Events\Services\EventService;
use App\Domain\Inventory\Services\AvailabilityService;
use App\Http\Requests\Catalog\EventRequest;
use App\Http\Resources\EventResource;
use App\Http\Responses\ApiResponse;
use App\Http\Support\CursorPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class EventController extends CatalogController
{
    public function __construct(
        private readonly EventService $events,
        private readonly EventLifecycle $lifecycle,
        private readonly AvailabilityService $availability,
    ) {}

    /**
     * Members with only event-scoped roles see just those events; API keys
     * (events:read) and organization-wide viewers see all events.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Event::class);

        $validated = $request->validate([
            'status' => ['sometimes', Rule::enum(EventStatus::class)],
        ]);

        $context = $this->context();
        $query = Event::query()->with(['venue', 'localizations'])->orderBy('starts_at')->orderBy('id');

        if ($context->credential() === null && ! $context->allows(Permission::EVENTS_VIEW)) {
            $query->whereIn('id', $context->eventIdsGranting(Permission::EVENTS_VIEW));
        }
        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $page = CursorPage::paginate($query, $request);

        return ApiResponse::success(EventResource::collection($page->items())->resolve($request), meta: CursorPage::meta($page));
    }

    public function store(EventRequest $request): JsonResponse
    {
        Gate::authorize('create', Event::class);

        $event = $this->events->create(
            $this->context(),
            $request->payload(),
            $this->venueFromInput($request->validated('venue_id')),
            $request->translations() ?? [],
        );

        return $this->respond($request, $event, 201);
    }

    public function show(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('view', $event);

        return $this->respond($request, $event);
    }

    public function update(EventRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('manage', $event);

        $venueGiven = $request->exists('venue_id');
        $updated = $this->events->update(
            $this->context(),
            $event,
            $request->payload(),
            $venueGiven ? $this->venueFromInput($request->validated('venue_id')) : null,
            $venueGiven,
            $request->translations(),
        );

        return $this->respond($request, $updated);
    }

    /** Publish now, or schedule with a future publish_at. */
    public function publish(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('manage', $event);

        $validated = $request->validate(['publish_at' => ['sometimes', 'nullable', 'date', 'after:now']]);
        $publishAt = isset($validated['publish_at']) ? Carbon::parse((string) $validated['publish_at'])->utc() : null;

        return $this->respond($request, $this->lifecycle->publish($this->context(), $event, $publishAt));
    }

    /** Explicit status transition (state machine in EventStatus). */
    public function status(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('manage', $event);

        $validated = $request->validate([
            'status' => ['required', Rule::enum(EventStatus::class)->except([EventStatus::Scheduled])],
        ]);

        $target = EventStatus::from((string) $validated['status']);

        return $this->respond($request, $this->lifecycle->transition($this->context(), $event, $target));
    }

    public function availability(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('view', $event);

        return ApiResponse::success([
            'event_id' => $event->public_id,
            'status' => $event->status->value,
            'currency' => $event->currency,
            'ticket_types' => $this->availability->forEvent($event),
        ]);
    }

    private function respond(Request $request, Event $event, int $status = 200): JsonResponse
    {
        $event->loadMissing(['venue', 'localizations']);

        return ApiResponse::success(EventResource::make($event)->resolve($request), $status);
    }
}
