<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\RoomStatus;
use App\Models\Reservation;
use App\Models\Room;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Decides whether rooms can be booked for the stay [check_in, check_out).
 *
 * A room has a conflict when another reservation that holds the room (pending, confirmed or
 * checked in) satisfies `check_in_date < $checkOut AND check_out_date > $checkIn`.
 * A check-out and a check-in on the same day do not conflict.
 */
class CheckRoomAvailabilityAction
{
    /**
     * @param  int|null  $ignoreReservationId  The reservation being edited, so it never conflicts with itself.
     */
    public function handle(Room $room, CarbonInterface $checkIn, CarbonInterface $checkOut, ?int $ignoreReservationId = null): bool
    {
        if (! $this->isBookable($room)) {
            return false;
        }

        return ! Reservation::query()
            ->where('room_id', $room->id)
            ->blockingAvailability()
            ->overlapping($checkIn, $checkOut)
            ->when($ignoreReservationId !== null, fn (Builder $query) => $query->whereKeyNot($ignoreReservationId))
            ->exists();
    }

    /**
     * Inactive and out-of-service rooms can never be booked.
     */
    public function isBookable(Room $room): bool
    {
        return $room->is_active && $room->status !== RoomStatus::OutOfService;
    }

    /**
     * Every bookable room of the hotel that is free for the whole stay.
     *
     * @return Collection<int, Room>
     */
    public function availableRooms(CarbonInterface $checkIn, CarbonInterface $checkOut, ?int $ignoreReservationId = null): Collection
    {
        return Room::query()
            ->with('roomType')
            ->where('is_active', true)
            ->where('status', '!=', RoomStatus::OutOfService)
            ->whereDoesntHave('reservations', function (Builder $query) use ($checkIn, $checkOut, $ignoreReservationId): void {
                $query->blockingAvailability()
                    ->overlapping($checkIn, $checkOut)
                    ->when($ignoreReservationId !== null, fn (Builder $query) => $query->whereKeyNot($ignoreReservationId));
            })
            ->orderBy('name')
            ->get();
    }
}
