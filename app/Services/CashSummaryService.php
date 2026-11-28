<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Models\Hotel;
use App\Models\Payment;
use Carbon\CarbonImmutable;

/**
 * Cash-register cut: money collected, refunded and left in the register for a range of dates.
 * Queries run through the tenant global scope, so they only see the hotel of the authenticated user.
 */
class CashSummaryService
{
    /**
     * Net amounts per method and in total for the days from `$from` to `$to` (both included),
     * counted in the hotel's time zone.
     *
     * @return array{collected: float, refunded: float, net: float, by_method: array<string, float>}
     */
    public function summary(Hotel $hotel, CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$start, $end] = $this->boundaries($hotel, $from, $to);

        $rows = Payment::query()
            ->whereBetween('paid_at', [$start, $end])
            ->toBase()
            ->selectRaw('method, type, sum(amount) as total')
            ->groupBy('method', 'type')
            ->get();

        $byMethod = array_fill_keys(array_map(fn (PaymentMethod $method) => $method->value, PaymentMethod::cases()), 0.0);
        $collected = 0.0;
        $refunded = 0.0;

        foreach ($rows as $row) {
            $total = (float) $row->total;

            if ($row->type === PaymentType::Payment->value) {
                $collected += $total;
                $byMethod[$row->method] += $total;
            } else {
                $refunded += $total;
                $byMethod[$row->method] -= $total;
            }
        }

        return [
            'collected' => round($collected, 2),
            'refunded' => round($refunded, 2),
            'net' => round($collected - $refunded, 2),
            'by_method' => array_map(fn (float $amount) => round($amount, 2), $byMethod),
        ];
    }

    /**
     * Start and end of the date range as moments in the application's time zone (UTC),
     * which is how `paid_at` is stored.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function boundaries(Hotel $hotel, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $timezone = config('app.timezone');

        return [
            CarbonImmutable::parse($from->toDateString(), $hotel->timezone)->startOfDay()->setTimezone($timezone),
            CarbonImmutable::parse($to->toDateString(), $hotel->timezone)->endOfDay()->setTimezone($timezone),
        ];
    }
}
