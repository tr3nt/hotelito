<?php

declare(strict_types=1);

namespace App\Actions\CashShifts;

use App\Enums\CashShiftStatus;
use App\Models\CashShift;
use App\Models\User;
use App\Services\CashShiftSummaryService;

/**
 * Closes an open cash shift.
 * Calculates expected amounts, cash difference, and freezes the shift data.
 */
class CloseCashShiftAction
{
    public function __construct(private CashShiftSummaryService $summaryService) {}

    /**
     * @param  array{counted_cash: float, notes?: string|null}  $data
     */
    public function handle(CashShift $shift, User $user, array $data): CashShift
    {
        // Set the closed_at time first
        $closedAt = now();

        // Calculate expected amounts using the closed_at time
        $summary = $this->summaryService->summary($shift, $closedAt);

        $expectedCash = (float) $summary['expected_cash'];
        $expectedCard = (float) $summary['expected_card'];
        $expectedTransfer = (float) $summary['expected_transfer'];

        $countedCash = (float) $data['counted_cash'];
        $cashDifference = $countedCash - $expectedCash;

        $shift->update([
            'closed_by' => $user->id,
            'closed_at' => $closedAt,
            'expected_cash' => $expectedCash,
            'expected_card' => $expectedCard,
            'expected_transfer' => $expectedTransfer,
            'counted_cash' => $countedCash,
            'cash_difference' => $cashDifference,
            'notes' => $data['notes'] ?? null,
            'status' => CashShiftStatus::Closed->value,
        ]);

        return $shift->refresh();
    }
}
