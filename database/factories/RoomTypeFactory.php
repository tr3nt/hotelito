<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Hotel;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomType>
 */
class RoomTypeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'name' => fake()->unique()->words(2, true).' '.fake()->unique()->numberBetween(1, 99999),
            'description' => fake()->sentence(),
            'base_price' => fake()->randomElement([950, 1250, 1650, 2200, 3400]),
            'max_guests' => fake()->numberBetween(1, 4),
            'bed_configuration' => fake()->randomElement(['1 cama matrimonial', '2 camas individuales', '1 cama King']),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
