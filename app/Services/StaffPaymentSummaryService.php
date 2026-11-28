<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\StaffPaymentType;
use App\Models\StaffPayment;
use Carbon\CarbonImmutable;

/**
 * Totals of what the hotel paid to its staff in a range of dates.
 * Queries run through the tenant global scope, so they only see the hotel of the authenticated user.
 */
class StaffPaymentSummaryService
{
    /**
     * Totals in MXN for the days from `$from` to `$to` (both included), optionally for one employee.
     *
     * @return array{total: float, salaries: float, tips_and_bonuses: float, advances: float, by_type: array<string, float>}
     */
    public function summary(CarbonImmutable $from, CarbonImmutable $to, ?int $employeeId = null): array
    {
        $totals = StaffPayment::query()
            ->whereBetween('paid_at', [$from->toDateString(), $to->toDateString()])
            ->when($employeeId !== null, fn ($query) => $query->where('employee_id', $employeeId))
            ->toBase()
            ->selectRaw('type, sum(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $byType = [];

        foreach (StaffPaymentType::cases() as $type) {
            $byType[$type->value] = round((float) $totals->get($type->value, 0), 2);
        }

        return [
            'total' => round(array_sum($byType), 2),
            'salaries' => $byType[StaffPaymentType::Salary->value],
            'tips_and_bonuses' => round($byType[StaffPaymentType::Tip->value] + $byType[StaffPaymentType::Bonus->value], 2),
            'advances' => $byType[StaffPaymentType::Advance->value],
            'by_type' => $byType,
        ];
    }
}
