<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransitionReservationStatusAction
{
    /**
     * Move a reservation to a new status.
     *
     * - Checked in: records `checked_in_at`.
     * - Checked out: records `checked_out_at` and sends the room to cleaning.
     * - Cancelled or no-show: the reservation stops blocking the room, so the dates become free.
     *
     * @throws ValidationException When the reservation cannot move from its current status to the new one.
     */
    public function handle(Reservation $reservation, ReservationStatus $status): Reservation
    {
        return DB::transaction(function () use ($reservation, $status): Reservation {
            $current = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();

            if (! $current->status->canTransitionTo($status)) {
                throw ValidationException::withMessages([
                    'status' => __('reservations.invalid_transition', [
                        'from' => $current->status->label(),
                        'to' => $status->label(),
                    ]),
                ]);
            }

            $current->status = $status;

            if ($status === ReservationStatus::CheckedIn) {
                $current->checked_in_at = now();
            }

            if ($status === ReservationStatus::CheckedOut) {
                $current->checked_out_at = now();

                $room = $current->room;
                $room->status = RoomStatus::Cleaning;
                $room->save();
            }

            $current->save();

            return $current->load(['room.roomType', 'guest']);
        });
    }
}
