<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Identity\Services\CredentialVerifier;
use App\Domain\Identity\Tokens\MobileTokenService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Token authentication for the mobile app (ADR-0004).
 */
final class TokenController extends Controller
{
    public function __construct(private readonly MobileTokenService $tokens) {}

    public function store(LoginRequest $request, CredentialVerifier $verifier): JsonResponse
    {
        $request->validate(['device_name' => ['required', 'string', 'max:120']]);

        $user = $verifier->verify(
            (string) $request->validated('email'),
            (string) $request->validated('password'),
            $request->validated('mfa_code'),
            'mobile',
        );

        return ApiResponse::success($this->tokens->issue($user, (string) $request->validated('device_name')), 201);
    }

    public function refresh(Request $request): JsonResponse
    {
        $token = (string) $request->validate(['refresh_token' => ['required', 'string', 'max:200']])['refresh_token'];

        return ApiResponse::success($this->tokens->refresh($token));
    }
}
