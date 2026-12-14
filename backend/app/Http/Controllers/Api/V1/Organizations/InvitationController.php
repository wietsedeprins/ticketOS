<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organizations;

use App\Domain\Organizations\Enums\MembershipKind;
use App\Domain\Organizations\Models\Invitation;
use App\Domain\Organizations\Services\InvitationService;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\InviteMemberRequest;
use App\Http\Resources\InvitationResource;
use App\Http\Resources\MembershipResource;
use App\Http\Responses\ApiResponse;
use App\Http\Support\CursorPage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class InvitationController extends Controller
{
    public function __construct(private readonly InvitationService $invitations) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Invitation::class);

        $page = CursorPage::paginate(Invitation::query()->with('roles')->orderByDesc('id'), $request);

        return ApiResponse::success(InvitationResource::collection($page->items())->resolve($request), meta: CursorPage::meta($page));
    }

    public function store(InviteMemberRequest $request, TenantContext $context): JsonResponse
    {
        Gate::authorize('create', Invitation::class);

        /** @var list<string> $roleIds */
        $roleIds = $request->validated('role_ids');
        $invitation = $this->invitations->invite(
            $context,
            (string) $request->validated('email'),
            MembershipKind::from((string) $request->validated('kind')),
            $roleIds,
        );

        return ApiResponse::success(InvitationResource::make($invitation->load('roles'))->resolve($request), 201);
    }

    public function revoke(Request $request, Invitation $invitation, TenantContext $context): JsonResponse
    {
        Gate::authorize('revoke', $invitation);

        $invitation = $this->invitations->revoke($context, $invitation);

        return ApiResponse::success(InvitationResource::make($invitation->load('roles'))->resolve($request));
    }

    /** Not tenant-scoped: the token identifies the invitation. */
    public function accept(Request $request): JsonResponse
    {
        $token = (string) $request->validate(['token' => ['required', 'string', 'max:200']])['token'];

        /** @var User $user */
        $user = $request->user();
        $membership = $this->invitations->accept($user, $token);

        return ApiResponse::success(MembershipResource::make($membership->load(['roles', 'organization']))->resolve($request) + [
            'organization' => ['id' => $membership->organization->public_id, 'name' => $membership->organization->name],
        ]);
    }
}
