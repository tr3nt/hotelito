<?php

declare(strict_types=1);

namespace App\Actions\PublicApi;

use App\Actions\Reservations\CheckRoomAvailabilityAction;
use App\Models\Hotel;
use App\Models\Room;
use App\Services\Pricing\RoomPricingService;
use Carbon\CarbonImmutable;

/**
 * The room types of the hotel that still have a free room for the whole stay, with the exact price night by night.
 * Only counts are returned: never which rooms, and never who is staying in them.
 */
class ListAvailableRoomTypesAction
{
    public function __construct(
        private CheckRoomAvailabilityAction $availability,
        private RoomPricingService $pricing,
    ) {}

    /**
     * @return list<array{room_type_id: int, name: string, description: string|null, max_occupancy: int, available_rooms: int, nights: int, nightly_breakdown: list<array{date: string, rate: float, season_name: string|null}>, total_amount: float}>
     */
    public function handle(Hotel $hotel, CarbonImmutable $checkIn, CarbonImmutable $checkOut, ?int $guests): array
    {
        return $this->availability->availableRooms($checkIn, $checkOut)
            ->filter(fn (Room $room): bool => (int) $room->hotel_id === $hotel->id
                && $room->roomType !== null
                && $room->roomType->is_active
                && ($guests === null || $room->roomType->max_guests >= $guests))
            ->groupBy('room_type_id')
            ->map(function ($rooms) use ($checkIn, $checkOut): array {
                $roomType = $rooms->first()->roomType;
                $price = $this->pricing->calculate($roomType, $checkIn, $checkOut);

                return [
                    'room_type_id' => $roomType->id,
                    'name' => $roomType->name,
                    'description' => $roomType->description,
                    'max_occupancy' => $roomType->max_guests,
                    'available_rooms' => $rooms->count(),
                    'nights' => $price->nights,
                    'nightly_breakdown' => $price->breakdown,
                    'total_amount' => $price->totalAmount,
                ];
            })
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
