<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use App\Domain\Audit\Models\AuditLog;
use App\Support\Correlation\CorrelationId;
use App\Support\Correlation\RequestMetadata;
use App\Support\Logging\SensitiveDataRedactor;
use Illuminate\Support\Str;

/**
 * Single entry point for writing audit records. Snapshots are redacted so
 * secrets (passwords, tokens, card data) never land in the audit trail.
 */
final class AuditLogger
{
    public function __construct(
        private readonly SensitiveDataRedactor $redactor,
    ) {}

    public function record(AuditEntry $entry): AuditLog
    {
        $log = new AuditLog;
        $log->forceFill([
            'organization_id' => $entry->organizationId,
            'actor_user_id' => $entry->actorUserId,
            'actor_type' => $entry->actorType,
            'support_session_id' => $entry->supportSessionId,
            'actor_credential_id' => $entry->actorCredentialId,
            'action' => $entry->action,
            'target_type' => $entry->targetType,
            'target_id' => $entry->targetId,
            'reason' => $entry->reason !== null ? Str::limit($entry->reason, 497) : null,
            'before_json' => $entry->before !== null ? $this->redactor->redact($entry->before) : null,
            'after_json' => $entry->after !== null ? $this->redactor->redact($entry->after) : null,
            'ip_address' => RequestMetadata::ip(),
            'user_agent' => RequestMetadata::userAgent(),
            'correlation_id' => CorrelationId::currentOrCreate(),
        ]);
        $log->save();

        return $log;
    }
}
