<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\StaffPaymentType;
use App\Models\Employee;
use App\Models\Hotel;
use App\Models\StaffPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StaffPayment>
 */
class StaffPaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * The employee and the user are created for the same hotel as the payment, so a factory never mixes tenants.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'employee_id' => fn (array $attributes) => Employee::factory()->state(['hotel_id' => $attributes['hotel_id']]),
            'user_id' => fn (array $attributes) => User::factory()->state(['hotel_id' => $attributes['hotel_id']]),
            'type' => StaffPaymentType::Salary,
            'method' => PaymentMethod::Cash,
            'amount' => fake()->randomElement([500, 1000, 1500]),
            'paid_at' => now()->toDateString(),
            'period_label' => null,
            'notes' => null,
        ];
    }

    public function ofType(StaffPaymentType $type): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => $type,
        ]);
    }
}
