<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Services\CredentialVerifier;
use App\Domain\Identity\Services\PasswordService;
use App\Domain\Identity\Services\RegistrationService;
use App\Domain\Identity\Tokens\MobileTokenService;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Web session authentication (Sanctum stateful SPA) and account recovery.
 * Mobile clients use TokenController instead.
 */
final class AuthController extends Controller
{
    public function __construct(
        private readonly CredentialVerifier $verifier,
        private readonly AuditLogger $audit,
    ) {}

    public function register(RegisterRequest $request, RegistrationService $registration): JsonResponse
    {
        $user = $registration->register($request->validated());

        if ($request->hasSession()) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        }

        return ApiResponse::success(UserResource::make($user)->resolve($request), 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        if (! $request->hasSession()) {
            // Not a request from a first-party web origin: use POST /auth/tokens.
            throw new ApiException('session_unavailable', __('auth.session_unavailable'), 400);
        }

        $user = $this->verifier->verify(
            (string) $request->validated('email'),
            (string) $request->validated('password'),
            $request->validated('mfa_code'),
            'web',
        );

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return ApiResponse::success(UserResource::make($user)->resolve($request));
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            app(MobileTokenService::class)->revokeAccessToken($user, (int) $token->getKey());
        } else {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        $this->audit->record(new AuditEntry('auth.logout', ActorType::User, $user->id, targetType: 'user', targetId: $user->public_id));

        return ApiResponse::success(['logged_out' => true]);
    }

    /**
     * Always answers 202, whether or not the address exists (no enumeration).
     */
    public function forgotPassword(Request $request, PasswordService $passwords): JsonResponse
    {
        $email = (string) $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:254']])['email'];

        $passwords->sendResetLink($email);

        return ApiResponse::success(['message' => __('auth.reset_link_sent_if_exists')], 202);
    }

    public function resetPassword(ResetPasswordRequest $request, PasswordService $passwords): JsonResponse
    {
        $data = $request->validated();
        $passwords->reset($data['email'], $data['token'], $data['password']);

        return ApiResponse::success(['password_reset' => true]);
    }

    /**
     * Target of the signed link in the verification e-mail. Redirects to the
     * organizer app with the outcome.
     */
    public function verifyEmail(Request $request, string $user, string $hash): RedirectResponse
    {
        $target = config('ticketos.frontend.organizer_url').'/email-verified';

        /** @var User|null $model */
        $model = User::query()->where('public_id', $user)->first();

        if ($model === null || ! hash_equals(sha1($model->email), $hash)) {
            return redirect()->away($target.'?status=invalid');
        }

        if (! $model->hasVerifiedEmail()) {
            $model->markEmailAsVerified();
            $this->audit->record(new AuditEntry('auth.email_verified', ActorType::User, $model->id, targetType: 'user', targetId: $model->public_id));
        }

        return redirect()->away($target.'?status=verified');
    }

    public function resendVerification(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return ApiResponse::success(['message' => __('auth.verification_sent')], 202);
    }
}
