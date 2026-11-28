<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Supplies\UpdateSupplyStatusAction;
use App\Enums\SupplyStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreSupplyRequest;
use App\Http\Requests\App\UpdateSupplyRequest;
use App\Http\Requests\App\UpdateSupplyStatusRequest;
use App\Models\Supply;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Supplies catalog and traffic light. The catalog (create, edit, delete) needs `manage_supplies`;
 * reporting the status is open to every role of the hotel. Supplies resolve through the hotel scope,
 * so a supply of another hotel is a 404.
 */
class SupplyController extends Controller
{
    public function store(StoreSupplyRequest $request): RedirectResponse
    {
        $supply = Supply::create($request->validated());

        return back(fallback: route('app.housekeeping.index', ['tab' => 'supplies']))
            ->with('success', __('supplies.supply_created', ['name' => $supply->name]));
    }

    public function update(UpdateSupplyRequest $request, Supply $supply): RedirectResponse
    {
        $supply->update($request->validated());

        return back(fallback: route('app.housekeeping.index', ['tab' => 'supplies']))
            ->with('success', __('supplies.supply_updated', ['name' => $supply->name]));
    }

    public function destroy(Supply $supply): RedirectResponse
    {
        $supply->delete();

        return back(fallback: route('app.housekeeping.index', ['tab' => 'supplies']))
            ->with('success', __('supplies.supply_deleted', ['name' => $supply->name]));
    }

    public function updateStatus(UpdateSupplyStatusRequest $request, Supply $supply, UpdateSupplyStatusAction $updateStatus): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $status = $request->enum('status', SupplyStatus::class);
        $notes = $request->filled('notes') ? $request->string('notes')->toString() : null;

        $supply = $updateStatus->handle($supply, $user, $status, $notes);

        return back(fallback: route('app.housekeeping.index', ['tab' => 'supplies']))
            ->with('success', __('supplies.status_updated', ['name' => $supply->name, 'status' => mb_strtolower($status->label())]));
    }
}
