<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organizations;

use App\Domain\Authorization\Models\Role;
use App\Domain\Authorization\Services\CustomRoleService;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\RoleRequest;
use App\Http\Resources\RoleResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * {role} is bound via assignableIn() (see routes/api/v1.php), so roles of
 * other organizations are a 404.
 */
final class RoleController extends Controller
{
    public function __construct(
        private readonly CustomRoleService $roles,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Role::class);

        $roles = Role::query()
            ->assignableIn($this->context()->organization())
            ->with('permissions')
            ->orderByRaw('organization_id IS NOT NULL')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(RoleResource::collection($roles)->resolve($request));
    }

    public function store(RoleRequest $request): JsonResponse
    {
        Gate::authorize('create', Role::class);

        /** @var list<string> $permissions */
        $permissions = $request->validated('permissions');
        $role = $this->roles->create($this->context(), (string) $request->validated('name'), $request->validated('description'), $permissions);

        return ApiResponse::success(RoleResource::make($role)->resolve($request), 201);
    }

    public function update(RoleRequest $request, Role $role): JsonResponse
    {
        Gate::authorize('update', $role);

        /** @var list<string>|null $permissions */
        $permissions = $request->validated('permissions');
        $role = $this->roles->update($this->context(), $role, $request->validated('name'), $request->validated('description'), $permissions);

        return ApiResponse::success(RoleResource::make($role)->resolve($request));
    }

    public function destroy(Role $role): JsonResponse
    {
        Gate::authorize('delete', $role);

        $this->roles->delete($this->context(), $role);

        return ApiResponse::success(['deleted' => true]);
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
