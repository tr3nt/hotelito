<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Payments\RecordPaymentAction;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ReservationStatus;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\Pricing\RoomPricingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateReservationAction
{
    public function __construct(
        private CheckRoomAvailabilityAction $availability,
        private RecordPaymentAction $recordPayment,
        private RoomPricingService $pricing,
        private RecalculateReservationTotalsAction $recalculateTotals,
    ) {}

    /**
     * Create a reservation, calculating nights, lodging cost, total and the hotel's next code.
     *
     * The room row is locked inside a transaction and availability is checked again, so two
     * concurrent requests can never book the same room for overlapping dates.
     *
     * The price comes from RoomPricingService (seasonal rates included, night by night): the total is the exact
     * sum of the nights and `nightly_rate` their average. A `nightly_rate` in `$data` is a manual override
     * from the front desk and prices every night at that rate.
     *
     * A deposit sent as `paid_amount` is recorded as a payment (`payment_method`, cash by default), so the cash
     * register balances from the first peso.
     *
     * @param  array<string, mixed>  $data  Validated input. `status` is optional and only set by trusted code such as seeders.
     *
     * @throws ValidationException When the room is not available for the dates or the amounts are inconsistent.
     */
    public function handle(array $data): Reservation
    {
        return DB::transaction(function () use ($data): Reservation {
            $room = Room::query()->whereKey($data['room_id'])->lockForUpdate()->firstOrFail();
            Guest::query()->where('hotel_id', $room->hotel_id)->findOrFail($data['guest_id']);

            $checkIn = CarbonImmutable::parse($data['check_in_date'])->startOfDay();
            $checkOut = CarbonImmutable::parse($data['check_out_date'])->startOfDay();

            $this->ensureRoomIsAvailable($room, $checkIn, $checkOut);

            $nights = (int) $checkIn->diffInDays($checkOut);
            if (($data['nightly_rate'] ?? null) !== null) {
                $nightlyRate = (float) $data['nightly_rate'];
                $lodgingAmount = round($nights * $nightlyRate, 2);
            } else {
                $price = $this->pricing->calculate($room->roomType, $checkIn, $checkOut);
                $nightlyRate = $price->averageNightlyRate;
                $lodgingAmount = $price->totalAmount;
            }
            $paidAmount = (float) ($data['paid_amount'] ?? 0);

            if ($paidAmount > $lodgingAmount) {
                throw ValidationException::withMessages(['paid_amount' => __('reservations.paid_exceeds_total')]);
            }

            // Serializes code generation for the hotel so two reservations never get the same code.
            Hotel::query()->whereKey($room->hotel_id)->lockForUpdate()->firstOrFail();

            $reservation = new Reservation([
                ...$data,
                'check_in_date' => $checkIn->toDateString(),
                'check_out_date' => $checkOut->toDateString(),
                'nightly_rate' => $nightlyRate,
                'status' => $data['status'] ?? ReservationStatus::Confirmed,
            ]);
            $reservation->hotel_id = $room->hotel_id;
            $reservation->code = $this->nextCode($room->hotel_id);
            $reservation->nights = $nights;
            $reservation->lodging_amount = $lodgingAmount;
            // Starts as the lodging alone (the column has no default); the recalculation below keeps it consistent.
            $reservation->total_amount = $lodgingAmount;
            $reservation->paid_amount = 0;
            $reservation->save();
            // A new reservation has no extras yet: this sets `extras_amount` to 0 and `total_amount` to the lodging.
            $this->recalculateTotals->handle($reservation);

            if ($paidAmount > 0) {
                $this->recordPayment->handle($reservation, [
                    'type' => PaymentType::Payment,
                    'method' => $data['payment_method'] ?? PaymentMethod::Cash,
                    'amount' => $paidAmount,
                    'notes' => __('payments.initial_deposit'),
                ]);
                $reservation->refresh();
            }

            return $reservation->load(['room.roomType', 'guest']);
        });
    }

    private function ensureRoomIsAvailable(Room $room, CarbonImmutable $checkIn, CarbonImmutable $checkOut): void
    {
        if (! $this->availability->isBookable($room)) {
            throw ValidationException::withMessages(['room_id' => __('reservations.room_not_bookable')]);
        }

        if (! $this->availability->handle($room, $checkIn, $checkOut)) {
            throw ValidationException::withMessages(['room_id' => __('reservations.room_unavailable')]);
        }
    }

    /**
     * Next consecutive code of the hotel, e.g. RES-0001, RES-0002.
     */
    private function nextCode(int $hotelId): string
    {
        $lastCode = Reservation::query()
            ->where('hotel_id', $hotelId)
            ->orderByDesc('id')
            ->value('code');

        $lastNumber = $lastCode === null ? 0 : (int) substr((string) $lastCode, 4);

        return sprintf('RES-%04d', $lastNumber + 1);
    }
}
