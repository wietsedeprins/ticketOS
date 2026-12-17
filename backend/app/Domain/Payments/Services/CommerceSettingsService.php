<?php

declare(strict_types=1);

namespace App\Domain\Payments\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Orders\Data\CommerceSettings;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Enums\SettlementModel;
use App\Domain\Payments\Models\PaymentAccount;
use App\Domain\Tenancy\TenantContext;
use App\Exceptions\ApiException;
use Illuminate\Support\Str;

/**
 * Payment route, VAT rates and buyer fees of an organization (ADR-0013 §3–4).
 * Values are configuration validated against platform limits; nothing here
 * activates real money flows (no live accounts can be created).
 */
final class CommerceSettingsService
{
    public function __construct(
        private readonly PaymentAccountResolver $accounts,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, int|string> $data validated input */
    public function update(TenantContext $context, array $data): CommerceSettings
    {
        $organization = Organization::query()->findOrFail($context->organizationId());
        $before = CommerceSettings::for($organization)->toArray();
        $after = [...$before, ...array_intersect_key($data, array_flip(CommerceSettings::KEYS))];

        $settings = (array) ($organization->settings_json ?? []);
        $settings['commerce'] = $after;
        $organization->forceFill(['settings_json' => $settings])->save();

        $this->audit->record(AuditEntry::inTenant($context, 'commerce_settings.updated', 'organization', $organization->public_id, $before, $after));

        return CommerceSettings::for($organization->refresh());
    }

    /** Is there a usable account for the configured route? Shown in the portal. */
    public function routeReady(Organization $organization): bool
    {
        try {
            $this->accounts->for($organization);

            return true;
        } catch (ApiException) {
            return false;
        }
    }

    /** Route B in test mode: an organizer-owned sandbox account. */
    public function createSandboxAccount(TenantContext $context): PaymentAccount
    {
        if (! config('ticketos.payments.sandbox_enabled')) {
            throw new ApiException('sandbox_disabled', __('payments.unavailable'), 409);
        }

        $account = new PaymentAccount;
        $account->forceFill([
            'organization_id' => $context->organizationId(),
            'provider' => 'sandbox',
            'settlement_model' => SettlementModel::Organizer,
            'mode' => PaymentAccount::MODE_TEST,
            'display_name' => 'Sandbox',
            'provider_account_ref' => 'sbx_acc_'.Str::lower(Str::random(16)),
            'webhook_secret' => Str::random(48),
            'status' => PaymentAccount::STATUS_ACTIVE,
        ])->save();

        $this->audit->record(AuditEntry::inTenant($context, 'payment_account.created', 'payment_account', $account->public_id, after: ['provider' => 'sandbox', 'mode' => PaymentAccount::MODE_TEST]));

        return $account;
    }
}
