<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Models\Payment;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;

class DeletePaymentAction
{
    public function __construct(private RecalculateReservationPaidAmountAction $recalculatePaidAmount) {}

    /**
     * Delete a movement captured by mistake and recalculate the paid amount of its reservation.
     */
    public function handle(Payment $payment): Reservation
    {
        return DB::transaction(function () use ($payment): Reservation {
            $reservation = Reservation::query()->whereKey($payment->reservation_id)->lockForUpdate()->firstOrFail();

            $payment->delete();

            return $this->recalculatePaidAmount->handle($reservation);
        });
    }
}
