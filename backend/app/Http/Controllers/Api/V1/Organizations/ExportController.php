<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organizations;

use App\Domain\Organizations\Models\DataExport;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Services\DataExportService;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Resources\DataExportResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportController extends Controller
{
    public function __construct(
        private readonly DataExportService $exports,
    ) {}

    public function storeMembers(Request $request): JsonResponse
    {
        Gate::authorize('export', Membership::class);

        return ApiResponse::success(DataExportResource::make($this->exports->requestMemberExport($this->context()))->resolve($request), 202);
    }

    public function show(Request $request, DataExport $export): JsonResponse
    {
        Gate::authorize('view', $export);

        return ApiResponse::success(DataExportResource::make($export)->resolve($request));
    }

    public function download(DataExport $export): StreamedResponse
    {
        Gate::authorize('view', $export);

        return $this->exports->download($this->context(), $export);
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
