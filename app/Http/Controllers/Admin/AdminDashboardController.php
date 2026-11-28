<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\SubscriptionPlan;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminHotelResource;
use App\Services\PlatformMetricsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminDashboardController extends Controller
{
    public function __invoke(Request $request, PlatformMetricsService $platformMetrics): Response
    {
        return Inertia::render('Admin/Dashboard', [
            'metrics' => $platformMetrics->metrics(),
            'recentHotels' => AdminHotelResource::collection($platformMetrics->recentHotels())->resolve($request),
            'expiringHotels' => AdminHotelResource::collection($platformMetrics->expiringHotels())->resolve($request),
            'plans' => SubscriptionPlan::options(),
        ]);
    }
}
