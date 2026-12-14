<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Jobs;

use App\Domain\Organizations\Enums\DataExportStatus;
use App\Domain\Organizations\Models\DataExport;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Models\Organization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Writes a CSV of the organization's members to tenant-scoped storage:
 * tenants/{organization_public_id}/exports/{export_public_id}.csv
 *
 * The job carries the organization explicitly and filters every query by
 * it (it does not rely on a request-scoped tenant context).
 */
final class GenerateMemberExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $exportId,
    ) {}

    public function handle(): void
    {
        Context::add('organization_id', $this->organizationId);

        /** @var DataExport $export */
        $export = DataExport::query()->withoutGlobalScope('tenant')
            ->where('organization_id', $this->organizationId)
            ->findOrFail($this->exportId);

        if ($export->status === DataExportStatus::Completed) {
            return; // idempotent on retry
        }

        /** @var Organization $organization */
        $organization = Organization::query()->findOrFail($this->organizationId);

        $handle = fopen('php://temp', 'w+b');
        fputcsv($handle, ['membership_id', 'name', 'email', 'kind', 'status', 'roles', 'joined_at'], escape: '');
        $rows = 0;

        Membership::query()->withoutGlobalScope('tenant')
            ->where('organization_id', $this->organizationId)
            ->with(['user:id,name,email', 'roles:id,key'])
            ->orderBy('id')
            ->chunk(500, function ($memberships) use ($handle, &$rows): void {
                foreach ($memberships as $membership) {
                    fputcsv($handle, [
                        $membership->public_id,
                        self::safeCell($membership->user->name),
                        self::safeCell($membership->user->email),
                        $membership->kind->value,
                        $membership->status->value,
                        $membership->roles->pluck('key')->unique()->implode(' '),
                        $membership->joined_at?->toIso8601String(),
                    ], escape: '');
                    $rows++;
                }
            });

        rewind($handle);
        $path = sprintf('tenants/%s/exports/%s.csv', $organization->public_id, $export->public_id);
        Storage::disk((string) config('ticketos.exports.disk'))->put($path, (string) stream_get_contents($handle));
        fclose($handle);

        $export->forceFill([
            'status' => DataExportStatus::Completed,
            'storage_path' => $path,
            'row_count' => $rows,
            'completed_at' => now(),
            'expires_at' => now()->addHours((int) config('ticketos.exports.ttl_hours')),
        ])->save();
    }

    public function failed(Throwable $e): void
    {
        DataExport::query()->withoutGlobalScope('tenant')
            ->where('organization_id', $this->organizationId)
            ->whereKey($this->exportId)
            ->update(['status' => DataExportStatus::Failed->value]);

        Log::error('Member export failed', ['export_id' => $this->exportId, 'exception' => $e::class]);
    }

    /** Neutralises spreadsheet formula injection. */
    private static function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
