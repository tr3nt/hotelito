<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\RoomStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreRoomRequest;
use App\Http\Requests\App\UpdateRoomRequest;
use App\Http\Requests\App\UpdateRoomStatusRequest;
use App\Http\Resources\RoomResource;
use App\Http\Resources\RoomTypeResource;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RoomController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $roomTypeId = $request->integer('room_type_id') ?: null;
        $status = RoomStatus::tryFrom((string) $request->query('status', ''));
        $occupancy = in_array($request->query('occupancy'), ['occupied', 'vacant'], true) ? $request->query('occupancy') : null;

        $rooms = Room::query()
            ->with(['roomType', 'currentReservation.guest'])
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->when($roomTypeId !== null, fn ($query) => $query->where('room_type_id', $roomTypeId))
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($occupancy === 'occupied', fn ($query) => $query->whereHas('reservations', fn ($reservations) => $reservations->checkedIn()))
            ->when($occupancy === 'vacant', fn ($query) => $query->whereDoesntHave('reservations', fn ($reservations) => $reservations->checkedIn()))
            ->orderBy('name')
            ->get();

        return Inertia::render('App/Rooms/Index', [
            'rooms' => RoomResource::collection($rooms)->resolve($request),
            'roomTypes' => RoomTypeResource::collection(RoomType::query()->orderBy('name')->get())->resolve($request),
            'statuses' => RoomStatus::options(),
            'totalRooms' => Room::query()->count(),
            'filters' => [
                'search' => $search,
                'room_type_id' => $roomTypeId,
                'status' => $status?->value,
                'occupancy' => $occupancy,
            ],
        ]);
    }

    public function store(StoreRoomRequest $request): RedirectResponse
    {
        $room = Room::create($request->validated());

        return back(fallback: route('app.rooms.index'))
            ->with('success', __('rooms.room_created', ['name' => $room->name]));
    }

    public function update(UpdateRoomRequest $request, Room $room): RedirectResponse
    {
        $room->update($request->validated());

        return back(fallback: route('app.rooms.index'))
            ->with('success', __('rooms.room_updated', ['name' => $room->name]));
    }

    public function updateStatus(UpdateRoomStatusRequest $request, Room $room): RedirectResponse
    {
        $status = $request->enum('status', RoomStatus::class);

        $room->update(['status' => $status]);

        return back(fallback: route('app.rooms.index'))
            ->with('success', __('rooms.room_status_updated', [
                'name' => $room->name,
                'status' => $status->label(),
            ]));
    }

    public function destroy(Room $room): RedirectResponse
    {
        if ($room->reservations()->exists()) {
            return back(fallback: route('app.rooms.index'))
                ->with('error', __('rooms.room_has_reservations', ['name' => $room->name]));
        }

        $room->delete();

        return back(fallback: route('app.rooms.index'))
            ->with('success', __('rooms.room_deleted', ['name' => $room->name]));
    }
}
