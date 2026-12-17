<?php

declare(strict_types=1);

namespace App\Domain\Payments\Services;

use App\Domain\Orders\Data\CommerceSettings;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Enums\SettlementModel;
use App\Domain\Payments\Models\PaymentAccount;
use Illuminate\Support\Facades\Log;

/**
 * Picks the PSP account an organization's buyers pay into (ADR-0013 §4):
 *
 *   route "platform"  -> the TicketOS platform account (organization_id NULL)
 *   route "organizer" -> the organization's own PSP account
 *
 * Live accounts are refused while ticketos.payments.allow_live is false, so
 * no configuration mistake can start moving real money.
 */
final class PaymentAccountResolver
{
    public function __construct(private readonly PaymentProviders $providers) {}

    public function for(Organization $organization): PaymentAccount
    {
        $route = CommerceSettings::for($organization)->paymentRoute;

        $query = PaymentAccount::query()->where('status', PaymentAccount::STATUS_ACTIVE)->where('settlement_model', $route->value);
        $query = $route === SettlementModel::Platform
            ? $query->whereNull('organization_id')
            : $query->where('organization_id', $organization->id);

        $account = $query->orderBy('id')->get()->first(fn (PaymentAccount $a): bool => $this->usable($a));
        if ($account === null) {
            Log::warning('payment.account_unavailable', ['organization_id' => $organization->id, 'route' => $route->value]);

            throw PaymentErrors::unavailable();
        }

        return $account;
    }

    public function usable(PaymentAccount $account): bool
    {
        if (! $this->providers->has($account->provider)) {
            return false;
        }
        if ($account->mode === PaymentAccount::MODE_LIVE && ! config('ticketos.payments.allow_live')) {
            return false;
        }

        return ! ($account->provider === 'sandbox' && ! config('ticketos.payments.sandbox_enabled'));
    }
}
