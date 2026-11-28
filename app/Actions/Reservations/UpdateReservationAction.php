<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\Pricing\RoomPricingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateReservationAction
{
    public function __construct(
        private CheckRoomAvailabilityAction $availability,
        private RoomPricingService $pricing,
        private RecalculateReservationTotalsAction $recalculateTotals,
    ) {}

    /**
     * Update a reservation, recalculating nights and total.
     *
     * Pricing: a `nightly_rate` in `$data` is a manual override (every night at that rate). Without it, a change of
     * room or dates is priced again with RoomPricingService (seasonal rates included); if neither changed, the
     * stored lodging stays as it was, so editing notes never reprices a reservation. Extras charged to the
     * room are always kept and added to the lodging.
     *
     * Availability is checked again, ignoring the reservation itself, whenever the room or the dates change.
     * The paid amount is not edited here: it is the sum of the reservation's payments.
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

            if (($data['nightly_rate'] ?? null) !== null) {
                $nightlyRate = (float) $data['nightly_rate'];
                $lodgingAmount = round($nights * $nightlyRate, 2);
            } elseif ($roomChanged || $datesChanged) {
                $price = $this->pricing->calculate($room->roomType, $checkIn, $checkOut);
                $nightlyRate = $price->averageNightlyRate;
                $lodgingAmount = $price->totalAmount;
            } else {
                $nightlyRate = (float) $current->nightly_rate;
                $lodgingAmount = (float) $current->lodging_amount;
            }

            $current->fill([
                ...$data,
                'check_in_date' => $checkIn->toDateString(),
                'check_out_date' => $checkOut->toDateString(),
                'nightly_rate' => $nightlyRate,
            ]);
            $current->nights = $nights;
            $current->lodging_amount = $lodgingAmount;
            $current->save();
            // The extras charged to the room stay: the total is the new lodging plus them.
            $this->recalculateTotals->handle($current);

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
