<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Organizations\Models\Organization;
use App\Domain\SupportAccess\Models\SupportSession;
use App\Domain\SupportAccess\Services\SupportSessionService;
use App\Domain\SupportAccess\SupportAccessLevel;
use App\Domain\SupportAccess\SupportSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\StartSupportSessionRequest;
use App\Http\Resources\SupportSessionResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SupportSessionController extends Controller
{
    public function __construct(private readonly SupportSessionService $sessions) {}

    /** The operator's own sessions, newest first. */
    public function index(Request $request): JsonResponse
    {
        /** @var User $operator */
        $operator = $request->user();

        $sessions = SupportSession::query()
            ->where('operator_user_id', $operator->id)
            ->when($request->boolean('filter.active'), static fn ($q) => $q->where('status', SupportSessionStatus::Active->value)->where('expires_at', '>', now()))
            ->with('organization')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return ApiResponse::success(SupportSessionResource::collection($sessions)->resolve($request));
    }

    public function store(StartSupportSessionRequest $request): JsonResponse
    {
        /** @var User $operator */
        $operator = $request->user();
        $organization = Organization::query()->where('public_id', $request->validated('organization_id'))->firstOrFail();

        $session = $this->sessions->start(
            $operator,
            $organization,
            (string) $request->validated('reason'),
            SupportAccessLevel::from((string) $request->validated('access_level')),
            (int) ($request->validated('duration_minutes') ?? config('ticketos.support.default_minutes')),
        );

        return ApiResponse::success(SupportSessionResource::make($session->load('organization'))->resolve($request), 201);
    }

    public function end(Request $request, SupportSession $supportSession): JsonResponse
    {
        /** @var User $operator */
        $operator = $request->user();
        $session = $this->sessions->end($operator, $supportSession);

        return ApiResponse::success(SupportSessionResource::make($session->load('organization'))->resolve($request));
    }
}
