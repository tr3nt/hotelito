<?php

declare(strict_types=1);

namespace App\Services\Pricing;

use App\Enums\SeasonalRateType;
use App\Models\RoomType;
use App\Models\SeasonalRate;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Prices a stay night by night for a room type.
 *
 * For each night [check-in, check-out) the rule that applies is, in this order:
 * 1. An active rule of the same hotel that covers the night (both ends inclusive).
 * 2. A rule of the room type wins over a rule for the whole hotel.
 * 3. Between rules of the same level, the most recently created one (highest id) wins.
 * With no rule the room type's base price is used. The result is deterministic and never rounds
 * the total: it is the exact sum of the nightly rates.
 */
class RoomPricingService
{
    public function calculate(RoomType $roomType, CarbonInterface $checkIn, CarbonInterface $checkOut): StayPrice
    {
        $firstNight = $checkIn->toImmutable()->startOfDay();
        $checkOutDay = $checkOut->toImmutable()->startOfDay();
        $nights = max(0, (int) $firstNight->diffInDays($checkOutDay));
        $baseRate = round((float) $roomType->base_price, 2);

        $rates = $this->candidateRates($roomType, $firstNight->toDateString(), $checkOutDay->subDay()->toDateString());

        $breakdown = [];
        $total = 0.0;
        $seasons = [];

        for ($index = 0; $index < $nights; $index++) {
            $night = $firstNight->addDays($index)->toDateString();
            $rule = $this->ruleFor($rates, $roomType, $night);
            $rate = $rule === null ? $baseRate : $this->nightlyRate($rule, $baseRate);

            $total += $rate;

            if ($rule !== null) {
                $seasons[$rule->name] = true;
            }

            $breakdown[] = ['date' => $night, 'rate' => $rate, 'season_name' => $rule?->name];
        }

        $total = round($total, 2);

        return new StayPrice(
            nights: $nights,
            baseRate: $baseRate,
            totalAmount: $total,
            averageNightlyRate: $nights > 0 ? round($total / $nights, 2) : $baseRate,
            hasSeasonalRates: $seasons !== [],
            appliedSeasons: array_keys($seasons),
            breakdown: $breakdown,
        );
    }

    /**
     * Active rules of the room type's own hotel that touch the stay, in one query.
     *
     * @return Collection<int, SeasonalRate>
     */
    private function candidateRates(RoomType $roomType, string $firstNight, string $lastNight): Collection
    {
        return SeasonalRate::query()
            ->where('hotel_id', $roomType->hotel_id)
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('room_type_id')->orWhere('room_type_id', $roomType->id))
            ->whereDate('start_date', '<=', $lastNight)
            ->whereDate('end_date', '>=', $firstNight)
            ->get();
    }

    /**
     * @param  Collection<int, SeasonalRate>  $rates
     */
    private function ruleFor(Collection $rates, RoomType $roomType, string $night): ?SeasonalRate
    {
        $covering = $rates->filter(fn (SeasonalRate $rate): bool => $rate->start_date->toDateString() <= $night
            && $rate->end_date->toDateString() >= $night
            // A fixed price only makes sense for one room type; a hotel-wide one is ignored.
            && ! ($rate->type === SeasonalRateType::FixedPrice && $rate->room_type_id === null));

        $specific = $covering->where('room_type_id', $roomType->id);

        return ($specific->isNotEmpty() ? $specific : $covering)->sortByDesc('id')->first();
    }

    private function nightlyRate(SeasonalRate $rule, float $baseRate): float
    {
        $value = (float) $rule->value;

        return match ($rule->type) {
            SeasonalRateType::Percentage => max(0.0, round($baseRate * (1 + $value / 100), 2)),
            SeasonalRateType::FixedPrice => max(0.0, round($value, 2)),
        };
    }
}
