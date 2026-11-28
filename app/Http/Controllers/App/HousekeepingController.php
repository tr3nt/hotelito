<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Housekeeping\UpdateHousekeepingRoomStatusAction;
use App\Enums\Permission;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\SupplyCategory;
use App\Enums\SupplyStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\UpdateHousekeepingRoomRequest;
use App\Http\Resources\HousekeepingRoomResource;
use App\Http\Resources\SupplyResource;
use App\Models\Room;
use App\Models\Supply;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cleaning board. Every role can open it; it is the only section housekeeping staff can use.
 * Rooms resolve through the hotel scope, so a room of another hotel is a 404.
 */
class HousekeepingController extends Controller
{
    /**
     * Rooms the board works with, in operational priority order.
     *
     * @var list<RoomStatus>
     */
    private const BOARD_STATUSES = [RoomStatus::Cleaning, RoomStatus::Maintenance, RoomStatus::Available];

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $today = $user->hotel->today()->toDateString();

        $rooms = Room::query()
            ->with('roomType')
            ->where('is_active', true)
            ->whereIn('status', self::BOARD_STATUSES)
            ->withExists([
                'reservations as has_arrival_today' => fn ($query) => $query
                    ->whereDate('check_in_date', $today)
                    ->whereIn('status', ReservationStatus::blockingStatuses()),
                // A guest is staying in the room right now (a stay clean, not a turnover clean).
                'reservations as is_occupied' => fn ($query) => $query->checkedIn(),
            ])
            ->get()
            ->sort(fn (Room $a, Room $b): int => $this->priority($a) <=> $this->priority($b)
                ?: strnatcasecmp($a->name, $b->name))
            ->values();

        // Who manages the catalog also sees (and can reactivate) inactive supplies; everybody else only the active ones.
        $supplies = Supply::query()
            ->with('updatedBy')
            ->when(! $user->can(Permission::ManageSupplies->value), fn ($query) => $query->where('is_active', true))
            ->get()
            ->sort(fn (Supply $a, Supply $b): int => $this->supplyPriority($a) <=> $this->supplyPriority($b)
                ?: strcmp($a->category->value, $b->category->value)
                ?: strnatcasecmp($a->name, $b->name))
            ->values();

        $activeSupplies = $supplies->where('is_active', true);

        return Inertia::render('App/Housekeeping/Index', [
            'rooms' => HousekeepingRoomResource::collection($rooms)->resolve($request),
            'supplies' => SupplyResource::collection($supplies)->resolve($request),
            'supplyAlerts' => [
                'low' => $activeSupplies->where('status', SupplyStatus::Low)->count(),
                'out_of_stock' => $activeSupplies->where('status', SupplyStatus::OutOfStock)->count(),
            ],
            'supplyCategories' => SupplyCategory::options(),
            'supplyStatuses' => SupplyStatus::options(),
            // Names only: cleaning staff never see prices.
            'minibarProducts' => Supply::query()
                ->sellableFromMinibar()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Supply $supply): array => ['id' => $supply->id, 'name' => $supply->name])
                ->all(),
            'filters' => ['tab' => $request->query('tab') === 'supplies' ? 'supplies' : 'rooms'],
            'counters' => [
                'to_clean' => $rooms->where('status', RoomStatus::Cleaning)->count(),
                'maintenance' => $rooms->where('status', RoomStatus::Maintenance)->count(),
                'ready' => $rooms->where('status', RoomStatus::Available)->count(),
            ],
        ]);
    }

    public function update(UpdateHousekeepingRoomRequest $request, Room $room, UpdateHousekeepingRoomStatusAction $updateStatus): RedirectResponse
    {
        abort_unless($room->is_active, 404);

        $wasInMaintenance = $room->status === RoomStatus::Maintenance;
        $wasAvailable = $room->status === RoomStatus::Available;
        $status = $request->enum('status', RoomStatus::class);
        $notes = $request->filled('notes') ? $request->string('notes')->toString() : null;

        $updateStatus->handle($room, $status, $notes);

        $message = match (true) {
            $status === RoomStatus::Maintenance => __('housekeeping.fault_reported', ['name' => $room->name]),
            $wasAvailable => __('housekeeping.already_available', ['name' => $room->name]),
            $wasInMaintenance => __('housekeeping.marked_repaired', ['name' => $room->name]),
            default => __('housekeeping.marked_clean', ['name' => $room->name]),
        };

        return back(fallback: route('app.housekeeping.index'))->with('success', $message);
    }

    /**
     * Lower comes first: out of stock, running low, then the rest. Inactive supplies go last.
     */
    private function supplyPriority(Supply $supply): int
    {
        if (! $supply->is_active) {
            return 3;
        }

        return match ($supply->status) {
            SupplyStatus::OutOfStock => 0,
            SupplyStatus::Low => 1,
            SupplyStatus::Sufficient => 2,
        };
    }

    /**
     * Lower comes first: cleaning with an arrival today, other cleaning, maintenance, then available.
     */
    private function priority(Room $room): int
    {
        return match ($room->status) {
            RoomStatus::Cleaning => $room->getAttribute('has_arrival_today') ? 0 : 1,
            RoomStatus::Maintenance => 2,
            default => 3,
        };
    }
}
