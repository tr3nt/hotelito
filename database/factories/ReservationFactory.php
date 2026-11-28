<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * The room and the guest are created for the same hotel as the reservation, so a factory never mixes tenants.
     * Use between() to set the dates, which also recalculates nights and total.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $checkIn = CarbonImmutable::today()->addDays(fake()->numberBetween(1, 30));
        $nights = fake()->numberBetween(1, 5);
        $nightlyRate = fake()->randomElement([950, 1250, 1650, 2200]);

        return [
            'hotel_id' => Hotel::factory(),
            'code' => 'RES-'.fake()->unique()->numerify('####'),
            'room_id' => fn (array $attributes) => Room::factory()->state(['hotel_id' => $attributes['hotel_id']]),
            'guest_id' => fn (array $attributes) => Guest::factory()->state(['hotel_id' => $attributes['hotel_id']]),
            'check_in_date' => $checkIn->toDateString(),
            'check_out_date' => $checkIn->addDays($nights)->toDateString(),
            'nights' => $nights,
            'adults' => 2,
            'children' => 0,
            'nightly_rate' => $nightlyRate,
            'lodging_amount' => fn (array $attributes) => (float) $attributes['total_amount'] - (float) $attributes['extras_amount'],
            'extras_amount' => 0,
            'total_amount' => $nights * $nightlyRate,
            'paid_amount' => 0,
            'status' => ReservationStatus::Confirmed,
            'source' => ReservationSource::Direct,
            'notes' => null,
        ];
    }

    /**
     * Set the stay dates (Y-m-d) and recalculate nights and total from the nightly rate.
     */
    public function between(string $checkIn, string $checkOut): static
    {
        return $this->state(function (array $attributes) use ($checkIn, $checkOut): array {
            $nights = (int) CarbonImmutable::parse($checkIn)->diffInDays(CarbonImmutable::parse($checkOut));

            return [
                'check_in_date' => $checkIn,
                'check_out_date' => $checkOut,
                'nights' => $nights,
                'total_amount' => $nights * (float) $attributes['nightly_rate'],
                'lodging_amount' => $nights * (float) $attributes['nightly_rate'],
                'extras_amount' => 0,
            ];
        });
    }

    public function withStatus(ReservationStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
        ]);
    }
}
