<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PayFrequency;
use App\Models\Employee;
use App\Models\Hotel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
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
            'user_id' => null,
            'full_name' => fake()->name(),
            'position' => fake()->randomElement(['Recamarera', 'Mantenimiento', 'Recepción', 'Velador']),
            'phone' => '55 '.fake()->numerify('#### ####'),
            'pay_frequency' => PayFrequency::Weekly,
            'base_pay' => fake()->randomElement([1400, 1600, 1800]),
            'hired_at' => '2025-03-01',
            'is_active' => true,
            'notes' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
