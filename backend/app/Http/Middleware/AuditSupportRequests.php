<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In support mode every request (reads included) is written to the audit
 * log, and responses carry headers that clients use to show a clear
 * "support mode" indicator.
 */
final class AuditSupportRequests
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $session = $this->context->supportSession();

        if ($session === null) {
            return $response;
        }

        $this->audit->record(AuditEntry::inTenant(
            $this->context,
            'support.request',
            'support_session',
            $session->public_id,
            after: [
                'method' => $request->method(),
                'route' => $request->route()?->getName(),
                'status' => $response->getStatusCode(),
            ],
        ));

        $response->headers->set('X-TicketOS-Support-Session', $session->public_id);
        $response->headers->set('X-TicketOS-Support-Expires-At', $session->expires_at->toIso8601String());

        return $response;
    }
}
