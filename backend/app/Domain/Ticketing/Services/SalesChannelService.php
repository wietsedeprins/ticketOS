<?php

declare(strict_types=1);

namespace App\Domain\Ticketing\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Inventory\Services\InventoryErrors;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Ticketing\Enums\ActiveStatus;
use App\Domain\Ticketing\Enums\SalesChannelType;
use App\Domain\Ticketing\Models\SalesChannel;
use App\Exceptions\ApiException;

/**
 * Sales channels decide where ticket types are offered and which actors may
 * sell; they never hold their own stock.
 */
final class SalesChannelService
{
    /** @var list<array{key: string, name: string, channel_type: SalesChannelType}> */
    private const DEFAULTS = [
        ['key' => 'marketplace', 'name' => 'TicketOS marketplace', 'channel_type' => SalesChannelType::Marketplace],
        ['key' => 'organizer_store', 'name' => 'Organizer webshop', 'channel_type' => SalesChannelType::OrganizerStore],
        ['key' => 'partner_api', 'name' => 'Partner API', 'channel_type' => SalesChannelType::PartnerApi],
        ['key' => 'box_office', 'name' => 'Box office', 'channel_type' => SalesChannelType::Pos],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** Gives a new organization the default channels (idempotent). */
    public function provisionDefaults(Organization $organization): void
    {
        foreach (self::DEFAULTS as $default) {
            $exists = SalesChannel::query()->withoutGlobalScope('tenant')
                ->where('organization_id', $organization->id)->where('key', $default['key'])->exists();

            if (! $exists) {
                $channel = new SalesChannel;
                $channel->forceFill([...$default, 'organization_id' => $organization->id, 'status' => ActiveStatus::Active])->save();
            }
        }
    }

    /**
     * @param  array{key: string, name: string, channel_type: string}  $data  validated input
     */
    public function create(TenantContext $context, array $data): SalesChannel
    {
        if (SalesChannel::query()->where('key', $data['key'])->exists()) {
            throw new ApiException('sales_channel_key_taken', __('events.channel_key_taken'), 409);
        }

        $channel = new SalesChannel;
        $channel->forceFill([...$data, 'organization_id' => $context->organizationId(), 'status' => ActiveStatus::Active])->save();

        $this->audit->record(AuditEntry::inTenant($context, 'sales_channel.created', 'sales_channel', $channel->public_id, after: $channel->only(['key', 'name', 'channel_type', 'status'])));

        return $channel->refresh();
    }

    /**
     * @param  array{name?: string, status?: string}  $data  validated input
     */
    public function update(TenantContext $context, SalesChannel $channel, array $data): SalesChannel
    {
        $before = $channel->only(['name', 'status']);
        $channel->forceFill($data)->save();

        $this->audit->record(AuditEntry::inTenant($context, 'sales_channel.updated', 'sales_channel', $channel->public_id, $before, $channel->only(['name', 'status'])));

        return $channel->refresh();
    }

    /**
     * The channel an actor sells through. Actors are limited to the channel
     * types they may use; the request can only pick among those.
     *
     * @param  list<SalesChannelType>  $allowedTypes
     */
    public function resolveForActor(int $organizationId, array $allowedTypes, ?string $requestedKey): SalesChannel
    {
        $query = SalesChannel::query()->withoutGlobalScope('tenant')->where('organization_id', $organizationId);

        $channel = $requestedKey !== null
            ? $query->where('key', $requestedKey)->first()
            : $query->whereIn('channel_type', $allowedTypes)->where('status', ActiveStatus::Active)->orderBy('id')->first();

        if ($channel === null || ! in_array($channel->channel_type, $allowedTypes, true)) {
            throw InventoryErrors::channelNotAllowed();
        }

        return $channel;
    }
}
