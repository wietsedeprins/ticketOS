<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Correlation\CorrelationId;
use App\Support\Correlation\RequestMetadata;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AssignCorrelationId
{
    public function handle(Request $request, Closure $next): Response
    {
        $incoming = $request->headers->get(CorrelationId::HEADER);
        $correlationId = CorrelationId::isValid($incoming) ? (string) $incoming : CorrelationId::generate();

        CorrelationId::set($correlationId);
        $request->headers->set(CorrelationId::HEADER, $correlationId);
        RequestMetadata::capture($request->ip(), $request->userAgent());

        $response = $next($request);
        $response->headers->set(CorrelationId::HEADER, $correlationId);

        return $response;
    }
}
