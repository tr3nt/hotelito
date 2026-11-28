<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Figures for the platform superadmin dashboard, across every hotel.
 *
 * This is platform administration code, so it is the one place where the tenant global scopes are
 * skipped on purpose (`withoutGlobalScopes()`). It must never be used from the hotel panel.
 */
class PlatformMetricsService
{
    private const TIMEZONE = 'America/Mexico_City';

    private const RECENT_HOTELS = 5;

    private const EXPIRING_WITHIN_DAYS = 7;

    private const EXPIRING_LIMIT = 10;

    /**
     * @return array{hotels_total: int, hotels_active: int, hotels_suspended: int, monthly_revenue: int, active_rooms: int, reservations_this_month: int}
     */
    public function metrics(): array
    {
        $hotelsActive = Hotel::query()->where('is_active', true)->count();
        $hotelsTotal = Hotel::query()->count();

        [$monthStart, $monthEnd] = $this->currentMonth();

        return [
            'hotels_total' => $hotelsTotal,
            'hotels_active' => $hotelsActive,
            'hotels_suspended' => $hotelsTotal - $hotelsActive,
            'monthly_revenue' => $this->estimatedMonthlyRevenue(),
            'active_rooms' => Room::query()->withoutGlobalScopes()->where('is_active', true)->count(),
            'reservations_this_month' => Reservation::query()
                ->withoutGlobalScopes()
                ->whereBetween('created_at', [$monthStart, $monthEnd])
                ->count(),
        ];
    }

    /**
     * Monthly recurring revenue in MXN: the price of the plan of every active hotel. Suspended hotels do not pay.
     */
    public function estimatedMonthlyRevenue(): int
    {
        return Hotel::query()
            ->where('is_active', true)
            ->get(['id', 'plan'])
            ->sum(fn (Hotel $hotel): int => $hotel->plan->monthlyPrice());
    }

    /**
     * @return Collection<int, Hotel>
     */
    public function recentHotels(): Collection
    {
        return Hotel::query()
            ->with('owner')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::RECENT_HOTELS)
            ->get();
    }

    /**
     * Active hotels whose subscription is due within the next 7 days or is already overdue, the closest first.
     *
     * @return Collection<int, Hotel>
     */
    public function expiringHotels(): Collection
    {
        $limit = CarbonImmutable::now(self::TIMEZONE)->startOfDay()->addDays(self::EXPIRING_WITHIN_DAYS);

        return Hotel::query()
            ->with('owner')
            ->where('is_active', true)
            ->whereNotNull('subscription_ends_at')
            ->where('subscription_ends_at', '<=', $limit->toDateString())
            ->orderBy('subscription_ends_at')
            ->limit(self::EXPIRING_LIMIT)
            ->get();
    }

    /**
     * The current calendar month in Mexico City, as moments in the application's time zone (UTC).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function currentMonth(): array
    {
        $now = CarbonImmutable::now(self::TIMEZONE);
        $timezone = config('app.timezone');

        return [
            $now->startOfMonth()->setTimezone($timezone),
            $now->endOfMonth()->setTimezone($timezone),
        ];
    }
}
