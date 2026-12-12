<?php

declare(strict_types=1);

namespace App\Actions\PublicApi;

use App\Actions\Reservations\CheckRoomAvailabilityAction;
use App\Actions\Reservations\CreateReservationAction;
use App\Enums\BookingSource;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A request for a room made from the hotel's website. It always starts as a pending reservation, and the price
 * is always calculated here from the seasonal rates: nothing the client sends can change it.
 */
class CreatePublicReservationAction
{
    public function __construct(
        private CheckRoomAvailabilityAction $availability,
        private CreateReservationAction $createReservation,
        private ResolvePublicGuestAction $resolveGuest,
    ) {}

    /**
     * @param  array{room_type_id: int, check_in: string, check_out: string, guests_count: int, guest_name: string, guest_phone: string, guest_email?: string|null, notes?: string|null}  $data  Validated input.
     *
     * @throws ValidationException When the room type is unknown, too small or has no free room for those dates.
     */
    public function handle(Hotel $hotel, array $data): Reservation
    {
        $roomType = RoomType::query()
            ->where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->find($data['room_type_id'])
            ?? throw ValidationException::withMessages(['room_type_id' => __('public-api.room_type_not_found')]);

        if ($data['guests_count'] > $roomType->max_guests) {
            throw ValidationException::withMessages([
                'guests_count' => __('public-api.room_over_capacity', ['max' => $roomType->max_guests]),
            ]);
        }

        $checkIn = CarbonImmutable::parse($data['check_in'])->startOfDay();
        $checkOut = CarbonImmutable::parse($data['check_out'])->startOfDay();

        $candidates = $this->availability->availableRooms($checkIn, $checkOut)
            ->filter(fn (Room $room): bool => (int) $room->hotel_id === $hotel->id && (int) $room->room_type_id === $roomType->id);

        // Another request can take a room between the search and the booking; the action locks and re-checks
        // each room, so the next free one is tried instead of failing.
        foreach ($candidates as $room) {
            try {
                return DB::transaction(fn (): Reservation => $this->book($hotel, $room, $checkIn, $checkOut, $data));
            } catch (ValidationException $exception) {
                if (! array_key_exists('room_id', $exception->errors())) {
                    throw $exception;
                }
            }
        }

        throw ValidationException::withMessages(['room_type_id' => __('public-api.rooms_unavailable')]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function book(Hotel $hotel, Room $room, CarbonImmutable $checkIn, CarbonImmutable $checkOut, array $data): Reservation
    {
        $guest = $this->resolveGuest->handle($hotel, $data['guest_name'], $data['guest_phone'], $data['guest_email'] ?? null);

        return $this->createReservation->handle([
            'room_id' => $room->id,
            'guest_id' => $guest->id,
            'check_in_date' => $checkIn->toDateString(),
            'check_out_date' => $checkOut->toDateString(),
            'adults' => $data['guests_count'],
            'children' => 0,
            'source' => ReservationSource::Direct,
            'origin' => BookingSource::PublicApi,
            'status' => ReservationStatus::Pending,
            'notes' => trim(__('public-api.website_note')."\n".trim((string) ($data['notes'] ?? ''))),
        ]);
    }
}
