<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Room
 */
class RoomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'room_type_id' => $this->room_type_id,
            'name' => $this->name,
            'floor' => $this->floor,
            'status' => $this->status->value,
            'notes' => $this->notes,
            'is_active' => $this->is_active,
            'room_type' => $this->whenLoaded('roomType', fn () => [
                'id' => $this->roomType->id,
                'name' => $this->roomType->name,
                'base_price' => (float) $this->roomType->base_price,
                'max_guests' => $this->roomType->max_guests,
            ]),
        ];
    }
}
