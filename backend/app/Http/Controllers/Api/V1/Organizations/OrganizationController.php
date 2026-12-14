<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organizations;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Organizations\Services\OrganizationService;
use App\Domain\Tenancy\TenantContext;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\CreateOrganizationRequest;
use App\Http\Requests\Organizations\UpdateOrganizationRequest;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\OrganizationResource;
use App\Http\Responses\ApiResponse;
use App\Http\Support\CursorPage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class OrganizationController extends Controller
{
    public function __construct(
        private readonly OrganizationService $organizations,
    ) {}

    /** Organizations the user is a (non-revoked) member of. */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $organizations = Organization::query()
            ->whereHas('memberships', static fn ($q) => $q->where('user_id', $user->id)->where('status', '!=', MembershipStatus::Revoked->value))
            ->orderBy('name')
            ->get();

        return ApiResponse::success(OrganizationResource::collection($organizations)->resolve($request));
    }

    public function store(CreateOrganizationRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasVerifiedEmail()) {
            throw new ApiException('email_not_verified', __('auth.email_not_verified'), 403);
        }

        $organization = $this->organizations->create($user, $request->validated());

        return ApiResponse::success(OrganizationResource::make($organization)->resolve($request), 201);
    }

    public function show(Request $request): JsonResponse
    {
        $organization = $this->context()->organization();
        Gate::authorize('view', $organization);

        return ApiResponse::success(OrganizationResource::make($organization)->resolve($request));
    }

    public function update(UpdateOrganizationRequest $request): JsonResponse
    {
        Gate::authorize('update', $this->context()->organization());

        $organization = $this->organizations->update($this->context(), $request->validated());

        return ApiResponse::success(OrganizationResource::make($organization)->resolve($request));
    }

    public function updateSecurity(Request $request): JsonResponse
    {
        Gate::authorize('manageSecurity', $this->context()->organization());
        $data = $request->validate(['require_mfa' => ['required', 'boolean']]);

        $organization = $this->organizations->updateSecurity($this->context(), (bool) $data['require_mfa']);

        return ApiResponse::success(OrganizationResource::make($organization)->resolve($request));
    }

    public function close(Request $request): JsonResponse
    {
        Gate::authorize('close', $this->context()->organization());
        $data = $request->validate(['confirm_slug' => ['required', 'string', 'max:80']]);

        $organization = $this->organizations->close($this->context(), (string) $data['confirm_slug']);

        return ApiResponse::success(OrganizationResource::make($organization)->resolve($request));
    }

    public function auditLogs(Request $request): JsonResponse
    {
        Gate::authorize('viewAuditLog', $this->context()->organization());

        $query = AuditLog::query()
            ->select('audit_logs.*', 'users.public_id as actor_public_id', 'support_sessions.public_id as support_session_public_id')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.actor_user_id')
            ->leftJoin('support_sessions', 'support_sessions.id', '=', 'audit_logs.support_session_id')
            ->where('audit_logs.organization_id', $this->context()->organizationId())
            ->when($request->string('filter.action')->toString() !== '', static fn ($q) => $q->where('audit_logs.action', $request->string('filter.action')->toString()))
            ->orderByDesc('audit_logs.id');

        $page = CursorPage::paginate($query, $request, 50);

        return ApiResponse::success(AuditLogResource::collection($page->items())->resolve($request), meta: CursorPage::meta($page));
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
