<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CashShiftStatus;
use App\Models\CashShift;
use App\Models\Hotel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashShift>
 */
class CashShiftFactory extends Factory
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
            'opened_by' => User::factory(),
            'opened_at' => CarbonImmutable::now(),
            'opening_cash' => $this->faker->numberBetween(100, 1000),
            'status' => CashShiftStatus::Open->value,
        ];
    }

    /**
     * Mark the shift as closed with payment summary.
     */
    public function closed(): self
    {
        return $this->state(function (array $attributes): array {
            return [
                'closed_by' => User::factory(),
                'closed_at' => CarbonImmutable::now()->addHours(8),
                'expected_cash' => $this->faker->randomFloat(2, 100, 5000),
                'counted_cash' => $this->faker->randomFloat(2, 100, 5000),
                'expected_card' => $this->faker->randomFloat(2, 0, 10000),
                'expected_transfer' => $this->faker->randomFloat(2, 0, 10000),
                'notes' => $this->faker->optional()->sentence(),
                'status' => CashShiftStatus::Closed->value,
            ];
        });
    }
}
