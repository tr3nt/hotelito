<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SeasonalRateType;
use App\Models\Hotel;
use App\Models\RoomType;
use App\Models\SeasonalRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeasonalRate>
 */
class SeasonalRateFactory extends Factory
{
    /**
     * By default the rule is a general percentage for the whole hotel.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'room_type_id' => null,
            'name' => 'Temporada Navideña',
            'start_date' => '2026-12-20',
            'end_date' => '2027-01-02',
            'type' => SeasonalRateType::Percentage,
            'value' => 35,
            'is_active' => true,
        ];
    }

    public function between(string $startDate, string $endDate): static
    {
        return $this->state(fn (array $attributes) => [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);
    }

    public function percentage(float $value): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => SeasonalRateType::Percentage,
            'value' => $value,
        ]);
    }

    /**
     * A fixed price needs a room type, so it is created for one of the same hotel.
     */
    public function fixedPrice(float $value, ?RoomType $roomType = null): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => SeasonalRateType::FixedPrice,
            'value' => $value,
            'room_type_id' => $roomType?->id ?? RoomType::factory()->state(['hotel_id' => $attributes['hotel_id']]),
        ]);
    }

    public function forRoomType(RoomType $roomType): static
    {
        return $this->state(fn (array $attributes) => [
            'room_type_id' => $roomType->id,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
