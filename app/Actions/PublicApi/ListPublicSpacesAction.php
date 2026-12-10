<?php

declare(strict_types=1);

namespace App\Actions\PublicApi;

use App\Actions\Spaces\CheckSpaceBookingRulesAction;
use App\Actions\Spaces\SpaceBookingTimes;
use App\Models\Hotel;
use App\Models\Space;
use Illuminate\Support\Collection;

/**
 * The active spaces of the hotel for its website, and for a date and time whether each one is free and what it would cost.
 * A space is only "available" or not: nothing about the events that hold it is ever returned.
 */
class ListPublicSpacesAction
{
    public function __construct(private CheckSpaceBookingRulesAction $rules) {}

    /**
     * @return Collection<int, Space> Each space carries `available` and `estimated_price` attributes when a date and time were given.
     */
    public function handle(Hotel $hotel, ?string $eventDate, ?string $startTime, ?string $endTime, ?int $guestsCount): Collection
    {
        $spaces = Space::query()
            ->with('spaceType')
            ->where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->when($guestsCount !== null, fn ($query) => $query->where('capacity', '>=', $guestsCount))
            ->orderBy('name')
            ->get();

        if ($eventDate === null || $startTime === null || $endTime === null) {
            return $spaces;
        }

        $slot = SpaceBookingTimes::normalize([
            'event_date' => $eventDate,
            'start_time' => $startTime,
            'end_time' => $endTime,
        ]);

        return $spaces->each(function (Space $space) use ($slot, $startTime, $endTime): void {
            $space->setAttribute('available', $this->rules->findConflict($space, $slot) === null);
            $space->setAttribute('estimated_price', $space->suggestedTotal($startTime, $endTime));
        });
    }
}
