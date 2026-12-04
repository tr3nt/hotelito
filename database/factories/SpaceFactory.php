<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SpacePricingType;
use App\Models\Hotel;
use App\Models\Space;
use App\Models\SpaceType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Space>
 */
class SpaceFactory extends Factory
{
    /**
     * The space type is created for the same hotel as the space, so a factory never mixes tenants.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'space_type_id' => fn (array $attributes) => SpaceType::factory()->state(['hotel_id' => $attributes['hotel_id']]),
            'name' => 'Jardín '.fake()->unique()->numerify('###'),
            'capacity' => 80,
            'pricing_type' => SpacePricingType::PerEvent,
            'base_price' => 8000,
            'description' => null,
            'is_active' => true,
        ];
    }

    public function pricedBy(SpacePricingType $type, float $basePrice): static
    {
        return $this->state(fn (array $attributes) => ['pricing_type' => $type, 'base_price' => $basePrice]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
