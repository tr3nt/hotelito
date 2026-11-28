<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Models\Payment;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class RecordPaymentAction
{
    public function __construct(private RecalculateReservationPaidAmountAction $recalculatePaidAmount) {}

    /**
     * Record a payment or a refund of a reservation and keep its paid amount in sync.
     *
     * The reservation row is locked inside a transaction, so two simultaneous refunds can never
     * return more money than was paid.
     *
     * @param  array{type: PaymentType|string, method: PaymentMethod|string, amount: int|float|string, reference?: string|null, paid_at?: CarbonInterface|string|null, notes?: string|null}  $data
     *
     * @throws ValidationException When the amount is not positive or a refund exceeds what was paid.
     */
    public function handle(Reservation $reservation, array $data): Payment
    {
        $userId = Auth::id() ?? throw new LogicException('Recording a payment requires an authenticated user.');

        return DB::transaction(function () use ($reservation, $data, $userId): Payment {
            $current = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();

            $type = PaymentType::from($data['type'] instanceof PaymentType ? $data['type']->value : $data['type']);
            $amount = round((float) $data['amount'], 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => __('payments.amount_must_be_positive')]);
            }

            if ($type === PaymentType::Refund && $amount > (float) $current->paid_amount) {
                throw ValidationException::withMessages([
                    'amount' => __('payments.refund_exceeds_paid', [
                        'paid' => '$'.number_format((float) $current->paid_amount, 2).' MXN',
                    ]),
                ]);
            }

            $payment = new Payment([
                'reservation_id' => $current->id,
                'type' => $type,
                'method' => $data['method'],
                'amount' => $amount,
                'reference' => $data['reference'] ?? null,
                'paid_at' => $this->paidAt($current, $data['paid_at'] ?? null),
                'notes' => $data['notes'] ?? null,
            ]);
            $payment->hotel_id = $current->hotel_id;
            $payment->user_id = $userId;
            $payment->save();

            $this->recalculatePaidAmount->handle($current);

            return $payment->load(['reservation', 'user']);
        });
    }

    /**
     * Dates typed by the user are read in the hotel's time zone and stored in the application's (UTC).
     */
    private function paidAt(Reservation $reservation, CarbonInterface|string|null $paidAt): CarbonInterface
    {
        if ($paidAt === null) {
            return now();
        }

        $date = $paidAt instanceof CarbonInterface
            ? $paidAt
            : CarbonImmutable::parse($paidAt, $reservation->hotel->timezone);

        return $date->setTimezone(config('app.timezone'));
    }
}
