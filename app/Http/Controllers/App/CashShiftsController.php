<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\CashShifts\CloseCashShiftAction;
use App\Actions\CashShifts\OpenCashShiftAction;
use App\Enums\CashShiftStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\CloseCashShiftRequest;
use App\Http\Requests\App\OpenCashShiftRequest;
use App\Http\Resources\CashShiftResource;
use App\Models\CashShift;
use App\Models\User;
use App\Services\CashShiftSummaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CashShiftsController extends Controller
{
    private const CLOSED_SHIFTS_PER_PAGE = 10;

    public function index(Request $request, CashShiftSummaryService $summaryService): Response
    {
        /** @var User $user */
        $user = $request->user();
        $hotel = $user->hotel;

        // Get the currently open shift, if one exists
        $openShift = CashShift::query()
            ->where('hotel_id', $hotel->id)
            ->where('status', CashShiftStatus::Open->value)
            ->with(['openedByUser'])
            ->first();

        // If there's an open shift, calculate live summary
        $openShiftData = null;
        if ($openShift !== null) {
            $summary = $summaryService->summary($openShift);
            $openShiftData = [
                'id' => $openShift->id,
                'opened_at' => $openShift->opened_at->toIso8601String(),
                'opened_by' => $openShift->openedByUser->name,
                'opening_cash' => $openShift->opening_cash,
                'expected_cash' => $summary['expected_cash'],
                'expected_card' => $summary['expected_card'],
                'expected_transfer' => $summary['expected_transfer'],
            ];
        }

        // Get paginated list of closed shifts
        $closedShifts = CashShift::query()
            ->where('hotel_id', $hotel->id)
            ->where('status', CashShiftStatus::Closed->value)
            ->with(['openedByUser', 'closedByUser'])
            ->latest()
            ->paginate(self::CLOSED_SHIFTS_PER_PAGE);

        return Inertia::render('App/CashShifts/Index', [
            'openShift' => $openShiftData,
            'closedShifts' => CashShiftResource::collection($closedShifts)->resolve($request),
            'pagination' => [
                'current_page' => $closedShifts->currentPage(),
                'last_page' => $closedShifts->lastPage(),
                'per_page' => $closedShifts->perPage(),
                'total' => $closedShifts->total(),
                'from' => $closedShifts->firstItem(),
                'to' => $closedShifts->lastItem(),
            ],
        ]);
    }

    public function open(OpenCashShiftRequest $request, OpenCashShiftAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $hotel = $user->hotel;

        $shift = $action->handle($hotel, $user, $request->validated());

        return back(fallback: route('app.cash-shifts.index'))
            ->with('success', __('cash-shifts.shift_opened', [
                'amount' => '$'.number_format((float) $shift->opening_cash, 2).' MXN',
            ]));
    }

    public function close(CashShift $shift, CloseCashShiftRequest $request, CloseCashShiftAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Ensure the shift belongs to the user's hotel
        if ($shift->hotel_id !== $user->hotel_id) {
            abort(404);
        }

        $closedShift = $action->handle($shift, $user, $request->validated());

        return back(fallback: route('app.cash-shifts.index'))
            ->with('success', __('cash-shifts.shift_closed', [
                'counted' => '$'.number_format((float) $closedShift->counted_cash, 2).' MXN',
                'expected' => '$'.number_format((float) $closedShift->expected_cash, 2).' MXN',
                'difference' => '$'.number_format(abs((float) $closedShift->cash_difference), 2).' MXN',
            ]));
    }
}
