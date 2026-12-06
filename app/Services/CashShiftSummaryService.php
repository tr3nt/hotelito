<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Models\CashShift;
use App\Models\Payment;
use Illuminate\Support\Carbon;

/**
 * Calculates expected cash, card, and transfer amounts for a cash shift
 * by querying all payments during the shift period.
 */
class CashShiftSummaryService
{
    /**
     * Calculate payment summary for a cash shift.
     * Groups net amounts by payment method (payments minus refunds).
     *
     * @return array{expected_cash: string, expected_card: string, expected_transfer: string}
     */
    public function summary(CashShift $shift, ?Carbon $endTime = null): array
    {
        $startTime = $shift->opened_at;
        $endTime = $endTime ?? $shift->closed_at ?? now();

        // Initialize structure
        $methods = ['cash', 'card', 'transfer', 'other'];
        $result = [];
        foreach ($methods as $method) {
            $result[$method] = ['payment' => 0.0, 'refund' => 0.0];
        }

        // Query payments without global scope and group by method and type
        $payments = Payment::query()
            ->withoutGlobalScopes()
            ->where('hotel_id', $shift->hotel_id)
            ->whereBetween('paid_at', [$startTime, $endTime])
            ->selectRaw('method, type, SUM(CAST(amount AS DECIMAL(10, 2))) as total')
            ->groupBy('method', 'type')
            ->get();

        foreach ($payments as $payment) {
            // Raw DB query returns strings, but Eloquent might cast to enums
            $method = ($payment->method instanceof PaymentMethod) ? $payment->method->value : $payment->method;
            $type = ($payment->type instanceof PaymentType) ? $payment->type->value : $payment->type;
            $amount = (float) $payment->total;

            if (! isset($result[$method])) {
                $result[$method] = ['payment' => 0.0, 'refund' => 0.0];
            }

            if ($type === PaymentType::Payment->value) {
                $result[$method]['payment'] += $amount;
            } elseif ($type === PaymentType::Refund->value) {
                $result[$method]['refund'] += $amount;
            }
        }

        $expectedCash = $result['cash']['payment'] - $result['cash']['refund'];
        $expectedCard = $result['card']['payment'] - $result['card']['refund'];
        $expectedTransfer = $result['transfer']['payment'] - $result['transfer']['refund'];

        return [
            'expected_cash' => (string) round($expectedCash + (float) $shift->opening_cash, 2),
            'expected_card' => (string) round($expectedCard, 2),
            'expected_transfer' => (string) round($expectedTransfer, 2),
        ];
    }
}
