<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Concerns\ParsesDateRange;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Finance\HotelBalanceService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Monthly balance: reservation income against staff payments and operating expenses.
 * Owners and managers only (`can:manage_expenses`).
 */
class BalanceController extends Controller
{
    use ParsesDateRange;

    public function index(Request $request, HotelBalanceService $balance): Response
    {
        /** @var User $user */
        $user = $request->user();
        $today = $user->hotel->today();
        [$from, $to] = $this->dateRange($request, $today->startOfMonth(), $today);

        return Inertia::render('App/Balance/Index', [
            'today' => $today->toDateString(),
            'balance' => $balance->calculate($user->hotel, $from, $to),
        ]);
    }
}
