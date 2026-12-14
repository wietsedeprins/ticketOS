<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Organizations\Enums\OrganizationStatus;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Organizations\Services\OrganizationService;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrganizationResource;
use App\Http\Responses\ApiResponse;
use App\Http\Support\CursorPage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Platform administration of tenants. Route middleware enforces the
 * platform permission and MFA; there is no tenant context here.
 */
final class PlatformOrganizationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Organization::query()
            ->when($request->string('filter.status')->toString() !== '', static fn ($q) => $q->where('status', $request->string('filter.status')->toString()))
            ->orderBy('id');

        $page = CursorPage::paginate($query, $request);

        return ApiResponse::success(OrganizationResource::collection($page->items())->resolve($request), meta: CursorPage::meta($page));
    }

    public function updateStatus(Request $request, Organization $organization, OrganizationService $service): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(OrganizationStatus::class)],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        /** @var User $operator */
        $operator = $request->user();
        $service->changeStatusAsPlatform($operator, $organization, OrganizationStatus::from($data['status']), $data['reason']);

        return ApiResponse::success(OrganizationResource::make($organization)->resolve($request));
    }
}
