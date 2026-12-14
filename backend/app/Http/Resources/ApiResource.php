<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resources follow docs/TICKETOS_API.md §1: {id, type, attributes}. The id
 * is always the public ULID; internal numeric IDs are never exposed.
 * Wrapping in {data, meta} is done by ApiResponse.
 */
abstract class ApiResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function envelope(string $id, string $type, array $attributes): array
    {
        return ['id' => $id, 'type' => $type, 'attributes' => $attributes];
    }
}
