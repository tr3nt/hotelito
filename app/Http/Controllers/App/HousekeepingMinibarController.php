<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Housekeeping\RecordMinibarChargeAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreMinibarChargeRequest;
use App\Models\Room;
use App\Models\Supply;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Minibar consumption reported from the cleaning board. Every role can use it.
 * The answer never mentions the guest or any amount: cleaning staff only need to know it was recorded.
 */
class HousekeepingMinibarController extends Controller
{
    public function store(StoreMinibarChargeRequest $request, Room $room, RecordMinibarChargeAction $recordMinibarCharge): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $supply = Supply::query()->findOrFail($request->integer('supply_id'));
        $notes = $request->filled('notes') ? $request->string('notes')->toString() : null;

        $recordMinibarCharge->handle($room, $supply, $user, $request->integer('quantity'), $notes);

        return back(fallback: route('app.housekeeping.index'))
            ->with('success', __('supplies.minibar_registered', ['room' => $room->name]));
    }
}
