<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Reservations\DeleteReservationChargeAction;
use App\Actions\Reservations\RecordReservationChargeAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreReservationChargeRequest;
use App\Models\Reservation;
use App\Models\ReservationCharge;
use Illuminate\Http\RedirectResponse;

/**
 * Consumptions and extras charged to a reservation's folio. Reservations and charges resolve
 * through the hotel scope, so another hotel's records are a 404.
 */
class ReservationChargeController extends Controller
{
    public function store(StoreReservationChargeRequest $request, Reservation $reservation, RecordReservationChargeAction $recordCharge): RedirectResponse
    {
        $charge = $recordCharge->handle($reservation, $request->user(), $request->validated());

        return back(fallback: route('app.reservations.index'))
            ->with('success', __('reservation-charges.created', [
                'description' => $charge->description,
                'amount' => $this->money($charge),
                'code' => $reservation->code,
            ]));
    }

    public function destroy(Reservation $reservation, ReservationCharge $charge, DeleteReservationChargeAction $deleteCharge): RedirectResponse
    {
        abort_unless($charge->reservation_id === $reservation->id, 404);

        $deleteCharge->handle($charge);

        return back(fallback: route('app.reservations.index'))
            ->with('success', __('reservation-charges.deleted', [
                'description' => $charge->description,
                'amount' => $this->money($charge),
            ]));
    }

    private function money(ReservationCharge $charge): string
    {
        return '$'.number_format((float) $charge->total_amount, 2).' MXN';
    }
}
