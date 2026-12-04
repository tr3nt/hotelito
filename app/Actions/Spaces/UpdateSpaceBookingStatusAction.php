<?php

declare(strict_types=1);

namespace App\Actions\Spaces;

use App\Enums\SpaceBookingStatus;
use App\Models\SpaceBooking;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateSpaceBookingStatusAction
{
    /**
     * Move an event along its life: confirm it, complete it or cancel it.
     *
     * @throws ValidationException When the event cannot go from its status to the new one.
     */
    public function handle(SpaceBooking $booking, SpaceBookingStatus $status): SpaceBooking
    {
        return DB::transaction(function () use ($booking, $status): SpaceBooking {
            $current = SpaceBooking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! $current->status->canTransitionTo($status)) {
                throw ValidationException::withMessages([
                    'status' => __('spaces.cannot_change_status', [
                        'from' => mb_strtolower($current->status->label()),
                        'to' => mb_strtolower($status->label()),
                    ]),
                ]);
            }

            $current->status = $status;
            $current->save();

            return $current;
        });
    }
}
