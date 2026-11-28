<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreRoomTypeRequest;
use App\Http\Requests\App\UpdateRoomTypeRequest;
use App\Http\Resources\RoomTypeResource;
use App\Models\RoomType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RoomTypeController extends Controller
{
    public function index(Request $request): Response
    {
        $roomTypes = RoomType::query()
            ->withCount('rooms')
            ->orderBy('name')
            ->get();

        return Inertia::render('App/RoomTypes/Index', [
            'roomTypes' => RoomTypeResource::collection($roomTypes)->resolve($request),
        ]);
    }

    public function store(StoreRoomTypeRequest $request): RedirectResponse
    {
        $roomType = RoomType::create($request->validated());

        return back(fallback: route('app.room-types.index'))
            ->with('success', __('rooms.room_type_created', ['name' => $roomType->name]));
    }

    public function update(UpdateRoomTypeRequest $request, RoomType $roomType): RedirectResponse
    {
        $roomType->update($request->validated());

        return back(fallback: route('app.room-types.index'))
            ->with('success', __('rooms.room_type_updated', ['name' => $roomType->name]));
    }

    public function destroy(RoomType $roomType): RedirectResponse
    {
        if ($roomType->rooms()->exists()) {
            return back(fallback: route('app.room-types.index'))
                ->with('error', __('rooms.room_type_has_rooms', ['name' => $roomType->name]));
        }

        if ($roomType->seasonalRates()->exists()) {
            return back(fallback: route('app.room-types.index'))
                ->with('error', __('seasonal-rates.room_type_has_seasonal_rates', ['name' => $roomType->name]));
        }

        $roomType->delete();

        return back(fallback: route('app.room-types.index'))
            ->with('success', __('rooms.room_type_deleted', ['name' => $roomType->name]));
    }
}
