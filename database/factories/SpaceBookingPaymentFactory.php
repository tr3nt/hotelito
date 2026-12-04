<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Hotel;
use App\Models\SpaceBooking;
use App\Models\SpaceBookingPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SpaceBookingPayment>
 */
class SpaceBookingPaymentFactory extends Factory
{
    /**
     * The event and the user are created for the same hotel as the payment, so a factory never mixes tenants.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'space_booking_id' => fn (array $attributes) => SpaceBooking::factory()->state(['hotel_id' => $attributes['hotel_id']]),
            'method' => PaymentMethod::Transfer,
            'amount' => 2000,
            'paid_at' => now(),
            'notes' => null,
            'received_by' => fn (array $attributes) => User::factory()->state(['hotel_id' => $attributes['hotel_id']]),
        ];
    }
}
