<?php

declare(strict_types=1);

namespace App\Services\Pricing;

/**
 * The exact price of a stay, night by night, in the hotel's currency.
 */
final readonly class StayPrice
{
    /**
     * @param  list<string>  $appliedSeasons  Unique names of the seasonal rates that set at least one night.
     * @param  list<array{date: string, rate: float, season_name: string|null}>  $breakdown  One entry per night.
     */
    public function __construct(
        public int $nights,
        public float $baseRate,
        public float $totalAmount,
        public float $averageNightlyRate,
        public bool $hasSeasonalRates,
        public array $appliedSeasons,
        public array $breakdown,
    ) {}

    /**
     * @return array{nights: int, base_rate: float, total_amount: float, average_nightly_rate: float, has_seasonal_rates: bool, applied_seasons: list<string>, breakdown: list<array{date: string, rate: float, season_name: string|null}>}
     */
    public function toArray(): array
    {
        return [
            'nights' => $this->nights,
            'base_rate' => $this->baseRate,
            'total_amount' => $this->totalAmount,
            'average_nightly_rate' => $this->averageNightlyRate,
            'has_seasonal_rates' => $this->hasSeasonalRates,
            'applied_seasons' => $this->appliedSeasons,
            'breakdown' => $this->breakdown,
        ];
    }
}
