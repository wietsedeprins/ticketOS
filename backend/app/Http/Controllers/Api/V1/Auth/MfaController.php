<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Identity\Mfa\MfaService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\MfaCodeRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MfaController extends Controller
{
    public function __construct(private readonly MfaService $mfa) {}

    /**
     * Returns the secret (for manual entry) and a QR code once; MFA is only
     * enabled after confirm().
     */
    public function setup(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->mfa->beginSetup($user))->header('Cache-Control', 'no-store');
    }

    public function confirm(MfaCodeRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $codes = $this->mfa->confirm($user, (string) $request->validated('code'));

        return ApiResponse::success(['mfa_enabled' => true, 'recovery_codes' => $codes])->header('Cache-Control', 'no-store');
    }

    public function disable(MfaCodeRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->mfa->disable($user, (string) $request->validated('code'));

        return ApiResponse::success(['mfa_enabled' => false]);
    }
}
