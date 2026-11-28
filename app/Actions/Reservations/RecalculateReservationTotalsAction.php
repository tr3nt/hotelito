<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Models\Reservation;
use App\Models\ReservationCharge;

class RecalculateReservationTotalsAction
{
    /**
     * Keep the money of a reservation consistent:
     * `extras_amount` is the sum of its charges and `total_amount` is `lodging_amount + extras_amount`.
     *
     * Run it whenever the lodging cost or the charges change. `paid_amount` is not touched here.
     */
    public function handle(Reservation $reservation): Reservation
    {
        $extras = (float) ReservationCharge::query()
            ->where('reservation_id', $reservation->id)
            ->sum('total_amount');

        $reservation->extras_amount = round($extras, 2);
        $reservation->total_amount = round((float) $reservation->lodging_amount + $reservation->extras_amount, 2);
        $reservation->save();

        return $reservation;
    }
}
