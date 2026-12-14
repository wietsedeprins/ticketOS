<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organizations;

use App\Domain\Authorization\Services\RoleAssignmentService;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Services\MembershipService;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\SyncMemberRolesRequest;
use App\Http\Requests\Organizations\UpdateMembershipRequest;
use App\Http\Resources\MembershipResource;
use App\Http\Responses\ApiResponse;
use App\Http\Support\CursorPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Route-bound memberships are resolved with the tenant global scope active,
 * so a membership of another organization is a 404; policies re-check
 * ownership and permission.
 */
final class MemberController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Membership::class);

        $query = Membership::query()
            ->with(['user', 'roles'])
            ->when($request->string('filter.status')->toString() !== '', static fn ($q) => $q->where('status', $request->string('filter.status')->toString()))
            ->orderBy('id');

        $page = CursorPage::paginate($query, $request);

        return ApiResponse::success(MembershipResource::collection($page->items())->resolve($request), meta: CursorPage::meta($page));
    }

    public function show(Request $request, Membership $membership): JsonResponse
    {
        Gate::authorize('view', $membership);

        return ApiResponse::success(MembershipResource::make($membership->load(['user', 'roles']))->resolve($request));
    }

    public function update(UpdateMembershipRequest $request, Membership $membership, MembershipService $service): JsonResponse
    {
        Gate::authorize('update', $membership);

        $service->changeStatus($this->context(), $membership, MembershipStatus::from((string) $request->validated('status')));

        return ApiResponse::success(MembershipResource::make($membership->load(['user', 'roles']))->resolve($request));
    }

    public function destroy(Request $request, Membership $membership, MembershipService $service): JsonResponse
    {
        Gate::authorize('update', $membership);

        $service->changeStatus($this->context(), $membership, MembershipStatus::Revoked);

        return ApiResponse::success(MembershipResource::make($membership->load(['user', 'roles']))->resolve($request));
    }

    public function syncRoles(SyncMemberRolesRequest $request, Membership $membership, RoleAssignmentService $service): JsonResponse
    {
        Gate::authorize('assignRoles', $membership);

        /** @var list<string> $roleIds */
        $roleIds = $request->validated('role_ids');
        $service->sync($this->context(), $membership, $roleIds);

        return ApiResponse::success(MembershipResource::make($membership->load(['user', 'roles']))->resolve($request));
    }

    /**
     * Resolved per call: controllers are cached per route, so a constructor-
     * injected (request-scoped) context could be stale in long-running runtimes.
     */
    private function context(): TenantContext
    {
        return app(TenantContext::class);
    }
}
