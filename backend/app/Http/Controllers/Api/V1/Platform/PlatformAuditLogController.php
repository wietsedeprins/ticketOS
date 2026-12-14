<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Organizations\Models\Organization;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Http\Responses\ApiResponse;
use App\Http\Support\CursorPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PlatformAuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::query()
            ->select('audit_logs.*', 'users.public_id as actor_public_id', 'support_sessions.public_id as support_session_public_id')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.actor_user_id')
            ->leftJoin('support_sessions', 'support_sessions.id', '=', 'audit_logs.support_session_id')
            ->when($request->string('filter.action')->toString() !== '', static fn ($q) => $q->where('audit_logs.action', $request->string('filter.action')->toString()))
            ->when($request->string('filter.organization_id')->toString() !== '', static fn ($q) => $q->whereIn(
                'audit_logs.organization_id',
                Organization::query()->select('id')->where('public_id', $request->string('filter.organization_id')->toString()),
            ))
            ->orderByDesc('audit_logs.id');

        $page = CursorPage::paginate($query, $request, 50);

        return ApiResponse::success(AuditLogResource::collection($page->items())->resolve($request), meta: CursorPage::meta($page));
    }
}
