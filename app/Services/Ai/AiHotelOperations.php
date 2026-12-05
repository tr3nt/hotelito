<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\SupplyStatus;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\Supply;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

/**
 * Read-only views of the hotel's daily operation for the internal AI assistant.
 *
 * Every query filters by the `hotel_id` it is given instead of relying on the signed-in user, so the
 * results are the same without a session and a conversation can never read another hotel's data.
 */
class AiHotelOperations
{
    public const ROOM_FILTERS = ['all', 'available_today', 'occupied', 'cleaning', 'maintenance'];

    public const SUPPLY_STATUS_FILTERS = ['all', 'low_or_out', 'sufficient', 'low', 'out_of_stock'];

    private const MAX_ROOMS = 100;

    private const MAX_GUESTS = 10;

    private const RECENT_RESERVATIONS = 3;

    private const MAX_SUPPLIES = 100;

    /**
     * The active rooms with their physical state and who is in them today.
     *
     * `occupancy` is `occupied` (a reservation is checked in), `reserved` (a pending or confirmed
     * reservation holds the room tonight) or `free`.
     *
     * @return array<string, mixed>
     */
    public function roomsStatus(Hotel $hotel, string $filter = 'all'): array
    {
        $today = $hotel->today();

        $rooms = Room::query()
            ->with('roomType')
            ->where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->limit(self::MAX_ROOMS)
            ->get();

        // Several checked-in reservations on one room (an overdue check-out): the latest check-in wins.
        $stays = Reservation::query()
            ->with('guest')
            ->where('hotel_id', $hotel->id)
            ->where('status', ReservationStatus::CheckedIn)
            ->orderBy('check_in_date')
            ->orderBy('id')
            ->get()
            ->keyBy('room_id');

        $bookings = Reservation::query()
            ->with('guest')
            ->where('hotel_id', $hotel->id)
            ->whereIn('status', [ReservationStatus::Pending, ReservationStatus::Confirmed])
            ->overlapping($today, $today->addDay())
            ->orderBy('id')
            ->get()
            ->keyBy('room_id');

        $rows = $rooms->map(function (Room $room) use ($stays, $bookings): array {
            $stay = $stays->get($room->id);
            $booking = $stay === null ? $bookings->get($room->id) : null;
            $reservation = $stay ?? $booking;

            return [
                'room_id' => $room->id,
                'room_name' => $room->name,
                'room_type' => $room->roomType->name,
                'physical_status' => $room->status->value,
                'physical_status_label' => $room->status->label(),
                'occupancy' => $stay !== null ? 'occupied' : ($booking !== null ? 'reserved' : 'free'),
                ...($reservation === null ? [] : [
                    'guest_name' => $reservation->guest?->full_name,
                    'reservation_code' => $reservation->code,
                    'check_in_date' => $reservation->check_in_date->format('d/m/Y'),
                    'check_out_date' => $reservation->check_out_date->format('d/m/Y'),
                ]),
            ];
        });

        $matching = $rows->filter(fn (array $row): bool => match ($filter) {
            'occupied' => $row['occupancy'] === 'occupied',
            'available_today' => $row['occupancy'] === 'free' && $row['physical_status'] !== RoomStatus::OutOfService->value,
            'cleaning' => $row['physical_status'] === RoomStatus::Cleaning->value,
            'maintenance' => $row['physical_status'] === RoomStatus::Maintenance->value,
            default => true,
        })->values();

        return [
            'ok' => true,
            'date' => $today->format('d/m/Y'),
            'filter' => $filter,
            'active_rooms' => $rows->count(),
            'counts' => [
                'occupied' => $rows->where('occupancy', 'occupied')->count(),
                'reserved_today' => $rows->where('occupancy', 'reserved')->count(),
                'free' => $rows->where('occupancy', 'free')->count(),
            ],
            'rooms' => $matching->all(),
            ...($matching->isEmpty() ? ['message' => __($rows->isEmpty() ? 'ai.tool.no_active_rooms' : 'ai.tool.no_rooms_match')] : []),
        ];
    }

    /**
     * Guests of the hotel matching a name, last name, phone or email, with their latest reservations.
     *
     * @return array<string, mixed>
     */
    public function searchGuests(Hotel $hotel, string $query): array
    {
        $found = Guest::query()
            ->where('hotel_id', $hotel->id)
            ->search($query)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(self::MAX_GUESTS + 1)
            ->get();

        $guests = $found->take(self::MAX_GUESTS);

        $reservations = $guests->isEmpty() ? collect() : Reservation::query()
            ->with('room')
            ->where('hotel_id', $hotel->id)
            ->whereIn('guest_id', $guests->modelKeys())
            ->orderByDesc('check_in_date')
            ->orderByDesc('id')
            ->get()
            ->groupBy('guest_id');

        return [
            'ok' => true,
            'count' => $guests->count(),
            'guests' => $guests->map(fn (Guest $guest): array => [
                'name' => $guest->full_name,
                'phone' => $guest->phone,
                'email' => $guest->email,
                'is_vip' => $guest->is_vip,
                'notes' => $guest->notes,
                'recent_reservations' => $this->recentReservations($hotel, $reservations->get($guest->id, collect())),
            ])->values()->all(),
            ...($found->count() > self::MAX_GUESTS ? ['message' => __('ai.tool.too_many_guests', ['max' => self::MAX_GUESTS])] : []),
            ...($guests->isEmpty() ? ['message' => __('ai.tool.no_guests_found')] : []),
        ];
    }

    /**
     * The active supplies, the ones that need restocking first.
     *
     * @return array<string, mixed>
     */
    public function supplies(Hotel $hotel, string $status = 'all', ?string $category = null): array
    {
        $supplies = Supply::query()
            ->where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->when($status === 'low_or_out', fn ($query) => $query->whereIn('status', SupplyStatus::restockStatuses()))
            ->when(in_array($status, ['sufficient', 'low', 'out_of_stock'], true), fn ($query) => $query->where('status', $status))
            ->when($category !== null, fn ($query) => $query->where('category', $category))
            ->orderBy('name')
            ->limit(self::MAX_SUPPLIES)
            ->get()
            ->sortBy(fn (Supply $supply): int => match ($supply->status) {
                SupplyStatus::OutOfStock => 0,
                SupplyStatus::Low => 1,
                SupplyStatus::Sufficient => 2,
            })
            ->values();

        return [
            'ok' => true,
            'status_filter' => $status,
            'category_filter' => $category ?? 'all',
            'count' => $supplies->count(),
            'supplies' => $supplies->map(fn (Supply $supply): array => [
                'name' => $supply->name,
                'category' => $supply->category->label(),
                'status' => $supply->status->value,
                'status_label' => $supply->status->label(),
                'notes' => $supply->notes,
                'purchase_quantity' => $supply->purchase_quantity,
                'last_updated' => $supply->status_updated_at?->copy()->setTimezone($hotel->timezone)->format('d/m/Y H:i'),
            ])->all(),
            ...($supplies->isEmpty() ? ['message' => __('ai.tool.no_supplies_found')] : []),
        ];
    }

    /**
     * Arrivals, departures, rooms and supply alerts for the hotel's today.
     *
     * @return array<string, mixed>
     */
    public function todaySummary(Hotel $hotel): array
    {
        $today = $hotel->today();
        $date = $today->toDateString();

        $arrivals = Reservation::query()
            ->with(['guest', 'room'])
            ->where('hotel_id', $hotel->id)
            ->where('check_in_date', $date)
            ->whereIn('status', ReservationStatus::blockingStatuses())
            ->orderBy('id')
            ->get();

        $departures = Reservation::query()
            ->with(['guest', 'room'])
            ->where('hotel_id', $hotel->id)
            ->where('check_out_date', $date)
            ->whereIn('status', [ReservationStatus::CheckedIn, ReservationStatus::CheckedOut])
            ->orderBy('id')
            ->get();

        $roomsByStatus = Room::query()
            ->where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $occupiedRooms = Reservation::query()
            ->where('hotel_id', $hotel->id)
            ->where('status', ReservationStatus::CheckedIn)
            ->whereHas('room', fn ($rooms) => $rooms->where('hotel_id', $hotel->id)->where('is_active', true))
            ->distinct()
            ->count('room_id');

        $suppliesByStatus = Supply::query()
            ->where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $outOfStock = (int) $suppliesByStatus->get(SupplyStatus::OutOfStock->value, 0);
        $low = (int) $suppliesByStatus->get(SupplyStatus::Low->value, 0);

        return [
            'ok' => true,
            'date' => $today->format('d/m/Y'),
            'arrivals' => ['count' => $arrivals->count(), 'reservations' => $this->movements($arrivals)],
            'departures' => ['count' => $departures->count(), 'reservations' => $this->movements($departures)],
            'rooms' => [
                'active' => (int) $roomsByStatus->sum(),
                'occupied' => $occupiedRooms,
                'cleaning' => (int) $roomsByStatus->get(RoomStatus::Cleaning->value, 0),
                'maintenance' => (int) $roomsByStatus->get(RoomStatus::Maintenance->value, 0),
            ],
            'supplies' => [
                'out_of_stock' => $outOfStock,
                'low' => $low,
                'needing_restock' => $outOfStock + $low,
            ],
        ];
    }

    /**
     * @param  Collection<int, Reservation>  $reservations
     * @return list<array<string, mixed>>
     */
    private function movements(Collection $reservations): array
    {
        return $reservations->map(fn (Reservation $reservation): array => [
            'reservation_code' => $reservation->code,
            'guest_name' => $reservation->guest?->full_name,
            'room_name' => $reservation->room?->name,
            'status' => $reservation->status->label(),
        ])->values()->all();
    }

    /**
     * @param  SupportCollection<int, Reservation>  $reservations
     * @return list<array<string, mixed>>
     */
    private function recentReservations(Hotel $hotel, SupportCollection $reservations): array
    {
        return $reservations->take(self::RECENT_RESERVATIONS)->map(fn (Reservation $reservation): array => [
            'reservation_code' => $reservation->code,
            'room_name' => $reservation->room?->name,
            'check_in_date' => $reservation->check_in_date->format('d/m/Y'),
            'check_out_date' => $reservation->check_out_date->format('d/m/Y'),
            'status' => $reservation->status->label(),
            'balance_due' => $reservation->balance_due,
            'balance_due_formatted' => '$'.number_format($reservation->balance_due, 2).' '.$hotel->currency,
        ])->values()->all();
    }
}
