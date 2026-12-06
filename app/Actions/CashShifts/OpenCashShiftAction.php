<?php

declare(strict_types=1);

namespace App\Actions\CashShifts;

use App\Enums\CashShiftStatus;
use App\Models\CashShift;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Opens a new cash shift for a hotel.
 * Validates that only one open shift exists per hotel at any time.
 */
class OpenCashShiftAction
{
    /**
     * @param  array{opening_cash: float}  $data
     *
     * @throws ValidationException
     */
    public function handle(Hotel $hotel, User $user, array $data): CashShift
    {
        // Check if there's already an open shift for this hotel
        $existingOpenShift = CashShift::query()
            ->where('hotel_id', $hotel->id)
            ->where('status', CashShiftStatus::Open->value)
            ->first();

        if ($existingOpenShift !== null) {
            throw ValidationException::withMessages([
                'opening_cash' => __('cash-shifts.error_shift_already_open'),
            ]);
        }

        $shift = new CashShift([
            'opening_cash' => $data['opening_cash'],
        ]);
        $shift->hotel_id = $hotel->id;
        $shift->opened_by = $user->id;
        $shift->opened_at = now();
        $shift->status = CashShiftStatus::Open->value;
        $shift->save();

        return $shift;
    }
}
