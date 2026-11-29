<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\HotelReportType;
use App\Models\Hotel;
use App\Services\Finance\HotelBalanceService;

/**
 * The real data behind each report the assistant can email. Everything is read for the given hotel,
 * with the same queries the assistant's lookup tools use, so the email always matches what the panel shows.
 */
class AiHotelReports
{
    public function __construct(
        private AiHotelOperations $operations,
        private HotelBalanceService $balance,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Hotel $hotel, HotelReportType $type): array
    {
        return match ($type) {
            HotelReportType::LowSupplies => $this->operations->supplies($hotel, 'low_or_out'),
            HotelReportType::TodaySummary => $this->operations->todaySummary($hotel),
            HotelReportType::RoomsStatus => $this->operations->roomsStatus($hotel),
            HotelReportType::MonthlyBalance => $this->monthlyBalance($hotel),
        };
    }

    /**
     * The balance of the current month up to today, the same range the Balance page opens with.
     *
     * @return array<string, mixed>
     */
    private function monthlyBalance(Hotel $hotel): array
    {
        $today = $hotel->today();

        return [
            ...$this->balance->calculate($hotel, $today->startOfMonth(), $today),
            'ok' => true,
            'date_from' => $today->startOfMonth()->format('d/m/Y'),
            'date_to' => $today->format('d/m/Y'),
        ];
    }
}
