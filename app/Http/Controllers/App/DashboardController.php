<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\RoomStatus;
use App\Http\Controllers\Controller;
use App\Models\Guest;
use App\Models\Room;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $roomsByStatus = Room::query()
            ->where('is_active', true)
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        // Check-ins and occupancy are placeholders until reservations exist.
        return Inertia::render('App/Dashboard', [
            'stats' => [
                'active_rooms' => (int) $roomsByStatus->sum(),
                'available_rooms' => (int) $roomsByStatus->get(RoomStatus::Available->value, 0),
                'cleaning_rooms' => (int) $roomsByStatus->get(RoomStatus::Cleaning->value, 0),
                'maintenance_rooms' => (int) $roomsByStatus->get(RoomStatus::Maintenance->value, 0),
                'check_ins_today' => 0,
                'occupancy_percent' => 0,
                'registered_guests' => Guest::query()->count(),
                'vip_guests' => Guest::query()->where('is_vip', true)->count(),
            ],
        ]);
    }
}
