<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Room;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateReservationAction
{
    public function __construct(private CheckRoomAvailabilityAction $availability) {}

    /**
     * Update a reservation, recalculating nights and total.
     *
     * Availability is checked again, ignoring the reservation itself, whenever the room or the dates change.
     *
     * @param  array<string, mixed>  $data  Validated input.
     *
     * @throws ValidationException When the reservation is closed, the room is not available or the amounts are inconsistent.
     */
    public function handle(Reservation $reservation, array $data): Reservation
    {
        return DB::transaction(function () use ($reservation, $data): Reservation {
            $room = Room::query()->whereKey($data['room_id'])->lockForUpdate()->firstOrFail();
            Guest::query()->where('hotel_id', $room->hotel_id)->findOrFail($data['guest_id']);

            $current = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();

            if (! $current->status->isEditable()) {
                throw ValidationException::withMessages(['status' => __('reservations.reservation_closed')]);
            }

            $checkIn = CarbonImmutable::parse($data['check_in_date'])->startOfDay();
            $checkOut = CarbonImmutable::parse($data['check_out_date'])->startOfDay();

            $roomChanged = $current->room_id !== $room->id;
            $datesChanged = ! $current->check_in_date->isSameDay($checkIn) || ! $current->check_out_date->isSameDay($checkOut);

            if ($roomChanged || $datesChanged) {
                $this->ensureRoomIsAvailable($room, $checkIn, $checkOut, $current->id);
            }

            $nights = (int) $checkIn->diffInDays($checkOut);
            $nightlyRate = (float) ($data['nightly_rate'] ?? ($roomChanged ? $room->roomType->base_price : $current->nightly_rate));
            $totalAmount = round($nights * $nightlyRate, 2);
            $paidAmount = (float) ($data['paid_amount'] ?? 0);

            if ($paidAmount > $totalAmount) {
                throw ValidationException::withMessages(['paid_amount' => __('reservations.paid_exceeds_total')]);
            }

            $current->fill([
                ...$data,
                'check_in_date' => $checkIn->toDateString(),
                'check_out_date' => $checkOut->toDateString(),
                'nightly_rate' => $nightlyRate,
                'paid_amount' => $paidAmount,
            ]);
            $current->nights = $nights;
            $current->total_amount = $totalAmount;
            $current->save();

            return $current->load(['room.roomType', 'guest']);
        });
    }

    private function ensureRoomIsAvailable(Room $room, CarbonImmutable $checkIn, CarbonImmutable $checkOut, int $reservationId): void
    {
        if (! $this->availability->isBookable($room)) {
            throw ValidationException::withMessages(['room_id' => __('reservations.room_not_bookable')]);
        }

        if (! $this->availability->handle($room, $checkIn, $checkOut, $reservationId)) {
            throw ValidationException::withMessages(['room_id' => __('reservations.room_unavailable')]);
        }
    }
}
