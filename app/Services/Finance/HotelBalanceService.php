<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\StaffPaymentType;
use App\Models\Expense;
use App\Models\Hotel;
use App\Models\Space;
use App\Models\SpaceBookingPayment;
use App\Models\StaffPayment;
use App\Services\CashSummaryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Money in and out of a hotel for a range of calendar dates (both included, in the hotel's time zone):
 * reservation income, event income, staff payments and operating expenses, with the estimated net profit.
 *
 * Reservation payments are timestamps and are placed in the range with the hotel's time zone; staff payments
 * and expenses are already calendar dates. Every query is limited to the given hotel.
 */
class HotelBalanceService
{
    public function __construct(private CashSummaryService $cashSummary) {}

    /**
     * @return array{
     *     date_from: string,
     *     date_to: string,
     *     income: array{collected: float, refunded: float, net: float},
     *     events: array{visible: bool, collected: float, payments: int, by_method: array<string, float>},
     *     staff: array{total: float, by_type: list<array{type: string, label: string, color: string, amount: float}>},
     *     expenses: array{total: float, by_category: list<array{category: string, label: string, icon: string, color: string, amount: float, percent: float}>},
     *     net_profit: float,
     *     cash_flow: list<array{method: string, label: string, icon: string, color: string, inflow: float, outflow: float, net: float}>
     * }
     */
    public function calculate(Hotel $hotel, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $cash = $this->cashSummary->summary($hotel, $from, $to);
        $events = $this->eventIncome($hotel, $from, $to);

        $staffByType = $this->staffTotals($hotel, $from, $to, 'type');
        $staffByMethod = $this->staffTotals($hotel, $from, $to, 'method');
        $expensesByCategory = $this->expenseTotals($hotel, $from, $to, 'category');
        $expensesByMethod = $this->expenseTotals($hotel, $from, $to, 'method');

        $staffTotal = round(array_sum($staffByType), 2);
        $expensesTotal = round(array_sum($expensesByCategory), 2);

        return [
            'date_from' => $from->toDateString(),
            'date_to' => $to->toDateString(),
            'income' => [
                'collected' => $cash['collected'],
                'refunded' => $cash['refunded'],
                'net' => $cash['net'],
            ],
            'events' => $events,
            'staff' => [
                'total' => $staffTotal,
                'by_type' => $this->staffBreakdown($staffByType),
            ],
            'expenses' => [
                'total' => $expensesTotal,
                'by_category' => $this->expenseBreakdown($expensesByCategory, $expensesTotal),
            ],
            'net_profit' => round($cash['net'] + $events['collected'] - $staffTotal - $expensesTotal, 2),
            'cash_flow' => $this->cashFlow($this->addUp($cash['by_method'], $events['by_method']), $staffByMethod, $expensesByMethod),
        ];
    }

    /**
     * What the events of the hotel collected in the range. It is only shown (`visible`) when the hotel has
     * spaces to rent or has collected something in the period, so a hotel without events never sees the line.
     *
     * @return array{visible: bool, collected: float, payments: int, by_method: array<string, float>}
     */
    private function eventIncome(Hotel $hotel, CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$start, $end] = $this->cashSummary->boundaries($hotel, $from, $to);

        $rows = SpaceBookingPayment::query()
            ->where('hotel_id', $hotel->id)
            ->whereBetween('paid_at', [$start, $end])
            ->toBase()
            ->selectRaw('method, count(*) as payments, sum(amount) as total')
            ->groupBy('method')
            ->get();

        $byMethod = array_fill_keys(array_map(fn (PaymentMethod $method) => $method->value, PaymentMethod::cases()), 0.0);

        foreach ($rows as $row) {
            $byMethod[$row->method] = round((float) $row->total, 2);
        }

        $collected = round(array_sum($byMethod), 2);

        return [
            'visible' => $collected > 0 || Space::query()->where('hotel_id', $hotel->id)->exists(),
            'collected' => $collected,
            'payments' => (int) $rows->sum('payments'),
            'by_method' => $byMethod,
        ];
    }

    /**
     * @param  array<string, float>  $first
     * @param  array<string, float>  $second
     * @return array<string, float>
     */
    private function addUp(array $first, array $second): array
    {
        foreach ($second as $method => $amount) {
            $first[$method] = round(($first[$method] ?? 0.0) + $amount, 2);
        }

        return $first;
    }

    /**
     * @return array<string, float> Sums keyed by the value of `$column`.
     */
    private function staffTotals(Hotel $hotel, CarbonImmutable $from, CarbonImmutable $to, string $column): array
    {
        return $this->sumBy(
            StaffPayment::query()
                ->where('hotel_id', $hotel->id)
                ->whereBetween('paid_at', [$from->toDateString(), $to->toDateString()]),
            $column,
        );
    }

    /**
     * @return array<string, float> Sums keyed by the value of `$column`.
     */
    private function expenseTotals(Hotel $hotel, CarbonImmutable $from, CarbonImmutable $to, string $column): array
    {
        return $this->sumBy(
            Expense::query()
                ->where('hotel_id', $hotel->id)
                ->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()]),
            $column,
        );
    }

    /**
     * @param  Builder<Model>  $query
     * @return array<string, float>
     */
    private function sumBy($query, string $column): array
    {
        return $query
            ->toBase()
            ->selectRaw("{$column} as key_value, sum(amount) as total")
            ->groupBy($column)
            ->pluck('total', 'key_value')
            ->map(fn (mixed $total): float => round((float) $total, 2))
            ->all();
    }

    /**
     * @param  array<string, float>  $totals
     * @return list<array{type: string, label: string, color: string, amount: float}>
     */
    private function staffBreakdown(array $totals): array
    {
        $rows = [];

        foreach (StaffPaymentType::cases() as $type) {
            if (($totals[$type->value] ?? 0.0) > 0) {
                $rows[] = ['type' => $type->value, 'label' => $type->label(), 'color' => $type->color(), 'amount' => $totals[$type->value]];
            }
        }

        return $rows;
    }

    /**
     * Only categories with spending, the biggest first, with their share of the total.
     *
     * @param  array<string, float>  $totals
     * @return list<array{category: string, label: string, icon: string, color: string, amount: float, percent: float}>
     */
    private function expenseBreakdown(array $totals, float $grandTotal): array
    {
        $rows = [];

        foreach (ExpenseCategory::cases() as $category) {
            $amount = $totals[$category->value] ?? 0.0;

            if ($amount > 0) {
                $rows[] = [
                    'category' => $category->value,
                    'label' => $category->label(),
                    'icon' => $category->icon(),
                    'color' => $category->color(),
                    'amount' => $amount,
                    'percent' => $grandTotal > 0 ? round($amount / $grandTotal * 100, 1) : 0.0,
                ];
            }
        }

        usort($rows, fn (array $a, array $b): int => $b['amount'] <=> $a['amount']);

        return $rows;
    }

    /**
     * Per payment method: what came in from reservations (payments minus refunds) and from events against what went out
     * to staff and for operating expenses.
     *
     * @param  array<string, float>  $incomeByMethod
     * @param  array<string, float>  $staffByMethod
     * @param  array<string, float>  $expensesByMethod
     * @return list<array{method: string, label: string, icon: string, color: string, inflow: float, outflow: float, net: float}>
     */
    private function cashFlow(array $incomeByMethod, array $staffByMethod, array $expensesByMethod): array
    {
        return array_map(function (PaymentMethod $method) use ($incomeByMethod, $staffByMethod, $expensesByMethod): array {
            $inflow = round($incomeByMethod[$method->value] ?? 0.0, 2);
            $outflow = round(($staffByMethod[$method->value] ?? 0.0) + ($expensesByMethod[$method->value] ?? 0.0), 2);

            return [
                'method' => $method->value,
                'label' => $method->label(),
                'icon' => $method->icon(),
                'color' => $method->color(),
                'inflow' => $inflow,
                'outflow' => $outflow,
                'net' => round($inflow - $outflow, 2),
            ];
        }, PaymentMethod::cases());
    }
}
