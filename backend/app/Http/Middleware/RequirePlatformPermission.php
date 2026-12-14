<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Authorization\Services\PermissionResolver;
use App\Exceptions\ApiException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform administration: separate platform permissions (never derived
 * from organization roles) and MFA is mandatory (CLAUDE.md §10, ADR-0004).
 */
final class RequirePlatformPermission
{
    public function __construct(private readonly PermissionResolver $permissions) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! in_array($permission, $this->permissions->forPlatformUser($user), true)) {
            throw new ApiException('forbidden', __('errors.forbidden'), 403);
        }

        if (! $user->mfa_enabled) {
            throw new ApiException('mfa_enrollment_required', __('auth.mfa_required_for_platform'), 403);
        }

        return $next($request);
    }
}
