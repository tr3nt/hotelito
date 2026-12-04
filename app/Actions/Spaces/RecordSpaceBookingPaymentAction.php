<?php

declare(strict_types=1);

namespace App\Actions\Spaces;

use App\Enums\PaymentMethod;
use App\Enums\SpaceBookingStatus;
use App\Models\SpaceBooking;
use App\Models\SpaceBookingPayment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class RecordSpaceBookingPaymentAction
{
    /**
     * Record a deposit or a payment of an event. What is paid and what is owed come from the sum of its payments.
     *
     * The event row is locked inside a transaction, so two people recording at the same time can never charge
     * more than the total.
     *
     * @param  array{method: PaymentMethod|string, amount: int|float|string, paid_at?: CarbonInterface|string|null, notes?: string|null}  $data
     *
     * @throws ValidationException When the event is cancelled or the amount is higher than what is owed.
     */
    public function handle(SpaceBooking $booking, array $data): SpaceBookingPayment
    {
        $userId = Auth::id() ?? throw new LogicException('Recording a payment requires an authenticated user.');

        return DB::transaction(function () use ($booking, $data, $userId): SpaceBookingPayment {
            $current = SpaceBooking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($current->status === SpaceBookingStatus::Cancelled) {
                throw ValidationException::withMessages(['amount' => __('spaces.payment_on_cancelled')]);
            }

            $amount = round((float) $data['amount'], 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => __('payments.amount_must_be_positive')]);
            }

            if ($amount > $current->balance_due) {
                throw ValidationException::withMessages([
                    'amount' => __('spaces.payment_exceeds_balance', ['balance' => '$'.number_format($current->balance_due, 2).' MXN']),
                ]);
            }

            $payment = new SpaceBookingPayment([
                'space_booking_id' => $current->id,
                'method' => $data['method'],
                'amount' => $amount,
                'paid_at' => $this->paidAt($current, $data['paid_at'] ?? null),
                'notes' => $data['notes'] ?? null,
            ]);
            $payment->hotel_id = $current->hotel_id;
            $payment->received_by = $userId;
            $payment->save();

            return $payment->load('receiver');
        });
    }

    /**
     * Dates typed by the user are read in the hotel's time zone and stored in the application's (UTC).
     */
    private function paidAt(SpaceBooking $booking, CarbonInterface|string|null $paidAt): CarbonInterface
    {
        if ($paidAt === null) {
            return now();
        }

        $date = $paidAt instanceof CarbonInterface
            ? $paidAt
            : CarbonImmutable::parse($paidAt, $booking->hotel->timezone);

        return $date->setTimezone(config('app.timezone'));
    }
}
