<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Organizations\Models\DataExport;
use Illuminate\Http\Request;

/** @mixin DataExport */
final class DataExportResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'data_export', [
            'type' => $this->type,
            'status' => $this->status->value,
            'row_count' => $this->row_count,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ]);
    }
}
