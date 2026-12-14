<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Audit\Models\AuditLog;
use Illuminate\Http\Request;

/**
 * IP address and user agent are deliberately not exposed to organizations
 * (data minimisation); they stay available to platform audit.
 *
 * @mixin AuditLog
 */
final class AuditLogResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'audit_log', [
            'action' => $this->action,
            'actor_type' => $this->actor_type->value,
            'actor' => $this->actor_public_id ?? null,
            'support_session' => $this->support_session_public_id ?? null,
            'target_type' => $this->target_type,
            'target_id' => $this->target_id,
            'reason' => $this->reason,
            'before' => $this->before_json,
            'after' => $this->after_json,
            'correlation_id' => $this->correlation_id,
            'created_at' => $this->created_at->toIso8601String(),
        ]);
    }
}
