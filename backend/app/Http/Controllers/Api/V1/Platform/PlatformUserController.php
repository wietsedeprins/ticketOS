<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Services\UserAdministrationService;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PlatformUserController extends Controller
{
    public function updateStatus(Request $request, User $user, UserAdministrationService $service): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(UserStatus::class)],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        /** @var User $operator */
        $operator = $request->user();
        $service->changeStatus($operator, $user, UserStatus::from($data['status']), $data['reason']);

        return ApiResponse::success(UserResource::make($user)->resolve($request));
    }
}
