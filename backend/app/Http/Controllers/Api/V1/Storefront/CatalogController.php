<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Domain\Storefront\Services\BrandingService;
use App\Domain\Storefront\Services\StorefrontCatalog;
use App\Domain\Ticketing\Enums\SalesChannelType;
use App\Domain\Ticketing\Models\TicketTypeLocalization;
use App\Http\Resources\Storefront\StorefrontEventResource;
use App\Http\Responses\ApiResponse;
use App\Http\Support\CursorPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Public catalog: marketplace, organizer webshop and event pages. */
final class CatalogController extends StorefrontController
{
    public function __construct(
        private readonly StorefrontCatalog $catalog,
        private readonly BrandingService $branding,
    ) {}

    public function marketplace(Request $request): JsonResponse
    {
        $page = CursorPage::paginate($this->catalog->marketplaceEvents(), $request);

        return ApiResponse::success(StorefrontEventResource::collection($page->items())->resolve($request), meta: CursorPage::meta($page))
            ->header('Cache-Control', 'public, max-age=30');
    }

    public function organization(Request $request, string $slug): JsonResponse
    {
        $organization = $this->catalog->activeOrganization($slug) ?? throw $this->notFound();
        $branding = $this->branding->forOrganization($organization->id);
        $page = CursorPage::paginate($this->catalog->organizationEvents($organization), $request);

        return ApiResponse::success([
            'organization' => [
                'slug' => $organization->slug,
                'name' => $branding?->display_name ?? $organization->name,
                'branding' => [
                    'tagline' => $branding?->tagline,
                    'primary_color' => $branding?->primary_color,
                    'accent_color' => $branding?->accent_color,
                    'support_email' => $branding?->support_email,
                ],
            ],
            'events' => StorefrontEventResource::collection($page->items())->resolve($request),
        ], meta: CursorPage::meta($page))->header('Cache-Control', 'public, max-age=30');
    }

    public function event(Request $request, string $slug, string $eventSlug): JsonResponse
    {
        $validated = $request->validate(['channel' => ['sometimes', Rule::in(['marketplace', 'organizer_store'])]]);
        $organization = $this->catalog->activeOrganization($slug) ?? throw $this->notFound();
        $event = $this->catalog->event($organization, $eventSlug) ?? throw $this->notFound();
        $event->setRelation('organization', $organization);

        $type = ($validated['channel'] ?? 'organizer_store') === 'marketplace' ? SalesChannelType::Marketplace : SalesChannelType::OrganizerStore;
        $channel = $this->catalog->channel($organization->id, $type);
        $locale = app()->getLocale();

        $ticketTypes = array_map(static function (array $row) use ($locale): array {
            $type = $row['ticket_type'];
            /** @var TicketTypeLocalization|null $localized */
            $localized = $type->localizations->firstWhere('locale', $locale);

            return [
                'id' => $type->public_id,
                'name' => $localized->name ?? $type->name,
                'description' => $localized->description ?? $type->description,
                'category' => $type->category->value,
                'price_minor' => $row['price_minor'],
                'currency' => $type->currency,
                'min_per_order' => $type->min_per_order,
                'max_per_order' => $type->max_per_order,
                'on_sale' => $row['on_sale'],
                'availability' => $row['availability'],
            ];
        }, $this->catalog->offer($event, $channel));

        return ApiResponse::success([
            'event' => StorefrontEventResource::make($event)->resolve($request),
            'channel' => $channel?->channel_type->value,
            'ticket_types' => $ticketTypes,
        ])->header('Cache-Control', 'no-store');
    }
}
