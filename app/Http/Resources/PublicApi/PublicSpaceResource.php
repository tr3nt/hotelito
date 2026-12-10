<?php

declare(strict_types=1);

namespace App\Http\Resources\PublicApi;

use App\Models\Space;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A space of the hotel's catalog. `available` and `estimated_price` appear only when a date and time were asked for.
 *
 * @mixin Space
 */
class PublicSpaceResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $available = $this->resource->getAttribute('available');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'space_type' => $this->spaceType?->name,
            'capacity' => $this->capacity,
            'pricing_type' => $this->pricing_type->value,
            'pricing_type_label' => $this->pricing_type->label(),
            'base_price' => (float) $this->base_price,
            'description' => $this->description,
            $this->mergeWhen($available !== null, fn (): array => [
                'available' => (bool) $available,
                'estimated_price' => (float) $this->resource->getAttribute('estimated_price'),
            ]),
        ];
    }
}
