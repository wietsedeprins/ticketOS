<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Domain\Ticketing\Enums\ActiveStatus;
use App\Domain\Ticketing\Enums\SalesChannelType;
use App\Domain\Ticketing\Models\SalesChannel;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class SalesChannelRequest extends CatalogRequest
{
    public function authorize(): bool
    {
        $channel = $this->route('salesChannel');

        return $channel instanceof SalesChannel ? Gate::allows('update', $channel) : Gate::allows('create', SalesChannel::class);
    }

    public function rules(): array
    {
        if ($this->isCreate()) {
            return [
                'key' => ['required', 'string', 'regex:/^[a-z0-9_]{2,40}$/'],
                'name' => ['required', 'string', 'min:2', 'max:120'],
                'channel_type' => ['required', Rule::enum(SalesChannelType::class)],
            ];
        }

        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'status' => ['sometimes', Rule::enum(ActiveStatus::class)],
        ];
    }
}
