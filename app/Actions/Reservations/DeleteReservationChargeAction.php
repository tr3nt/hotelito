<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Models\Reservation;
use App\Models\ReservationCharge;
use Illuminate\Support\Facades\DB;

class DeleteReservationChargeAction
{
    public function __construct(private RecalculateReservationTotalsAction $recalculateTotals) {}

    /**
     * Remove a charge and update the totals of its reservation.
     */
    public function handle(ReservationCharge $charge): void
    {
        DB::transaction(function () use ($charge): void {
            $reservation = Reservation::query()->whereKey($charge->reservation_id)->lockForUpdate()->firstOrFail();

            $charge->delete();

            $this->recalculateTotals->handle($reservation);
        });
    }
}
