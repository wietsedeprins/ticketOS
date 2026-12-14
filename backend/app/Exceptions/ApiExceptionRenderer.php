<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Http\Responses\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Renders every exception on API routes into the uniform error envelope.
 * Internal details (messages of unexpected exceptions, stack traces, SQL)
 * are never included; they are logged with the correlation ID instead.
 */
final class ApiExceptionRenderer
{
    public static function shouldRender(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    public function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! self::shouldRender($request)) {
            return null;
        }

        return match (true) {
            $e instanceof ApiException => ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details),
            $e instanceof ValidationException => ApiResponse::error(
                'validation_failed',
                __('errors.validation_failed'),
                422,
                ['fields' => $e->errors()],
            ),
            $e instanceof AuthenticationException => ApiResponse::error('unauthenticated', __('errors.unauthenticated'), 401),
            $e instanceof AuthorizationException, $e instanceof AccessDeniedHttpException => ApiResponse::error('forbidden', __('errors.forbidden'), 403),
            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => ApiResponse::error('not_found', __('errors.not_found'), 404),
            $e instanceof MethodNotAllowedHttpException => ApiResponse::error('method_not_allowed', __('errors.method_not_allowed'), 405, [], $e->getHeaders()),
            $e instanceof ThrottleRequestsException => ApiResponse::error('too_many_requests', __('errors.too_many_requests'), 429, [], $e->getHeaders()),
            $e instanceof HttpExceptionInterface => $this->renderHttpException($e),
            default => ApiResponse::error('internal_error', __('errors.internal_error'), 500),
        };
    }

    private function renderHttpException(HttpExceptionInterface $e): JsonResponse
    {
        $status = $e->getStatusCode();

        [$code, $key] = match ($status) {
            400 => ['bad_request', 'errors.bad_request'],
            409 => ['conflict', 'errors.conflict'],
            // Laravel's TokenMismatchException (stale Sanctum CSRF cookie).
            419 => ['csrf_token_mismatch', 'errors.csrf_token_mismatch'],
            503 => ['service_unavailable', 'errors.service_unavailable'],
            default => $status >= 500
                ? ['internal_error', 'errors.internal_error']
                : ['http_error', 'errors.http_error'],
        };

        return ApiResponse::error($code, __($key), $status, [], $e->getHeaders());
    }
}
