<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        // Placeholder metrics. They will be computed from rooms, reservations and guests in later phases.
        return Inertia::render('App/Dashboard', [
            'stats' => [
                'active_rooms' => 0,
                'check_ins_today' => 0,
                'occupancy_percent' => 0,
                'registered_guests' => 0,
            ],
        ]);
    }
}
