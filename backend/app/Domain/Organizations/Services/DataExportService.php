<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Organizations\Enums\DataExportStatus;
use App\Domain\Organizations\Jobs\GenerateMemberExport;
use App\Domain\Organizations\Models\DataExport;
use App\Domain\Tenancy\TenantContext;
use App\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Asynchronous, audited, expiring exports (API doc §10 and §12).
 */
final class DataExportService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function requestMemberExport(TenantContext $context): DataExport
    {
        $export = DB::transaction(function () use ($context): DataExport {
            $export = new DataExport;
            $export->forceFill([
                'organization_id' => $context->organizationId(),
                'requested_by' => $context->user()?->id,
                'type' => 'members',
                'status' => DataExportStatus::Pending,
            ])->save();

            $this->audit->record(AuditEntry::inTenant($context, 'export.requested', 'data_export', $export->public_id, after: ['type' => 'members']));

            return $export;
        });

        GenerateMemberExport::dispatch((int) $context->organizationId(), $export->id);

        return $export->refresh();
    }

    public function download(TenantContext $context, DataExport $export): StreamedResponse
    {
        if ($export->status !== DataExportStatus::Completed || $export->storage_path === null
            || ($export->expires_at !== null && $export->expires_at->isPast())) {
            throw new ApiException('export_not_available', __('organizations.export_not_available'), 409);
        }

        $this->audit->record(AuditEntry::inTenant($context, 'export.downloaded', 'data_export', $export->public_id));

        return Storage::disk((string) config('ticketos.exports.disk'))->download(
            $export->storage_path,
            sprintf('members-%s.csv', $export->public_id),
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store'],
        );
    }
}
