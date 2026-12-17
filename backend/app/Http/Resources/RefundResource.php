<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Payments\Models\Refund;
use Illuminate\Http\Request;

/** @mixin Refund */
final class RefundResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'refund', [
            'kind' => $this->kind,
            'status' => $this->status->value,
            'amount_minor' => $this->amount_minor,
            'currency' => $this->currency,
            'reason' => $this->reason,
            'failure_code' => $this->failure_code,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ]);
    }
}
