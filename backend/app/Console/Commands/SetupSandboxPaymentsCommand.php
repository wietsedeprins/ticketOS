<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Enums\SettlementModel;
use App\Domain\Payments\Models\PaymentAccount;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Creates a sandbox PSP account: the platform account (route A) or, with
 * --organization, an organizer-owned account (route B). Test mode only;
 * the webhook secret is generated and stored encrypted, never printed.
 */
final class SetupSandboxPaymentsCommand extends Command
{
    protected $signature = 'ticketos:payments-sandbox-setup {--organization= : Organization slug for an organizer-owned account}';

    protected $description = 'Create a sandbox payment account (test mode, no real money)';

    public function handle(): int
    {
        if (! config('ticketos.payments.sandbox_enabled')) {
            $this->error('The sandbox PSP is disabled in this environment.');

            return self::FAILURE;
        }

        $organization = null;
        if (is_string($this->option('organization'))) {
            $organization = Organization::query()->where('slug', $this->option('organization'))->first();
            if ($organization === null) {
                $this->error('Organization not found.');

                return self::FAILURE;
            }
        }

        $existing = PaymentAccount::query()->where('provider', 'sandbox')
            ->where('organization_id', $organization?->id)->where('status', PaymentAccount::STATUS_ACTIVE)->first();
        if ($existing !== null) {
            $this->info("Sandbox account {$existing->public_id} already exists.");

            return self::SUCCESS;
        }

        $account = new PaymentAccount;
        $account->forceFill([
            'organization_id' => $organization?->id,
            'provider' => 'sandbox',
            'settlement_model' => $organization === null ? SettlementModel::Platform : SettlementModel::Organizer,
            'mode' => PaymentAccount::MODE_TEST,
            'display_name' => $organization === null ? 'TicketOS sandbox (platform)' : 'Sandbox ('.$organization->slug.')',
            'provider_account_ref' => 'sbx_acc_'.Str::lower(Str::random(16)),
            'webhook_secret' => Str::random(48),
            'status' => PaymentAccount::STATUS_ACTIVE,
        ])->save();

        $this->info("Created sandbox account {$account->public_id}.");

        return self::SUCCESS;
    }
}
