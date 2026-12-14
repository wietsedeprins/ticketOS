<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organizations;

use App\Domain\ApiCredentials\Models\ApiCredential;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateUserOrApiKey;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lets an integration verify its key: which organization and scopes.
 */
final class IntegrationController extends Controller
{
    public function whoami(Request $request): JsonResponse
    {
        $credential = $request->attributes->get(AuthenticateUserOrApiKey::CREDENTIAL_ATTRIBUTE);

        if (! $credential instanceof ApiCredential) {
            return ApiResponse::error('api_key_required', __('api_credentials.key_required'), 401);
        }

        $organization = $credential->organization;

        return ApiResponse::success([
            'credential' => ['id' => $credential->public_id, 'name' => $credential->name, 'scopes' => $credential->scopes(), 'expires_at' => $credential->expires_at?->toIso8601String()],
            'organization' => ['id' => $organization->public_id, 'name' => $organization->name],
        ]);
    }
}
