<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organizations;

use App\Domain\ApiCredentials\Models\ApiCredential;
use App\Domain\ApiCredentials\Services\ApiCredentialService;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\CreateApiCredentialRequest;
use App\Http\Resources\ApiCredentialResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

final class ApiCredentialController extends Controller
{
    public function __construct(
        private readonly ApiCredentialService $credentials,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ApiCredential::class);

        $credentials = ApiCredential::query()->orderByDesc('id')->get();

        return ApiResponse::success(ApiCredentialResource::collection($credentials)->resolve($request));
    }

    public function store(CreateApiCredentialRequest $request): JsonResponse
    {
        Gate::authorize('create', ApiCredential::class);

        $expires = $request->validated('expires_at');
        /** @var list<string> $scopes */
        $scopes = $request->validated('scopes');

        $result = $this->credentials->create(
            $this->context(),
            (string) $request->validated('name'),
            $scopes,
            $expires !== null ? Carbon::parse((string) $expires)->utc() : null,
            $request->validated('rate_limit_per_minute'),
        );

        return $this->withKey($request, $result, 201);
    }

    public function rotate(Request $request, ApiCredential $credential): JsonResponse
    {
        Gate::authorize('manage', $credential);

        $validated = $request->validate([
            'grace_period_minutes' => ['sometimes', 'integer', 'min:0', 'max:'.config('ticketos.api_credentials.max_rotation_grace_minutes')],
        ]);
        $grace = (int) ($validated['grace_period_minutes'] ?? 0);

        return $this->withKey($request, $this->credentials->rotate($this->context(), $credential, $grace), 201);
    }

    public function revoke(Request $request, ApiCredential $credential): JsonResponse
    {
        Gate::authorize('manage', $credential);

        return ApiResponse::success(ApiCredentialResource::make($this->credentials->revoke($this->context(), $credential))->resolve($request));
    }

    /**
     * @param  array{credential: ApiCredential, key: string}  $result
     */
    private function withKey(Request $request, array $result, int $status): JsonResponse
    {
        $data = ApiCredentialResource::make($result['credential'])->resolve($request);
        // Shown exactly once; not retrievable afterwards.
        $data['attributes']['key'] = $result['key'];

        return ApiResponse::success($data, $status)->header('Cache-Control', 'no-store');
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
