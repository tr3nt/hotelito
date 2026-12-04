<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Space;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Space
 */
class SpaceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'space_type_id' => $this->space_type_id,
            'space_type_name' => $this->whenLoaded('spaceType', fn () => $this->spaceType->name),
            'capacity' => $this->capacity,
            'pricing_type' => $this->pricing_type->value,
            'pricing_type_label' => $this->pricing_type->label(),
            'pricing_unit' => $this->pricing_type->unit(),
            'base_price' => (float) $this->base_price,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'bookings_count' => $this->whenCounted('bookings'),
        ];
    }
}
