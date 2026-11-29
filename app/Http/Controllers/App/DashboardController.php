<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReservationResource;
use App\Models\User;
use App\Services\Ai\AiAssistantPanel;
use App\Services\HotelDashboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, HotelDashboardService $dashboard, AiAssistantPanel $assistant): Response
    {
        /** @var User $user */
        $user = $request->user();
        $movements = $dashboard->todayMovements($user->hotel);

        return Inertia::render('App/Dashboard', [
            'stats' => $dashboard->stats($user->hotel),
            'arrivals' => ReservationResource::collection($movements['arrivals'])->resolve($request),
            'departures' => ReservationResource::collection($movements['departures'])->resolve($request),
            'ai_assistant' => $assistant->forDashboard($request),
        ]);
    }
}
