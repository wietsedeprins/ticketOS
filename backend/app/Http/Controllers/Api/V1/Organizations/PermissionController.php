<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organizations;

use App\Domain\ApiCredentials\ApiScope;
use App\Domain\Authorization\Models\AccessPermission;
use App\Domain\Authorization\PermissionCatalog;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Reference data for building role and API-credential editors. Contains
 * no tenant data.
 */
final class PermissionController extends Controller
{
    public function index(): JsonResponse
    {
        $permissions = AccessPermission::query()
            ->where('scope_type', PermissionCatalog::SCOPE_ORGANIZATION)
            ->orderBy('key')
            ->get()
            ->map(static fn (AccessPermission $p): array => [
                'key' => $p->key,
                'description' => $p->description,
                'event_scopable' => $p->event_scopable,
                'staff_only' => $p->staff_only,
            ])->all();

        return ApiResponse::success(['permissions' => $permissions, 'api_scopes' => ApiScope::all()]);
    }
}
