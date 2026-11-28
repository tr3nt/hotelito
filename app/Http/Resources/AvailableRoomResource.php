<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Room;
use App\Services\Pricing\StayPrice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Room
 */
class AvailableRoomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'floor' => $this->floor,
            'room_type_name' => $this->roomType->name,
            'base_price' => (float) $this->roomType->base_price,
            'max_guests' => $this->roomType->max_guests,
            ...$this->pricing(),
        ];
    }

    /**
     * The price of the requested stay, when the controller calculated it.
     *
     * @return array<string, mixed>
     */
    private function pricing(): array
    {
        $price = $this->resource->getAttribute('stay_price');

        if (! $price instanceof StayPrice) {
            return [];
        }

        return [
            'nights' => $price->nights,
            'calculated_total' => $price->totalAmount,
            'average_nightly_rate' => $price->averageNightlyRate,
            'has_seasonal_rates' => $price->hasSeasonalRates,
            'applied_seasons' => $price->appliedSeasons,
            'breakdown' => $price->breakdown,
        ];
    }
}
