<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Payments\Models\PaymentAccount;
use Illuminate\Http\Request;

/** The webhook secret is never part of any response. @mixin PaymentAccount */
final class PaymentAccountResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'payment_account', [
            'provider' => $this->provider,
            'settlement_model' => $this->settlement_model->value,
            'mode' => $this->mode,
            'display_name' => $this->display_name,
            'owner' => $this->organization_id === null ? 'platform' : 'organization',
            'status' => $this->status,
            'created_at' => $this->created_at?->toIso8601String(),
        ]);
    }
}
