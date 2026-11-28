<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\RoomStatus;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * The room type is created for the same hotel as the room, so a factory never mixes tenants.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'room_type_id' => fn (array $attributes) => RoomType::factory()->state([
                'hotel_id' => $attributes['hotel_id'],
            ]),
            'name' => (string) fake()->unique()->numberBetween(100, 99999),
            'floor' => fake()->randomElement([null, 'Planta baja', 'Primer piso']),
            'status' => RoomStatus::Available,
            'notes' => null,
            'is_active' => true,
        ];
    }

    public function withStatus(RoomStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
