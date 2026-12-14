<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Authorization\Services\PermissionResolver;
use App\Domain\Identity\Services\PasswordService;
use App\Domain\Identity\Tokens\MobileTokenService;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Models\Membership;
use App\Domain\SupportAccess\Models\SupportSession;
use App\Domain\SupportAccess\SupportSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\SupportSessionResource;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

final class MeController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * The current user, their organizations with effective permissions,
     * their platform permissions and active support sessions. Clients use
     * this to show/hide features; the server stays authoritative.
     */
    public function show(Request $request, PermissionResolver $permissions): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $memberships = Membership::query()
            ->where('user_id', $user->id)
            ->where('status', '!=', MembershipStatus::Revoked->value)
            ->with('organization')
            ->orderBy('id')
            ->get()
            ->map(fn (Membership $m): array => [
                'id' => $m->public_id,
                'kind' => $m->kind->value,
                'status' => $m->status->value,
                'organization' => [
                    'id' => $m->organization->public_id,
                    'name' => $m->organization->name,
                    'slug' => $m->organization->slug,
                    'status' => $m->organization->status->value,
                    'require_mfa' => $m->organization->requiresMfa(),
                ],
                'permissions' => $permissions->forMembership($m),
            ])->all();

        $supportSessions = SupportSession::query()
            ->where('operator_user_id', $user->id)
            ->where('status', SupportSessionStatus::Active->value)
            ->where('expires_at', '>', now())
            ->with('organization')
            ->get();

        return ApiResponse::success([
            'user' => UserResource::make($user)->resolve($request),
            'memberships' => $memberships,
            'platform_permissions' => $permissions->forPlatformUser($user),
            'support_sessions' => SupportSessionResource::collection($supportSessions)->resolve($request),
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $before = $user->only(['name', 'phone', 'locale']);

        $user->forceFill($request->validated())->save();

        $this->audit->record(new AuditEntry('user.profile_updated', ActorType::User, $user->id, targetType: 'user', targetId: $user->public_id, before: $before, after: $user->only(['name', 'phone', 'locale'])));

        return ApiResponse::success(UserResource::make($user)->resolve($request));
    }

    public function changePassword(ChangePasswordRequest $request, PasswordService $passwords): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $passwords->change($user, (string) $request->validated('current_password'), (string) $request->validated('password'));

        return ApiResponse::success(['password_changed' => true]);
    }

    /**
     * Active mobile/API tokens of the user (never the token values).
     */
    public function tokens(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $current = $user->currentAccessToken();
        $currentId = $current instanceof PersonalAccessToken ? $current->getKey() : null;

        $tokens = $user->tokens()
            ->where(static fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByDesc('id')
            ->get()
            ->map(static fn (PersonalAccessToken $t): array => [
                'id' => (string) $t->getKey(),
                'type' => 'personal_access_token',
                'attributes' => [
                    'name' => $t->name,
                    'current' => $t->getKey() === $currentId,
                    'last_used_at' => $t->last_used_at?->toIso8601String(),
                    'expires_at' => $t->expires_at?->toIso8601String(),
                    'created_at' => $t->created_at?->toIso8601String(),
                ],
            ])->all();

        return ApiResponse::success($tokens);
    }

    public function revokeToken(Request $request, MobileTokenService $service, string $token): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Scoped to the user's own tokens: another user's token id is a 404.
        if (! ctype_digit($token) || ! $user->tokens()->whereKey((int) $token)->exists()) {
            return ApiResponse::error('not_found', __('errors.not_found'), 404);
        }

        $service->revokeAccessToken($user, (int) $token);

        return ApiResponse::success(['revoked' => true]);
    }
}
