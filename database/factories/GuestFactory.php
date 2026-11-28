<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DocumentType;
use App\Models\Guest;
use App\Models\Hotel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Guest>
 */
class GuestFactory extends Factory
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
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '55 '.fake()->numerify('#### ####'),
            'document_type' => DocumentType::Ine,
            'document_number' => fake()->numerify('##########'),
            'country' => 'México',
            'city' => fake()->randomElement(['Ciudad de México', 'Monterrey', 'Guadalajara', 'Puebla']),
            'is_vip' => false,
            'notes' => null,
        ];
    }

    public function vip(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_vip' => true,
        ]);
    }
}
