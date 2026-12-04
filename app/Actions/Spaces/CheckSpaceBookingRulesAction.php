<?php

declare(strict_types=1);

namespace App\Actions\Spaces;

use App\Models\Space;
use App\Models\SpaceBooking;
use Illuminate\Validation\ValidationException;

/**
 * The rules an event must follow before it is saved: the space is in use, it holds that many people and nothing
 * else is booked in it at the same time. Used by the actions that create and edit events.
 */
class CheckSpaceBookingRulesAction
{
    /**
     * Two events overlap when one starts before the other ends and ends after the other starts, so an event
     * that starts exactly when another one ends is fine. Cancelled events do not hold the space.
     *
     * @param  array{event_date: string, start_time: string, end_time: string, guests_count?: int|string|null}  $data  Times as `H:i:s`.
     * @param  bool  $requireActiveSpace  False when an event keeps the space it already had, even if it was deactivated later.
     *
     * @throws ValidationException
     */
    public function handle(Space $space, array $data, ?SpaceBooking $ignoring = null, bool $requireActiveSpace = true): void
    {
        if ($requireActiveSpace && ! $space->is_active) {
            throw ValidationException::withMessages(['space_id' => __('spaces.space_inactive', ['name' => $space->name])]);
        }

        $guests = $data['guests_count'] ?? null;

        if ($guests !== null && (int) $guests > $space->capacity) {
            throw ValidationException::withMessages([
                'guests_count' => __('spaces.over_capacity', ['name' => $space->name, 'capacity' => $space->capacity]),
            ]);
        }

        $conflict = SpaceBooking::query()
            ->where('hotel_id', $space->hotel_id)
            ->where('space_id', $space->id)
            ->whereDate('event_date', $data['event_date'])
            ->where('status', '!=', 'cancelled')
            ->where('start_time', '<', $data['end_time'])
            ->where('end_time', '>', $data['start_time'])
            ->when($ignoring !== null, fn ($query) => $query->whereKeyNot($ignoring->id))
            ->orderBy('start_time')
            ->first();

        if ($conflict !== null) {
            throw ValidationException::withMessages([
                'start_time' => __('spaces.overlap', [
                    'name' => $space->name,
                    'from' => substr($conflict->start_time, 0, 5),
                    'to' => substr($conflict->end_time, 0, 5),
                    'event' => $conflict->event_name,
                ]),
            ]);
        }
    }
}
