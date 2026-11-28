<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Operational data only. No guest names, reservations or amounts.
 *
 * @mixin Room
 */
class HousekeepingRoomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'floor' => $this->floor,
            'room_type_name' => $this->roomType?->name,
            'status' => $this->status->value,
            'notes' => $this->notes,
            'has_arrival_today' => (bool) $this->getAttribute('has_arrival_today'),
            'is_occupied' => (bool) $this->getAttribute('is_occupied'),
        ];
    }
}
