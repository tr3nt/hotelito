<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SpaceBookingStatus;
use App\Models\Hotel;
use App\Models\Space;
use App\Models\SpaceBooking;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SpaceBooking>
 */
class SpaceBookingFactory extends Factory
{
    /**
     * The space and the user are created for the same hotel as the booking, so a factory never mixes tenants.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'space_id' => fn (array $attributes) => Space::factory()->state(['hotel_id' => $attributes['hotel_id']]),
            'guest_id' => null,
            'client_name' => 'Familia López',
            'client_phone' => '55 1234 5678',
            'client_email' => null,
            'event_name' => 'Boda Familia López',
            'event_date' => now()->addWeeks(2)->toDateString(),
            'start_time' => '14:00:00',
            'end_time' => '22:00:00',
            'guests_count' => 60,
            'total_amount' => 8000,
            'status' => SpaceBookingStatus::Pending,
            'notes' => null,
            'created_by' => fn (array $attributes) => User::factory()->state(['hotel_id' => $attributes['hotel_id']]),
        ];
    }

    public function withStatus(SpaceBookingStatus $status): static
    {
        return $this->state(fn (array $attributes) => ['status' => $status]);
    }

    public function between(string $startTime, string $endTime): static
    {
        return $this->state(fn (array $attributes) => ['start_time' => $startTime, 'end_time' => $endTime]);
    }
}
