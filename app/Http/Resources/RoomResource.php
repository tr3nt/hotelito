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
            // Occupancy comes from the checked-in reservation, only when it was loaded (rooms list).
            'is_occupied' => $this->when($this->resource->relationLoaded('currentReservation'), fn (): bool => $this->currentReservation !== null),
            'current_stay' => $this->when($this->resource->relationLoaded('currentReservation'), fn (): ?array => $this->currentStay()),
            'room_type' => $this->whenLoaded('roomType', fn () => [
                'id' => $this->roomType->id,
                'name' => $this->roomType->name,
                'base_price' => (float) $this->roomType->base_price,
                'max_guests' => $this->roomType->max_guests,
            ]),
        ];
    }

    /**
     * @return array{reservation_id: int, code: string, guest_name: string|null, check_out_date: string}|null
     */
    private function currentStay(): ?array
    {
        $reservation = $this->currentReservation;

        if ($reservation === null) {
            return null;
        }

        return [
            'reservation_id' => $reservation->id,
            'code' => $reservation->code,
            'guest_name' => $reservation->guest?->full_name,
            'check_out_date' => $reservation->check_out_date->format('d/m/Y'),
        ];
    }
}
