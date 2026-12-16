<?php

declare(strict_types=1);

namespace App\Domain\Customers\Services;

use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\CustomerConsent;
use Illuminate\Support\Carbon;

/**
 * Buyers belong to the organizer they buy from (GDPR: the organizer is the
 * controller, CLAUDE.md §9); the same e-mail at two organizers is two
 * customers. Runs inside the checkout transaction.
 */
final class CustomerService
{
    /**
     * @param  array{email: string, first_name: string, last_name: string}  $buyer
     */
    public function upsert(int $organizationId, array $buyer, string $locale): Customer
    {
        $normalized = Customer::normalizeEmail($buyer['email']);
        $customer = Customer::query()->withoutGlobalScope('tenant')
            ->where('organization_id', $organizationId)->where('email_normalized', $normalized)
            ->lockForUpdate()->first() ?? new Customer;

        $customer->forceFill([
            'organization_id' => $organizationId,
            'email' => mb_substr(trim($buyer['email']), 0, 254),
            'email_normalized' => $normalized,
            'first_name' => mb_substr(trim($buyer['first_name']), 0, 100),
            'last_name' => mb_substr(trim($buyer['last_name']), 0, 100),
            'locale' => $locale,
        ])->save();

        return $customer;
    }

    /**
     * Records an explicit opt-in to the organizer's marketing (never
     * TicketOS marketing, never pre-ticked: CLAUDE.md §9).
     *
     * @param  array<string, string>  $evidence
     */
    public function recordMarketingConsent(Customer $customer, string $source, array $evidence): void
    {
        $consent = new CustomerConsent;
        $consent->forceFill([
            'organization_id' => $customer->organization_id,
            'customer_id' => $customer->id,
            'purpose' => CustomerConsent::PURPOSE_ORGANIZER_MARKETING,
            'status' => 'granted',
            'source' => $source,
            'policy_version' => (string) config('ticketos.commerce.consent_policy_version'),
            'captured_at' => Carbon::now(),
            'evidence_json' => $evidence,
        ])->save();
    }
}
