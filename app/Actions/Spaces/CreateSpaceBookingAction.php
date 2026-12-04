<?php

declare(strict_types=1);

namespace App\Actions\Spaces;

use App\Enums\SpaceBookingStatus;
use App\Models\Space;
use App\Models\SpaceBooking;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class CreateSpaceBookingAction
{
    public function __construct(private CheckSpaceBookingRulesAction $checkRules) {}

    /**
     * Book a space for an event. It starts as pending.
     *
     * The space row is locked inside a transaction, so two people booking the same hour at the same time
     * cannot both get it.
     *
     * @param  array<string, mixed>  $data  Validated input of the form (`space_id`, `event_date`, `start_time`, `end_time`, ...).
     *
     * @throws ValidationException When the space is not in use, does not hold that many people or is already booked then.
     */
    public function handle(array $data): SpaceBooking
    {
        $userId = Auth::id() ?? throw new LogicException('Booking a space requires an authenticated user.');

        return DB::transaction(function () use ($data, $userId): SpaceBooking {
            $space = Space::query()->lockForUpdate()->findOrFail($data['space_id']);
            $data = SpaceBookingTimes::normalize($data);

            $this->checkRules->handle($space, $data);

            $booking = new SpaceBooking($data);
            $booking->hotel_id = $space->hotel_id;
            $booking->status = SpaceBookingStatus::Pending;
            $booking->created_by = $userId;
            $booking->save();

            return $booking;
        });
    }
}
