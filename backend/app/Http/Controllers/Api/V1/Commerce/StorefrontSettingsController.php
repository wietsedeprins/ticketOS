<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Commerce;

use App\Domain\Orders\Data\CommerceSettings;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Models\PaymentAccount;
use App\Domain\Payments\Services\CommerceSettingsService;
use App\Domain\Storefront\Models\OrganizationBranding;
use App\Domain\Storefront\Models\OrganizationDomain;
use App\Domain\Storefront\Services\BrandingService;
use App\Domain\Storefront\Services\DomainService;
use App\Http\Controllers\Api\V1\Catalog\CatalogController;
use App\Http\Requests\Commerce\BrandingRequest;
use App\Http\Requests\Commerce\CommerceSettingsRequest;
use App\Http\Requests\Commerce\DomainRequest;
use App\Http\Resources\OrganizationDomainResource;
use App\Http\Resources\PaymentAccountResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Webshop branding, custom domains, payment route and accounts. */
final class StorefrontSettingsController extends CatalogController
{
    public function __construct(
        private readonly BrandingService $branding,
        private readonly DomainService $domains,
        private readonly CommerceSettingsService $commerce,
    ) {}

    public function showBranding(): JsonResponse
    {
        Gate::authorize('view', OrganizationBranding::class);

        return ApiResponse::success($this->brandingData($this->branding->forOrganization((int) $this->context()->organizationId())));
    }

    public function updateBranding(BrandingRequest $request): JsonResponse
    {
        Gate::authorize('update', OrganizationBranding::class);

        return ApiResponse::success($this->brandingData($this->branding->update($this->context(), $request->validated())));
    }

    public function domains(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', OrganizationDomain::class);

        return ApiResponse::success(OrganizationDomainResource::collection(OrganizationDomain::query()->orderBy('id')->get())->resolve($request));
    }

    public function storeDomain(DomainRequest $request): JsonResponse
    {
        Gate::authorize('create', OrganizationDomain::class);

        return ApiResponse::success(OrganizationDomainResource::make($this->domains->add($this->context(), (string) $request->validated('domain')))->resolve($request), 201);
    }

    public function verifyDomain(Request $request, OrganizationDomain $domain): JsonResponse
    {
        Gate::authorize('update', $domain);

        return ApiResponse::success(OrganizationDomainResource::make($this->domains->verify($domain))->resolve($request));
    }

    public function destroyDomain(OrganizationDomain $domain): JsonResponse
    {
        Gate::authorize('delete', $domain);
        $this->domains->remove($this->context(), $domain);

        return ApiResponse::success(['deleted' => true]);
    }

    public function showCommerce(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', PaymentAccount::class);
        $organization = Organization::query()->findOrFail($this->context()->organizationId());

        return ApiResponse::success($this->commerceData($request, $organization, CommerceSettings::for($organization)));
    }

    public function updateCommerce(CommerceSettingsRequest $request): JsonResponse
    {
        Gate::authorize('updateSettings', PaymentAccount::class);
        $settings = $this->commerce->update($this->context(), $request->validated());

        return ApiResponse::success($this->commerceData($request, Organization::query()->findOrFail($this->context()->organizationId()), $settings));
    }

    public function storeSandboxAccount(Request $request): JsonResponse
    {
        Gate::authorize('create', PaymentAccount::class);

        return ApiResponse::success(PaymentAccountResource::make($this->commerce->createSandboxAccount($this->context()))->resolve($request), 201);
    }

    /** @return array<string, mixed> */
    private function commerceData(Request $request, Organization $organization, CommerceSettings $settings): array
    {
        $accounts = PaymentAccount::query()->where('organization_id', $organization->id)->orderBy('id')->get();

        return [
            'settings' => $settings->toArray(),
            'route_ready' => $this->commerce->routeReady($organization),
            'live_payments_enabled' => (bool) config('ticketos.payments.allow_live'),
            'accounts' => PaymentAccountResource::collection($accounts)->resolve($request),
        ];
    }

    /** @return array<string, string|null> */
    private function brandingData(?OrganizationBranding $branding): array
    {
        return [
            'display_name' => $branding?->display_name,
            'tagline' => $branding?->tagline,
            'primary_color' => $branding?->primary_color,
            'accent_color' => $branding?->accent_color,
            'support_email' => $branding?->support_email,
        ];
    }
}
