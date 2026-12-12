<?php

declare(strict_types=1);

namespace App\Actions\PublicApi;

use App\Actions\Spaces\CheckSpaceBookingRulesAction;
use App\Actions\Spaces\SpaceBookingTimes;
use App\Enums\BookingSource;
use App\Enums\SpaceBookingStatus;
use App\Enums\UserRole;
use App\Models\Hotel;
use App\Models\Space;
use App\Models\SpaceBooking;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An event request made from the hotel's website. It always starts as pending ("Por aprobar") and its total is
 * calculated here from the space's price. A busy time slot gets a generic answer that shows nothing about the
 * event that holds it.
 */
class CreatePublicSpaceBookingAction
{
    public function __construct(
        private CheckSpaceBookingRulesAction $rules,
        private ResolvePublicGuestAction $resolveGuest,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Validated input (`space_id`, `event_name`, `event_date`, `start_time`, `end_time`, `client_*`, `guests_count`, `notes`).
     *
     * @throws ValidationException When the space is unknown, too small or already booked for that time.
     */
    public function handle(Hotel $hotel, array $data): SpaceBooking
    {
        return DB::transaction(function () use ($hotel, $data): SpaceBooking {
            // Locked so two requests for the same hour cannot both get the space.
            $space = Space::query()
                ->where('hotel_id', $hotel->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->find($data['space_id'])
                ?? throw ValidationException::withMessages(['space_id' => __('public-api.space_not_found')]);

            $guestsCount = $data['guests_count'] ?? null;

            if ($guestsCount !== null && (int) $guestsCount > $space->capacity) {
                throw ValidationException::withMessages([
                    'guests_count' => __('public-api.space_over_capacity', ['capacity' => $space->capacity]),
                ]);
            }

            $slot = SpaceBookingTimes::normalize($data);

            if ($this->rules->findConflict($space, $slot) !== null) {
                throw ValidationException::withMessages(['start_time' => __('public-api.space_unavailable')]);
            }

            $guest = $this->resolveGuest->handle($hotel, $data['client_name'], $data['client_phone'], $data['client_email'] ?? null);

            $booking = new SpaceBooking([
                'space_id' => $space->id,
                'guest_id' => $guest->id,
                'client_name' => $data['client_name'],
                'client_phone' => $data['client_phone'],
                'client_email' => $data['client_email'] ?? null,
                'event_name' => $data['event_name'],
                'event_date' => $slot['event_date'],
                'start_time' => $slot['start_time'],
                'end_time' => $slot['end_time'],
                'guests_count' => $guestsCount,
                // The client never sets the price.
                'total_amount' => $space->suggestedTotal($slot['start_time'], $slot['end_time']),
                'origin' => BookingSource::PublicApi,
                'notes' => trim(__('public-api.website_note')."\n".trim((string) ($data['notes'] ?? ''))),
            ]);
            $booking->hotel_id = $hotel->id;
            $booking->status = SpaceBookingStatus::Pending;
            $booking->created_by = $this->responsibleUser($hotel)->id;
            $booking->save();

            return $booking->load('space');
        });
    }

    /**
     * Events need a user who "created" them and a website visitor has none: it is filed under the hotel's owner,
     * who also reviews it.
     */
    private function responsibleUser(Hotel $hotel): User
    {
        return User::query()
            ->where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->orderByRaw('role = ? desc', [UserRole::Owner->value])
            ->orderBy('id')
            ->first()
            ?? abort(503, __('public-api.unavailable'));
    }
}
