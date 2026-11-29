<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReservationManagementTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $ownerA;

    private User $ownerB;

    private Room $roomA;

    private Guest $guestA;

    protected function setUp(): void
    {
        parent::setUp();

        // Saturday 28/11/2026, 10:00 in Mexico City.
        $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);
        $this->ownerA = User::factory()->for($this->hotelA)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->create();

        $roomType = RoomType::factory()->for($this->hotelA)->create(['name' => 'Habitación Estándar', 'base_price' => 950]);
        $this->roomA = Room::factory()->for($this->hotelA)->create(['room_type_id' => $roomType->id, 'name' => '101']);
        $this->guestA = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Ana Sofía', 'last_name' => 'Ramírez Cruz']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(?Room $room = null, ?Guest $guest = null, array $overrides = []): array
    {
        return [
            'room_id' => ($room ?? $this->roomA)->id,
            'guest_id' => ($guest ?? $this->guestA)->id,
            'check_in_date' => '2026-12-01',
            'check_out_date' => '2026-12-04',
            'adults' => 2,
            'children' => 0,
            'nightly_rate' => null,
            'paid_amount' => null,
            'source' => ReservationSource::Direct->value,
            'notes' => null,
            ...$overrides,
        ];
    }

    /**
     * An existing reservation of hotel A in the default room.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function reservationFor(string $checkIn, string $checkOut, ReservationStatus $status = ReservationStatus::Confirmed, array $attributes = []): Reservation
    {
        return Reservation::factory()
            ->for($this->hotelA)
            ->between($checkIn, $checkOut)
            ->withStatus($status)
            ->create(['room_id' => $this->roomA->id, 'guest_id' => $this->guestA->id, ...$attributes]);
    }

    private function roomOfHotelB(): Room
    {
        return Room::factory()->for($this->hotelB)->create(['name' => '101']);
    }

    // Access

    public function test_guests_are_redirected_to_login_from_every_reservation_route(): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-03');

        $this->get(route('app.reservations.index'))->assertRedirect(route('login'));
        $this->post(route('app.reservations.store'), [])->assertRedirect(route('login'));
        $this->put(route('app.reservations.update', $reservation), [])->assertRedirect(route('login'));
        $this->patch(route('app.reservations.status.update', $reservation), [])->assertRedirect(route('login'));
        $this->getJson(route('app.reservations.available-rooms'))->assertUnauthorized();
    }

    // Create and update

    public function test_a_reservation_is_created_with_nights_total_code_and_the_base_rate(): void
    {
        $this->actingAs($this->ownerA)
            ->from(route('app.reservations.index'))
            ->post(route('app.reservations.store'), $this->payload())
            ->assertRedirect(route('app.reservations.index'))
            ->assertSessionHas('success', 'Listo, creamos la reserva RES-0001 para «Ana Sofía Ramírez Cruz».');

        $this->assertDatabaseHas('reservations', [
            'hotel_id' => $this->hotelA->id,
            'code' => 'RES-0001',
            'room_id' => $this->roomA->id,
            'guest_id' => $this->guestA->id,
            'check_in_date' => '2026-12-01',
            'check_out_date' => '2026-12-04',
            'nights' => 3,
            'adults' => 2,
            'children' => 0,
            'nightly_rate' => '950.00',
            'total_amount' => '2850.00',
            'paid_amount' => '0.00',
            'status' => 'confirmed',
            'source' => 'direct',
        ]);
    }

    public function test_an_explicit_rate_and_deposit_are_used_when_sent(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.store'), $this->payload(overrides: [
                'nightly_rate' => '1200.50',
                'paid_amount' => '1000',
                'source' => ReservationSource::Whatsapp->value,
                'children' => 1,
                'notes' => 'Llegan tarde.',
            ]))
            ->assertSessionHasNoErrors();

        $reservation = Reservation::query()->firstOrFail();

        $this->assertSame('1200.50', $reservation->nightly_rate);
        $this->assertSame('3601.50', $reservation->total_amount);
        $this->assertSame('1000.00', $reservation->paid_amount);
        $this->assertSame(2601.5, $reservation->balance_due);
        $this->assertSame(ReservationSource::Whatsapp, $reservation->source);
        $this->assertSame(1, $reservation->children);
    }

    public function test_codes_are_consecutive_per_hotel(): void
    {
        $roomB = $this->roomOfHotelB();
        $guestB = Guest::factory()->for($this->hotelB)->create();

        $this->actingAs($this->ownerA);
        $this->post(route('app.reservations.store'), $this->payload())->assertSessionHasNoErrors();
        $this->post(route('app.reservations.store'), $this->payload(overrides: [
            'check_in_date' => '2026-12-10',
            'check_out_date' => '2026-12-11',
        ]))->assertSessionHasNoErrors();

        $this->actingAs($this->ownerB);
        $this->post(route('app.reservations.store'), $this->payload($roomB, $guestB))->assertSessionHasNoErrors();

        $this->assertSame(
            ['RES-0001', 'RES-0002'],
            Reservation::query()->withoutGlobalScopes()->where('hotel_id', $this->hotelA->id)->orderBy('id')->pluck('code')->all(),
        );
        $this->assertDatabaseHas('reservations', ['hotel_id' => $this->hotelB->id, 'code' => 'RES-0001']);
    }

    public function test_hotel_id_status_and_code_sent_in_the_payload_are_ignored(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.store'), $this->payload(overrides: [
                'hotel_id' => $this->hotelB->id,
                'status' => ReservationStatus::CheckedOut->value,
                'code' => 'HACK-1',
                'nights' => 99,
                'total_amount' => 1,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reservations', [
            'hotel_id' => $this->hotelA->id,
            'code' => 'RES-0001',
            'status' => 'confirmed',
            'nights' => 3,
            'total_amount' => '2850.00',
        ]);
    }

    public function test_a_reservation_can_be_updated_and_totals_are_recalculated_without_touching_the_paid_amount(): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-04', attributes: ['nightly_rate' => 950]);

        $this->actingAs($this->ownerA)
            ->put(route('app.reservations.update', $reservation), $this->payload(overrides: [
                'check_in_date' => '2026-12-01',
                'check_out_date' => '2026-12-06',
                'nightly_rate' => '1000',
                'paid_amount' => '500',
                'adults' => 3,
                'notes' => 'Cama extra',
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Guardamos los cambios de la reserva '.$reservation->code.'.');

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'code' => $reservation->code,
            'nights' => 5,
            'nightly_rate' => '1000.00',
            'total_amount' => '5000.00',
            // The amount sent while editing is ignored: payments are the only way to change it.
            'paid_amount' => '0.00',
            'adults' => 3,
            'notes' => 'Cama extra',
        ]);
    }

    public function test_a_reservation_can_move_to_another_room_and_takes_its_base_rate(): void
    {
        $suiteType = RoomType::factory()->for($this->hotelA)->create(['base_price' => 1650]);
        $suite = Room::factory()->for($this->hotelA)->create(['room_type_id' => $suiteType->id, 'name' => '201']);
        $reservation = $this->reservationFor('2026-12-01', '2026-12-03');

        $this->actingAs($this->ownerA)
            ->put(route('app.reservations.update', $reservation), $this->payload($suite, overrides: [
                'check_in_date' => '2026-12-01',
                'check_out_date' => '2026-12-03',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'room_id' => $suite->id,
            'nightly_rate' => '1650.00',
            'total_amount' => '3300.00',
        ]);
    }

    public function test_a_closed_reservation_cannot_be_edited(): void
    {
        $reservation = $this->reservationFor('2026-11-20', '2026-11-22', ReservationStatus::CheckedOut);

        $this->actingAs($this->ownerA)
            ->putJson(route('app.reservations.update', $reservation), $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'Esta reserva ya está cerrada y no se puede editar.']);
    }

    // Validation

    public function test_creating_a_reservation_without_data_shows_each_required_message(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.store'), [])
            ->assertSessionHasErrors([
                'room_id' => 'Elige la habitación.',
                'guest_id' => 'Elige al huésped.',
                'check_in_date' => 'Elige la fecha de entrada.',
                'check_out_date' => 'Elige la fecha de salida.',
                'adults' => 'Indica cuántos adultos se hospedan.',
                'source' => 'Elige cómo llegó la reserva.',
            ]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidReservationInputs(): array
    {
        return [
            'check-out on the check-in day' => [['check_out_date' => '2026-12-01'], 'check_out_date', 'La fecha de salida debe ser posterior a la de entrada.'],
            'check-out before check-in' => [['check_out_date' => '2026-11-30'], 'check_out_date', 'La fecha de salida debe ser posterior a la de entrada.'],
            'malformed date' => [['check_in_date' => '01/12/2026'], 'check_in_date', 'La fecha de entrada no es válida.'],
            'no adults' => [['adults' => 0], 'adults', 'Debe haber al menos 1 adulto.'],
            'negative children' => [['children' => -1], 'children', 'El número de niños no puede ser negativo.'],
            'negative deposit' => [['paid_amount' => -50], 'paid_amount', 'El monto pagado no puede ser negativo.'],
            'negative rate' => [['nightly_rate' => -1], 'nightly_rate', 'La tarifa por noche no puede ser negativa.'],
            'rate with three decimals' => [['nightly_rate' => '10.555'], 'nightly_rate', 'La tarifa por noche solo puede tener hasta 2 decimales.'],
            'unknown source' => [['source' => 'paloma'], 'source', 'El origen elegido no es válido. Elige uno de la lista.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidReservationInputs')]
    public function test_invalid_values_are_rejected_with_a_friendly_message(array $input, string $field, string $message): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.store'), $this->payload(overrides: $input))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_a_deposit_larger_than_the_total_is_rejected(): void
    {
        $this->actingAs($this->ownerA)
            ->postJson(route('app.reservations.store'), $this->payload(overrides: ['paid_amount' => '2851']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_amount' => 'El anticipo no puede ser mayor al total de la reserva.']);
    }

    // Anti-overbooking

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function overlappingStays(): array
    {
        return [
            'same dates' => ['2026-12-01', '2026-12-04'],
            'inside the existing stay' => ['2026-12-02', '2026-12-03'],
            'around the existing stay' => ['2026-11-29', '2026-12-10'],
            'overlapping the start' => ['2026-11-29', '2026-12-02'],
            'overlapping the end' => ['2026-12-03', '2026-12-08'],
            'one night in the last night' => ['2026-12-03', '2026-12-04'],
        ];
    }

    #[DataProvider('overlappingStays')]
    public function test_a_stay_that_overlaps_a_confirmed_reservation_is_rejected(string $checkIn, string $checkOut): void
    {
        $this->reservationFor('2026-12-01', '2026-12-04', ReservationStatus::Confirmed);

        $this->actingAs($this->ownerA)
            ->postJson(route('app.reservations.store'), $this->payload(overrides: ['check_in_date' => $checkIn, 'check_out_date' => $checkOut]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_id' => 'La habitación ya está reservada en las fechas seleccionadas.']);

        $this->assertDatabaseCount('reservations', 1);
    }

    /**
     * @return array<string, array{0: ReservationStatus}>
     */
    public static function blockingStatuses(): array
    {
        return [
            'pending' => [ReservationStatus::Pending],
            'confirmed' => [ReservationStatus::Confirmed],
            'checked in' => [ReservationStatus::CheckedIn],
        ];
    }

    #[DataProvider('blockingStatuses')]
    public function test_every_status_that_holds_the_room_blocks_overlapping_stays(ReservationStatus $status): void
    {
        $this->reservationFor('2026-12-01', '2026-12-04', $status);

        $this->actingAs($this->ownerA)
            ->postJson(route('app.reservations.store'), $this->payload(overrides: ['check_in_date' => '2026-12-02', 'check_out_date' => '2026-12-05']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('room_id');
    }

    /**
     * @return array<string, array{0: ReservationStatus}>
     */
    public static function releasingStatuses(): array
    {
        return [
            'cancelled' => [ReservationStatus::Cancelled],
            'no show' => [ReservationStatus::NoShow],
            'checked out' => [ReservationStatus::CheckedOut],
        ];
    }

    #[DataProvider('releasingStatuses')]
    public function test_dates_of_a_reservation_that_no_longer_holds_the_room_can_be_booked(ReservationStatus $status): void
    {
        $this->reservationFor('2026-12-01', '2026-12-04', $status);

        $this->actingAs($this->ownerA)
            ->postJson(route('app.reservations.store'), $this->payload())
            ->assertRedirect();

        $this->assertDatabaseCount('reservations', 2);
    }

    public function test_a_stay_can_start_on_the_day_another_one_ends(): void
    {
        $this->reservationFor('2026-12-01', '2026-12-04');

        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.store'), $this->payload(overrides: [
                'check_in_date' => '2026-12-04',
                'check_out_date' => '2026-12-06',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('reservations', 2);
    }

    public function test_a_stay_can_end_on_the_day_another_one_starts(): void
    {
        $this->reservationFor('2026-12-04', '2026-12-06');

        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.store'), $this->payload(overrides: [
                'check_in_date' => '2026-12-01',
                'check_out_date' => '2026-12-04',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('reservations', 2);
    }

    public function test_other_rooms_are_not_affected_by_a_reservation(): void
    {
        $this->reservationFor('2026-12-01', '2026-12-04');
        $otherRoom = Room::factory()->for($this->hotelA)->create(['name' => '102']);

        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.store'), $this->payload($otherRoom))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('reservations', 2);
    }

    public function test_an_inactive_or_out_of_service_room_cannot_be_booked(): void
    {
        $inactive = Room::factory()->for($this->hotelA)->inactive()->create(['name' => '102']);
        $outOfService = Room::factory()->for($this->hotelA)->withStatus(RoomStatus::OutOfService)->create(['name' => '103']);

        $this->actingAs($this->ownerA);

        foreach ([$inactive, $outOfService] as $room) {
            $this->postJson(route('app.reservations.store'), $this->payload($room))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['room_id' => 'La habitación no está disponible porque está inactiva o fuera de servicio.']);
        }

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_a_room_in_cleaning_or_maintenance_can_still_be_booked_for_other_dates(): void
    {
        $this->roomA->update(['status' => RoomStatus::Cleaning]);

        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.store'), $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_updating_a_reservation_into_an_occupied_range_is_rejected(): void
    {
        $this->reservationFor('2026-12-01', '2026-12-04');
        $movable = $this->reservationFor('2026-12-10', '2026-12-12');

        $this->actingAs($this->ownerA)
            ->putJson(route('app.reservations.update', $movable), $this->payload(overrides: [
                'check_in_date' => '2026-12-03',
                'check_out_date' => '2026-12-06',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_id' => 'La habitación ya está reservada en las fechas seleccionadas.']);

        $this->assertDatabaseHas('reservations', ['id' => $movable->id, 'check_in_date' => '2026-12-10']);
    }

    public function test_a_reservation_can_be_extended_without_conflicting_with_itself(): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-04');

        $this->actingAs($this->ownerA)
            ->put(route('app.reservations.update', $reservation), $this->payload(overrides: [
                'check_in_date' => '2026-12-02',
                'check_out_date' => '2026-12-05',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'check_in_date' => '2026-12-02', 'nights' => 3]);
    }

    public function test_cancelling_a_reservation_frees_its_dates_for_a_new_booking(): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-04');

        $this->actingAs($this->ownerA);

        $this->postJson(route('app.reservations.store'), $this->payload())->assertUnprocessable();

        $this->patch(route('app.reservations.status.update', $reservation), ['status' => 'cancelled'])
            ->assertSessionHas('success', 'Cancelamos la reserva '.$reservation->code.'. Las fechas quedaron libres.');

        $this->post(route('app.reservations.store'), $this->payload())->assertSessionHasNoErrors();
    }

    // Available rooms

    public function test_the_available_rooms_endpoint_lists_only_free_bookable_rooms_with_their_base_rate(): void
    {
        $free = Room::factory()->for($this->hotelA)->create(['name' => '102']);
        Room::factory()->for($this->hotelA)->inactive()->create(['name' => '103']);
        Room::factory()->for($this->hotelA)->withStatus(RoomStatus::OutOfService)->create(['name' => '104']);
        $this->reservationFor('2026-12-02', '2026-12-03');

        $this->actingAs($this->ownerA)
            ->getJson(route('app.reservations.available-rooms', ['check_in_date' => '2026-12-01', 'check_out_date' => '2026-12-04']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $free->id)
            ->assertJsonPath('data.0.name', '102')
            ->assertJsonPath('data.0.base_price', (int) $free->roomType->base_price)
            ->assertJsonPath('data.0.room_type_name', $free->roomType->name);
    }

    public function test_a_room_is_available_for_the_day_a_stay_ends_and_the_day_another_starts(): void
    {
        $this->reservationFor('2026-12-01', '2026-12-04');
        $this->reservationFor('2026-12-06', '2026-12-08');

        $this->actingAs($this->ownerA)
            ->getJson(route('app.reservations.available-rooms', ['check_in_date' => '2026-12-04', 'check_out_date' => '2026-12-06']))
            ->assertJsonCount(1, 'data');
    }

    public function test_the_available_rooms_endpoint_can_ignore_the_reservation_being_edited(): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-04');
        $query = ['check_in_date' => '2026-12-02', 'check_out_date' => '2026-12-03'];

        $this->actingAs($this->ownerA);

        $this->getJson(route('app.reservations.available-rooms', $query))->assertJsonCount(0, 'data');
        $this->getJson(route('app.reservations.available-rooms', [...$query, 'ignore_reservation_id' => $reservation->id]))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->roomA->id);
    }

    public function test_the_available_rooms_endpoint_validates_the_dates(): void
    {
        $this->actingAs($this->ownerA)
            ->getJson(route('app.reservations.available-rooms', ['check_in_date' => '2026-12-04', 'check_out_date' => '2026-12-04']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['check_out_date' => 'La fecha de salida debe ser posterior a la de entrada.']);

        $this->getJson(route('app.reservations.available-rooms'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['check_in_date' => 'Elige la fecha de entrada.']);
    }

    // Status flow

    public function test_a_pending_reservation_can_be_confirmed(): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-04', ReservationStatus::Pending);

        $this->actingAs($this->ownerA)
            ->patch(route('app.reservations.status.update', $reservation), ['status' => 'confirmed'])
            ->assertSessionHas('success', 'La reserva '.$reservation->code.' quedó confirmada.');

        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);
    }

    public function test_check_in_records_the_arrival_time(): void
    {
        $reservation = $this->reservationFor('2026-11-28', '2026-11-30');

        $this->actingAs($this->ownerA)
            ->patch(route('app.reservations.status.update', $reservation), ['status' => 'checked_in'])
            ->assertSessionHas('success', 'Hicimos el check-in de «Ana Sofía Ramírez Cruz» en la habitación «101».');

        $fresh = $reservation->fresh();

        $this->assertSame(ReservationStatus::CheckedIn, $fresh->status);
        $this->assertTrue($fresh->checked_in_at->equalTo(now()));
        $this->assertNull($fresh->checked_out_at);
    }

    public function test_check_out_records_the_departure_time_and_sends_the_room_to_cleaning(): void
    {
        $reservation = $this->reservationFor('2026-11-26', '2026-11-28', ReservationStatus::CheckedIn);
        $this->assertSame(RoomStatus::Available, $this->roomA->fresh()->status);

        $this->actingAs($this->ownerA)
            ->patch(route('app.reservations.status.update', $reservation), ['status' => 'checked_out'])
            ->assertSessionHas('success', 'Hicimos el check-out de «Ana Sofía Ramírez Cruz». La habitación «101» pasó a limpieza.');

        $fresh = $reservation->fresh();

        $this->assertSame(ReservationStatus::CheckedOut, $fresh->status);
        $this->assertTrue($fresh->checked_out_at->equalTo(now()));
        $this->assertSame(RoomStatus::Cleaning, $this->roomA->fresh()->status);
    }

    public function test_cancelling_or_marking_no_show_does_not_touch_the_room_status(): void
    {
        $cancelled = $this->reservationFor('2026-12-01', '2026-12-02');
        $noShow = $this->reservationFor('2026-12-05', '2026-12-06');

        $this->actingAs($this->ownerA);
        $this->patch(route('app.reservations.status.update', $cancelled), ['status' => 'cancelled']);
        $this->patch(route('app.reservations.status.update', $noShow), ['status' => 'no_show'])
            ->assertSessionHas('success', 'Marcamos la reserva '.$noShow->code.' como «No se presentó». Las fechas quedaron libres.');

        $this->assertSame(ReservationStatus::Cancelled, $cancelled->fresh()->status);
        $this->assertSame(ReservationStatus::NoShow, $noShow->fresh()->status);
        $this->assertSame(RoomStatus::Available, $this->roomA->fresh()->status);
    }

    /**
     * @return array<string, array{0: ReservationStatus, 1: string}>
     */
    public static function forbiddenTransitions(): array
    {
        return [
            'pending to checked in' => [ReservationStatus::Pending, 'checked_in'],
            'confirmed to checked out' => [ReservationStatus::Confirmed, 'checked_out'],
            'checked in to cancelled' => [ReservationStatus::CheckedIn, 'cancelled'],
            'checked out to confirmed' => [ReservationStatus::CheckedOut, 'confirmed'],
            'cancelled to confirmed' => [ReservationStatus::Cancelled, 'confirmed'],
            'no show to checked in' => [ReservationStatus::NoShow, 'checked_in'],
        ];
    }

    #[DataProvider('forbiddenTransitions')]
    public function test_invalid_status_transitions_are_rejected(ReservationStatus $from, string $to): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-04', $from);

        $this->actingAs($this->ownerA)
            ->patchJson(route('app.reservations.status.update', $reservation), ['status' => $to])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame($from, $reservation->fresh()->status);
    }

    public function test_the_status_must_be_a_known_value(): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-04');

        $this->actingAs($this->ownerA)
            ->patch(route('app.reservations.status.update', $reservation), ['status' => 'volando'])
            ->assertSessionHasErrors(['status' => 'El estado elegido no es válido. Elige uno de la lista.']);
    }

    // Calendar and list

    public function test_the_calendar_defaults_to_fourteen_days_starting_two_days_before_today(): void
    {
        $this->actingAs($this->ownerA)
            ->get(route('app.reservations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Reservations/Index')
                ->where('today', '2026-11-28')
                ->where('calendar.start_date', '2026-11-26')
                ->where('calendar.end_date', '2026-12-10')
                ->where('calendar.days', 14)
                ->has('statuses', 6)
                ->has('sources', 6)
                ->where('filters.view', 'calendar'));
    }

    public function test_the_calendar_shows_active_rooms_and_the_reservations_of_the_visible_range(): void
    {
        Room::factory()->for($this->hotelA)->inactive()->create(['name' => '999']);
        $inside = $this->reservationFor('2026-11-27', '2026-11-29', ReservationStatus::CheckedIn);
        $this->reservationFor('2026-12-10', '2026-12-12');
        $this->reservationFor('2026-11-20', '2026-11-26', ReservationStatus::CheckedOut);
        $this->reservationFor('2026-11-30', '2026-12-01', ReservationStatus::Cancelled);

        $this->actingAs($this->ownerA)
            ->get(route('app.reservations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('rooms', 1)
                ->where('rooms.0.name', '101')
                ->has('calendarReservations', 1)
                ->where('calendarReservations.0.id', $inside->id)
                ->where('calendarReservations.0.guest.full_name', 'Ana Sofía Ramírez Cruz')
                ->where('calendarReservations.0.room.name', '101')
                ->where('calendarReservations.0.status', 'checked_in')
                ->where('calendarReservations.0.status_label', 'Hospedado')
                ->where('calendarReservations.0.total_amount', (int) $inside->total_amount));
    }

    public function test_the_calendar_can_be_moved_with_a_start_date(): void
    {
        $this->reservationFor('2026-12-12', '2026-12-14');

        $this->actingAs($this->ownerA)
            ->get(route('app.reservations.index', ['start_date' => '2026-12-10']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('calendar.start_date', '2026-12-10')
                ->where('calendar.end_date', '2026-12-24')
                ->has('calendarReservations', 1));
    }

    public function test_an_invalid_start_date_falls_back_to_the_default_range(): void
    {
        $this->actingAs($this->ownerA);

        foreach (['2026-13-45', 'mañana', '1999-01-01', '2026-12-10 10:00'] as $value) {
            $this->get(route('app.reservations.index', ['start_date' => $value]))
                ->assertInertia(fn (Assert $page) => $page->where('calendar.start_date', '2026-11-26'));
        }
    }

    public function test_the_reservation_list_can_be_filtered_by_status_and_searched_by_code_or_guest(): void
    {
        $other = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Jorge', 'last_name' => 'Treviño']);
        $ana = $this->reservationFor('2026-12-01', '2026-12-02', attributes: ['code' => 'RES-0001']);
        $jorge = $this->reservationFor('2026-12-05', '2026-12-06', ReservationStatus::Pending, ['code' => 'RES-0002', 'guest_id' => $other->id]);

        $this->actingAs($this->ownerA);

        $this->get(route('app.reservations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('reservations', 2)
                ->where('reservations.0.id', $jorge->id)
                ->where('pagination.total', 2));

        $this->get(route('app.reservations.index', ['status' => 'pending']))
            ->assertInertia(fn (Assert $page) => $page->has('reservations', 1)->where('reservations.0.id', $jorge->id)->where('filters.status', 'pending'));

        $this->get(route('app.reservations.index', ['search' => 'RES-0001']))
            ->assertInertia(fn (Assert $page) => $page->has('reservations', 1)->where('reservations.0.id', $ana->id));

        $this->get(route('app.reservations.index', ['search' => 'treviño']))
            ->assertInertia(fn (Assert $page) => $page->has('reservations', 1)->where('reservations.0.id', $jorge->id));

        $this->get(route('app.reservations.index', ['status' => 'confirmed', 'search' => 'treviño']))
            ->assertInertia(fn (Assert $page) => $page->has('reservations', 0));
    }

    public function test_the_reservation_list_is_paginated_by_fifteen(): void
    {
        Reservation::factory()->count(17)->for($this->hotelA)->create(['room_id' => $this->roomA->id, 'guest_id' => $this->guestA->id]);

        $this->actingAs($this->ownerA)
            ->get(route('app.reservations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('reservations', 15)
                ->where('pagination.last_page', 2)
                ->where('pagination.total', 17));
    }

    public function test_reservations_of_an_archived_guest_stay_visible(): void
    {
        $this->reservationFor('2026-12-01', '2026-12-02');
        $this->guestA->delete();

        $this->actingAs($this->ownerA)
            ->get(route('app.reservations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('reservations', 1)
                ->where('reservations.0.guest.full_name', 'Ana Sofía Ramírez Cruz'));
    }

    // Guest history

    public function test_the_guest_history_lists_their_stays_newest_first(): void
    {
        $old = $this->reservationFor('2026-10-01', '2026-10-03', ReservationStatus::CheckedOut);
        $new = $this->reservationFor('2026-12-01', '2026-12-03');
        $otherGuest = Guest::factory()->for($this->hotelA)->create();
        Reservation::factory()->for($this->hotelA)->create(['room_id' => $this->roomA->id, 'guest_id' => $otherGuest->id]);

        $this->actingAs($this->ownerA)
            ->getJson(route('app.guests.stays', $this->guestA))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $new->id)
            ->assertJsonPath('data.1.id', $old->id)
            ->assertJsonPath('data.0.room.name', '101')
            ->assertJsonPath('data.0.check_in_date', '2026-12-01')
            ->assertJsonPath('data.0.status_label', 'Confirmada')
            ->assertJsonPath('data.0.total_amount', (int) $new->total_amount);
    }

    public function test_a_hotel_cannot_read_the_history_of_a_guest_of_another_hotel(): void
    {
        $this->reservationFor('2026-12-01', '2026-12-03');

        $this->actingAs($this->ownerB)
            ->getJson(route('app.guests.stays', $this->guestA))
            ->assertNotFound();
    }

    // Tenant isolation

    public function test_a_hotel_does_not_see_the_reservations_of_another_hotel(): void
    {
        $this->reservationFor('2026-11-28', '2026-11-30', ReservationStatus::CheckedIn);

        $this->actingAs($this->ownerB)
            ->get(route('app.reservations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('rooms', 0)
                ->has('calendarReservations', 0)
                ->has('reservations', 0)
                ->where('pagination.total', 0));

        $this->get(route('app.reservations.index', ['search' => 'Ramírez']))
            ->assertInertia(fn (Assert $page) => $page->has('reservations', 0));
    }

    public function test_a_hotel_gets_404_when_it_tries_to_change_a_reservation_of_another_hotel(): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-04');
        $roomB = $this->roomOfHotelB();
        $guestB = Guest::factory()->for($this->hotelB)->create();

        $this->actingAs($this->ownerB);

        $this->put(route('app.reservations.update', $reservation), $this->payload($roomB, $guestB))->assertNotFound();
        $this->patch(route('app.reservations.status.update', $reservation), ['status' => 'cancelled'])->assertNotFound();

        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'status' => 'confirmed', 'room_id' => $this->roomA->id]);
    }

    public function test_a_hotel_cannot_book_a_room_or_guest_of_another_hotel(): void
    {
        $roomB = $this->roomOfHotelB();
        $guestB = Guest::factory()->for($this->hotelB)->create();

        $this->actingAs($this->ownerB);

        $this->postJson(route('app.reservations.store'), $this->payload($this->roomA, $guestB))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_id' => 'La habitación elegida no existe en tu hotel. Elige una de la lista.'])
            ->assertJsonMissingValidationErrors('guest_id');

        $this->postJson(route('app.reservations.store'), $this->payload($roomB, $this->guestA))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['guest_id' => 'El huésped elegido no existe en tu hotel. Búscalo de nuevo en la lista.'])
            ->assertJsonMissingValidationErrors('room_id');

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_a_hotel_cannot_move_its_reservation_to_a_room_or_guest_of_another_hotel(): void
    {
        $roomB = $this->roomOfHotelB();
        $guestB = Guest::factory()->for($this->hotelB)->create();
        $reservation = Reservation::factory()->for($this->hotelB)->create(['room_id' => $roomB->id, 'guest_id' => $guestB->id]);

        $this->actingAs($this->ownerB)
            ->putJson(route('app.reservations.update', $reservation), $this->payload($this->roomA, $this->guestA))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_id', 'guest_id']);

        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'room_id' => $roomB->id, 'guest_id' => $guestB->id]);
    }

    public function test_an_archived_guest_cannot_be_booked(): void
    {
        $this->guestA->delete();

        $this->actingAs($this->ownerA)
            ->postJson(route('app.reservations.store'), $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('guest_id');
    }

    public function test_reservations_of_another_hotel_do_not_block_the_same_room_number(): void
    {
        $roomB = $this->roomOfHotelB();
        $guestB = Guest::factory()->for($this->hotelB)->create();
        $this->reservationFor('2026-12-01', '2026-12-04');

        $this->actingAs($this->ownerB)
            ->post(route('app.reservations.store'), $this->payload($roomB, $guestB))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('reservations', 2);
    }

    public function test_the_available_rooms_endpoint_only_returns_rooms_and_reservations_of_the_hotel(): void
    {
        $roomB = $this->roomOfHotelB();
        $reservationOfA = $this->reservationFor('2026-12-01', '2026-12-04');
        $query = ['check_in_date' => '2026-12-02', 'check_out_date' => '2026-12-03'];

        $this->actingAs($this->ownerB);

        $this->getJson(route('app.reservations.available-rooms', $query))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $roomB->id);

        $this->getJson(route('app.reservations.available-rooms', [...$query, 'ignore_reservation_id' => $reservationOfA->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ignore_reservation_id');
    }

    // Rooms with reservations

    public function test_a_room_with_reservations_cannot_be_deleted(): void
    {
        $this->reservationFor('2026-12-01', '2026-12-04');

        $this->actingAs($this->ownerA)
            ->delete(route('app.rooms.destroy', $this->roomA))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('rooms', ['id' => $this->roomA->id]);
    }

    // Dashboard

    public function test_the_dashboard_shows_todays_arrivals_departures_and_occupancy(): void
    {
        $room102 = Room::factory()->for($this->hotelA)->create(['name' => '102']);
        $room103 = Room::factory()->for($this->hotelA)->create(['name' => '103']);
        Room::factory()->for($this->hotelA)->withStatus(RoomStatus::OutOfService)->create(['name' => '104']);

        // Arrives today.
        $arrival = $this->reservationFor('2026-11-28', '2026-11-30', ReservationStatus::Confirmed);
        // Leaves today.
        $departure = Reservation::factory()->for($this->hotelA)->between('2026-11-26', '2026-11-28')->withStatus(ReservationStatus::CheckedIn)
            ->create(['room_id' => $room102->id, 'guest_id' => $this->guestA->id]);
        // Staying tonight, arrived yesterday.
        Reservation::factory()->for($this->hotelA)->between('2026-11-27', '2026-11-29')->withStatus(ReservationStatus::CheckedIn)
            ->create(['room_id' => $room103->id, 'guest_id' => $this->guestA->id]);
        // Does not count: cancelled arrival today and a stay of another hotel.
        Reservation::factory()->for($this->hotelA)->between('2026-11-28', '2026-11-29')->withStatus(ReservationStatus::Cancelled)
            ->create(['room_id' => $room102->id, 'guest_id' => $this->guestA->id]);
        Reservation::factory()->for($this->hotelB)->between('2026-11-28', '2026-11-29')->create();

        $this->actingAs($this->ownerA)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.check_ins_today', 1)
                // Rooms 101 (arrives today) and 103 (staying) are occupied; 102 leaves today. 104 is out of service.
                ->where('stats.occupied_rooms', 2)
                ->where('stats.occupancy_percent', 67)
                ->has('arrivals', 1)
                ->where('arrivals.0.id', $arrival->id)
                ->where('arrivals.0.guest.full_name', 'Ana Sofía Ramírez Cruz')
                ->where('arrivals.0.room.name', '101')
                ->has('departures', 1)
                ->where('departures.0.id', $departure->id));
    }

    public function test_the_dashboard_shows_zero_occupancy_without_rooms(): void
    {
        $this->actingAs($this->ownerB)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.occupancy_percent', 0)
                ->where('stats.check_ins_today', 0)
                ->has('arrivals', 0)
                ->has('departures', 0));
    }

    // Model and enums

    public function test_balance_due_is_the_total_minus_what_was_paid(): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-03', attributes: ['total_amount' => 1900, 'paid_amount' => 500.25]);

        $this->assertSame(1399.75, $reservation->balance_due);
    }

    public function test_only_pending_confirmed_and_checked_in_block_availability(): void
    {
        $blocking = array_filter(ReservationStatus::cases(), fn (ReservationStatus $status) => $status->blocksAvailability());

        $this->assertEqualsCanonicalizing(
            [ReservationStatus::Pending, ReservationStatus::Confirmed, ReservationStatus::CheckedIn],
            array_values($blocking),
        );
    }

    public function test_reservation_enums_expose_label_color_and_options(): void
    {
        $this->assertSame('Hospedado', ReservationStatus::CheckedIn->label());
        $this->assertSame(
            ['warning', 'info', 'success', 'grey', 'error', 'error'],
            array_map(fn (ReservationStatus $status) => $status->color(), ReservationStatus::cases()),
        );
        $this->assertSame(
            ['value' => 'no_show', 'label' => 'No se presentó', 'color' => 'error'],
            ReservationStatus::options()[5],
        );
        $this->assertSame(
            [
                ['value' => 'direct', 'label' => 'Directa / Mostrador'],
                ['value' => 'whatsapp', 'label' => 'WhatsApp'],
                ['value' => 'phone', 'label' => 'Teléfono'],
                ['value' => 'booking', 'label' => 'Booking.com'],
                ['value' => 'airbnb', 'label' => 'Airbnb'],
                ['value' => 'other', 'label' => 'Otro'],
            ],
            ReservationSource::options(),
        );
    }

    // Room readiness shown with the reservation

    public function test_each_reservation_tells_the_physical_state_of_its_room(): void
    {
        $room = Room::factory()->for($this->hotelA)->create(['name' => '301', 'status' => RoomStatus::Maintenance, 'notes' => 'La regadera gotea.']);
        $this->reservationFor('2026-12-01', '2026-12-03', attributes: ['room_id' => $room->id]);

        $this->actingAs($this->ownerA)
            ->get(route('app.reservations.index', ['view' => 'list']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('reservations.0.room.status', 'maintenance')
                ->where('reservations.0.room.status_label', 'Mantenimiento')
                ->where('reservations.0.room.status_color', 'error')
                ->where('reservations.0.room.status_icon', 'mdi-wrench-outline')
                ->where('reservations.0.room.notes', 'La regadera gotea.'));
    }

    public function test_the_room_state_is_current_once_the_room_is_ready_again(): void
    {
        $room = Room::factory()->for($this->hotelA)->create(['name' => '302', 'status' => RoomStatus::Cleaning]);
        $this->reservationFor('2026-12-01', '2026-12-03', attributes: ['room_id' => $room->id]);

        $this->actingAs($this->ownerA)
            ->get(route('app.reservations.index', ['view' => 'list']))
            ->assertInertia(fn (Assert $page) => $page->where('reservations.0.room.status', 'cleaning'));

        $room->update(['status' => RoomStatus::Available]);

        $this->get(route('app.reservations.index', ['view' => 'list']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('reservations.0.room.status', 'available')
                ->where('reservations.0.room.status_label', 'Limpia / Lista'));
    }
}
