<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Enums\PaymentType;
use App\Models\Payment;
use App\Models\Reservation;

class RecalculateReservationPaidAmountAction
{
    /**
     * Set `reservations.paid_amount` to the payments minus the refunds of the reservation, never below zero.
     *
     * Run it after every change to the reservation's payments so the cached amount never drifts.
     */
    public function handle(Reservation $reservation): Reservation
    {
        $paid = (float) Payment::query()
            ->where('reservation_id', $reservation->id)
            ->where('type', PaymentType::Payment)
            ->sum('amount');

        $refunded = (float) Payment::query()
            ->where('reservation_id', $reservation->id)
            ->where('type', PaymentType::Refund)
            ->sum('amount');

        $reservation->paid_amount = max(0.0, round($paid - $refunded, 2));
        $reservation->save();

        return $reservation;
    }
}
