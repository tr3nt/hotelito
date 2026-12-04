<?php

declare(strict_types=1);

namespace App\Actions\Spaces;

use App\Models\Space;
use App\Models\SpaceBooking;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateSpaceBookingAction
{
    public function __construct(private CheckSpaceBookingRulesAction $checkRules) {}

    /**
     * Change the details of an event that has not happened or been cancelled, with the same rules as booking it.
     *
     * @param  array<string, mixed>  $data  Validated input of the form.
     *
     * @throws ValidationException When the event is closed, or the new space, hour or number of people do not work.
     */
    public function handle(SpaceBooking $booking, array $data): SpaceBooking
    {
        return DB::transaction(function () use ($booking, $data): SpaceBooking {
            $current = SpaceBooking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! $current->status->isEditable()) {
                throw ValidationException::withMessages(['status' => __('spaces.booking_closed', ['status' => mb_strtolower($current->status->label())])]);
            }

            $space = Space::query()->lockForUpdate()->findOrFail($data['space_id']);
            $data = SpaceBookingTimes::normalize($data);

            $this->checkRules->handle($space, $data, ignoring: $current, requireActiveSpace: $space->id !== $current->space_id);

            $current->update($data);

            return $current;
        });
    }
}
