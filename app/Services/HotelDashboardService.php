<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\SupplyStatus;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\Supply;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Figures shown on the hotel dashboard. Every query runs through the tenant global scopes,
 * so it only sees the hotel of the authenticated user.
 */
class HotelDashboardService
{
    private const MOVEMENTS_LIMIT = 10;

    public function __construct(private CashSummaryService $cashSummary) {}

    /**
     * @return array<string, int|float>
     */
    public function stats(Hotel $hotel): array
    {
        $today = $hotel->today();
        $cash = $this->cashSummary->summary($hotel, $today, $today);

        $roomsByStatus = Room::query()
            ->where('is_active', true)
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $sellableRooms = (int) $roomsByStatus->sum() - (int) $roomsByStatus->get(RoomStatus::OutOfService->value, 0);

        $occupiedRooms = Reservation::query()
            ->blockingAvailability()
            ->overlapping($today, $today->addDay())
            ->whereHas('room', fn (Builder $rooms) => $rooms
                ->where('is_active', true)
                ->where('status', '!=', RoomStatus::OutOfService))
            ->distinct()
            ->count('room_id');

        $suppliesByStatus = Supply::query()
            ->where('is_active', true)
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'active_rooms' => (int) $roomsByStatus->sum(),
            'available_rooms' => (int) $roomsByStatus->get(RoomStatus::Available->value, 0),
            'cleaning_rooms' => (int) $roomsByStatus->get(RoomStatus::Cleaning->value, 0),
            'maintenance_rooms' => (int) $roomsByStatus->get(RoomStatus::Maintenance->value, 0),
            'check_ins_today' => $this->arrivalsQuery($hotel)->count(),
            'occupied_rooms' => $occupiedRooms,
            'occupancy_percent' => $sellableRooms > 0 ? min(100, (int) round($occupiedRooms / $sellableRooms * 100)) : 0,
            'collected_today' => $cash['collected'],
            'refunded_today' => $cash['refunded'],
            'income_today' => $cash['net'],
            'supplies_low' => (int) $suppliesByStatus->get(SupplyStatus::Low->value, 0),
            'supplies_out_of_stock' => (int) $suppliesByStatus->get(SupplyStatus::OutOfStock->value, 0),
            'registered_guests' => Guest::query()->count(),
            'vip_guests' => Guest::query()->where('is_vip', true)->count(),
        ];
    }

    /**
     * Guests arriving today (not yet cancelled) and guests leaving today.
     *
     * @return array{arrivals: Collection<int, Reservation>, departures: Collection<int, Reservation>}
     */
    public function todayMovements(Hotel $hotel): array
    {
        $today = $hotel->today()->toDateString();

        return [
            'arrivals' => $this->arrivalsQuery($hotel)
                ->with(['guest', 'room'])
                ->orderBy('id')
                ->limit(self::MOVEMENTS_LIMIT)
                ->get(),
            'departures' => Reservation::query()
                ->with(['guest', 'room'])
                ->where('check_out_date', $today)
                ->whereIn('status', [ReservationStatus::CheckedIn, ReservationStatus::CheckedOut])
                ->orderBy('id')
                ->limit(self::MOVEMENTS_LIMIT)
                ->get(),
        ];
    }

    /**
     * @return Builder<Reservation>
     */
    private function arrivalsQuery(Hotel $hotel): Builder
    {
        return Reservation::query()
            ->where('check_in_date', $hotel->today()->toDateString())
            ->whereIn('status', ReservationStatus::blockingStatuses());
    }
}
