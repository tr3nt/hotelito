<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Models\Reservation;
use App\Models\ReservationCharge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordReservationChargeAction
{
    public function __construct(private RecalculateReservationTotalsAction $recalculateTotals) {}

    /**
     * Charge a consumption or extra to a reservation that is still alive and update its totals.
     * The subtotal is calculated here, never taken from the request.
     *
     * @param  array<string, mixed>  $data  Validated input. `charged_at` is optional and only set by trusted code such as seeders.
     *
     * @throws ValidationException When the reservation is cancelled, finished or a no-show.
     */
    public function handle(Reservation $reservation, User $user, array $data): ReservationCharge
    {
        return DB::transaction(function () use ($reservation, $user, $data): ReservationCharge {
            $current = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();

            if (! $current->status->isEditable()) {
                throw ValidationException::withMessages(['reservation' => __('reservation-charges.reservation_closed')]);
            }

            $charge = new ReservationCharge($data);
            $charge->hotel_id = $current->hotel_id;
            $charge->reservation_id = $current->id;
            $charge->user_id = $user->id;
            $charge->charged_at = $data['charged_at'] ?? now();
            $charge->total_amount = round($charge->quantity * (float) $charge->unit_price, 2);
            $charge->save();

            $this->recalculateTotals->handle($current);

            return $charge;
        });
    }
}
