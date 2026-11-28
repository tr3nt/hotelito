<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * The reservation and the user are created for the same hotel as the payment, so a factory never mixes tenants.
     * Creating a payment here does not update `reservations.paid_amount`; use RecordPaymentAction for that.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'reservation_id' => fn (array $attributes) => Reservation::factory()->state(['hotel_id' => $attributes['hotel_id']]),
            'user_id' => fn (array $attributes) => User::factory()->state(['hotel_id' => $attributes['hotel_id']]),
            'type' => PaymentType::Payment,
            'method' => PaymentMethod::Cash,
            'amount' => fake()->randomElement([500, 950, 1000, 1500]),
            'reference' => null,
            'paid_at' => now(),
            'notes' => null,
        ];
    }

    public function refund(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => PaymentType::Refund,
        ]);
    }

    public function via(PaymentMethod $method): static
    {
        return $this->state(fn (array $attributes) => [
            'method' => $method,
        ]);
    }
}
