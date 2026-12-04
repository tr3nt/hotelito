<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Spaces\RecordSpaceBookingPaymentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreSpaceBookingPaymentRequest;
use App\Models\SpaceBooking;
use Illuminate\Http\RedirectResponse;

/**
 * Deposits and payments of an event. Anyone at the front desk records them.
 */
class SpaceBookingPaymentController extends Controller
{
    public function store(StoreSpaceBookingPaymentRequest $request, SpaceBooking $spaceBooking, RecordSpaceBookingPaymentAction $recordPayment): RedirectResponse
    {
        $payment = $recordPayment->handle($spaceBooking, $request->validated());

        return back(fallback: route('app.space-bookings.index'))
            ->with('success', __('spaces.payment_recorded', [
                'amount' => '$'.number_format((float) $payment->amount, 2).' MXN',
                'name' => $spaceBooking->event_name,
            ]));
    }
}
