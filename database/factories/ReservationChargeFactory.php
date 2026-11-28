<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ChargeCategory;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\ReservationCharge;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReservationCharge>
 */
class ReservationChargeFactory extends Factory
{
    /**
     * The reservation and the user are created for the same hotel as the charge, so a factory never mixes tenants.
     * Creating a charge here does not update the reservation's totals; use RecordReservationChargeAction for that.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'reservation_id' => fn (array $attributes) => Reservation::factory()->state(['hotel_id' => $attributes['hotel_id']]),
            'user_id' => fn (array $attributes) => User::factory()->state(['hotel_id' => $attributes['hotel_id']]),
            'category' => ChargeCategory::RoomService,
            'description' => 'Desayuno a la habitación',
            'quantity' => 1,
            'unit_price' => 280,
            'total_amount' => fn (array $attributes) => round($attributes['quantity'] * $attributes['unit_price'], 2),
            'charged_at' => now(),
            'notes' => null,
        ];
    }
}
