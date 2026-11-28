<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ChargeCategory;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\ReservationCharge;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReservationChargesTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $owner;

    private User $manager;

    private User $receptionist;

    private User $housekeeper;

    private User $ownerB;

    private Room $room;

    private Guest $guest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);

        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create();
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->housekeeper = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();

        $roomType = RoomType::factory()->for($this->hotelA)->create(['base_price' => 1000, 'max_guests' => 2]);
        $this->room = Room::factory()->for($this->hotelA)->create(['room_type_id' => $roomType->id, 'name' => '101']);
        $this->guest = Guest::factory()->for($this->hotelA)->create();
    }

    /**
     * A 3-night stay of $1,000 per night: lodging $3,000.
     */
    private function reservation(ReservationStatus $status = ReservationStatus::CheckedIn, ?Hotel $hotel = null): Reservation
    {
        if ($hotel !== null && ! $hotel->is($this->hotelA)) {
            $roomType = RoomType::factory()->for($hotel)->create(['base_price' => 1000]);
            $room = Room::factory()->for($hotel)->create(['room_type_id' => $roomType->id]);
            $guest = Guest::factory()->for($hotel)->create();
        } else {
            $room = $this->room;
            $guest = $this->guest;
        }

        return Reservation::factory()
            ->for($hotel ?? $this->hotelA)
            ->state(['nightly_rate' => 1000])
            ->between('2026-11-27', '2026-11-30')
            ->withStatus($status)
            ->create(['room_id' => $room->id, 'guest_id' => $guest->id]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'category' => 'room_service',
            'description' => '2 chilaquiles y 2 cafés',
            'quantity' => 1,
            'unit_price' => 280,
            'notes' => 'A la habitación a las 9:00.',
            ...$overrides,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function updatePayload(Reservation $reservation, array $overrides = []): array
    {
        return [
            'room_id' => $reservation->room_id,
            'guest_id' => $reservation->guest_id,
            'check_in_date' => $reservation->check_in_date->toDateString(),
            'check_out_date' => $reservation->check_out_date->toDateString(),
            'adults' => 2,
            'children' => 0,
            'source' => 'direct',
            ...$overrides,
        ];
    }

    // Adding charges

    /**
     * @return array<string, array{UserRole}>
     */
    public static function frontDeskRoles(): array
    {
        return [
            'owner' => [UserRole::Owner],
            'manager' => [UserRole::Manager],
            'receptionist' => [UserRole::Receptionist],
        ];
    }

    #[DataProvider('frontDeskRoles')]
    public function test_the_front_desk_can_charge_extras_without_touching_the_lodging(UserRole $role): void
    {
        $reservation = $this->reservation();
        $user = User::factory()->for($this->hotelA)->role($role)->create();

        $this->actingAs($user)
            ->post(route('app.reservations.charges.store', $reservation), $this->payload(['quantity' => 3, 'unit_price' => 19.99]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Listo, cargamos «2 chilaquiles y 2 cafés» por $59.97 MXN a la reserva '.$reservation->code.'.');

        $charge = ReservationCharge::query()->firstOrFail();

        $this->assertSame($this->hotelA->id, $charge->hotel_id);
        $this->assertSame($reservation->id, $charge->reservation_id);
        $this->assertSame($user->id, $charge->user_id);
        $this->assertSame(ChargeCategory::RoomService, $charge->category);
        $this->assertSame(3, $charge->quantity);
        $this->assertSame('19.99', $charge->unit_price);
        $this->assertSame('59.97', $charge->total_amount);
        $this->assertTrue($charge->charged_at->isSameAs('Y-m-d H:i', now()));

        $reservation->refresh();

        $this->assertSame('3000.00', $reservation->lodging_amount);
        $this->assertSame('59.97', $reservation->extras_amount);
        $this->assertSame('3059.97', $reservation->total_amount);
        $this->assertEqualsWithDelta(3059.97, $reservation->balance_due, 0.001);
    }

    public function test_extras_add_up_and_the_balance_includes_them(): void
    {
        $reservation = $this->reservation();

        $this->actingAs($this->receptionist);
        $this->post(route('app.reservations.charges.store', $reservation), $this->payload(['unit_price' => 280]));
        $this->post(route('app.reservations.charges.store', $reservation), $this->payload(['category' => 'bar', 'description' => 'Botella de vino', 'unit_price' => 520]));
        $this->post(route('app.reservations.charges.store', $reservation), $this->payload(['category' => 'bar', 'description' => 'Cervezas', 'quantity' => 3, 'unit_price' => 65]));

        $reservation->refresh();

        $this->assertSame('995.00', $reservation->extras_amount);
        $this->assertSame('3995.00', $reservation->total_amount);
        $this->assertSame('3000.00', $reservation->lodging_amount);
    }

    public function test_the_subtotal_user_and_hotel_sent_by_the_client_are_ignored(): void
    {
        $reservation = $this->reservation();

        $this->actingAs($this->receptionist)
            ->post(route('app.reservations.charges.store', $reservation), $this->payload([
                'quantity' => 2,
                'unit_price' => 100,
                'total_amount' => 1,
                'user_id' => $this->ownerB->id,
                'hotel_id' => $this->hotelB->id,
                'reservation_id' => 999,
                'extras_amount' => 1,
            ]))
            ->assertSessionHasNoErrors();

        $charge = ReservationCharge::query()->withoutGlobalScopes()->firstOrFail();

        $this->assertSame('200.00', $charge->total_amount);
        $this->assertSame($this->receptionist->id, $charge->user_id);
        $this->assertSame($this->hotelA->id, $charge->hotel_id);
        $this->assertSame($reservation->id, $charge->reservation_id);
        $this->assertSame('200.00', $reservation->fresh()->extras_amount);
    }

    /**
     * @return array<string, array{ReservationStatus, bool}>
     */
    public static function statusesAndAcceptance(): array
    {
        return [
            'pending' => [ReservationStatus::Pending, true],
            'confirmed' => [ReservationStatus::Confirmed, true],
            'checked in' => [ReservationStatus::CheckedIn, true],
            'checked out' => [ReservationStatus::CheckedOut, false],
            'cancelled' => [ReservationStatus::Cancelled, false],
            'no show' => [ReservationStatus::NoShow, false],
        ];
    }

    #[DataProvider('statusesAndAcceptance')]
    public function test_charges_are_only_accepted_on_reservations_that_are_still_alive(ReservationStatus $status, bool $accepted): void
    {
        $reservation = $this->reservation($status);

        $response = $this->actingAs($this->receptionist)
            ->postJson(route('app.reservations.charges.store', $reservation), $this->payload());

        if ($accepted) {
            $response->assertRedirect();
            $this->assertDatabaseCount('reservation_charges', 1);
            $this->assertSame('3280.00', $reservation->fresh()->total_amount);

            return;
        }

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['reservation' => 'No se pueden agregar cargos a una reserva cancelada, finalizada o en la que el huésped no se presentó.']);
        $this->assertDatabaseCount('reservation_charges', 0);
        $this->assertSame('3000.00', $reservation->fresh()->total_amount);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'no category' => [['category' => ''], 'category', 'Elige de qué tipo es el cargo.'],
            'unknown category' => [['category' => 'casino'], 'category', 'El tipo de cargo no es válido. Elige uno de la lista.'],
            'no description' => [['description' => ''], 'description', 'Escribe qué se consumió, por ejemplo «2 chilaquiles y 2 cafés».'],
            'description too long' => [['description' => 'LONG'], 'description', 'La descripción es muy larga, usa máximo 150 caracteres.'],
            'no quantity' => [['quantity' => ''], 'quantity', 'Indica la cantidad.'],
            'quantity of zero' => [['quantity' => 0], 'quantity', 'La cantidad debe ser de al menos 1.'],
            'quantity above 99' => [['quantity' => 100], 'quantity', 'La cantidad no puede ser mayor a 99.'],
            'fractional quantity' => [['quantity' => 1.5], 'quantity', 'La cantidad debe ser un número entero.'],
            'no price' => [['unit_price' => ''], 'unit_price', 'Escribe el precio de cada pieza o servicio.'],
            'price of zero' => [['unit_price' => 0], 'unit_price', 'El precio debe ser mayor a $0.00 MXN.'],
            'negative price' => [['unit_price' => -5], 'unit_price', 'El precio debe ser mayor a $0.00 MXN.'],
            'price is not a number' => [['unit_price' => 'caro'], 'unit_price', 'El precio debe ser un número, por ejemplo 85 u 85.50.'],
            'price with 3 decimals' => [['unit_price' => 1.234], 'unit_price', 'El precio solo puede tener hasta 2 decimales.'],
            'notes too long' => [['notes' => 'LONG'], 'notes', 'Las notas son muy largas, usa máximo 500 caracteres.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_charges_are_rejected_with_a_message_in_spanish(array $overrides, string $field, string $message): void
    {
        $reservation = $this->reservation();

        foreach ($overrides as $key => $value) {
            if ($value === 'LONG') {
                $overrides[$key] = str_repeat('a', $key === 'notes' ? 501 : 151);
            }
        }

        $this->actingAs($this->receptionist)
            ->post(route('app.reservations.charges.store', $reservation), $this->payload($overrides))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('reservation_charges', 0);
        $this->assertSame('3000.00', $reservation->fresh()->total_amount);
    }

    // The folio survives edits

    public function test_editing_notes_keeps_the_charges_and_the_total(): void
    {
        $reservation = $this->reservation();
        $this->actingAs($this->receptionist)->post(route('app.reservations.charges.store', $reservation), $this->payload(['unit_price' => 500]));

        $this->put(route('app.reservations.update', $reservation), $this->updatePayload($reservation, ['notes' => 'Llegan tarde']))
            ->assertSessionHasNoErrors();

        $reservation->refresh();

        $this->assertSame('3000.00', $reservation->lodging_amount);
        $this->assertSame('500.00', $reservation->extras_amount);
        $this->assertSame('3500.00', $reservation->total_amount);
        $this->assertSame(1, $reservation->charges()->count());
    }

    public function test_changing_the_dates_reprices_only_the_lodging(): void
    {
        $reservation = $this->reservation();
        $this->actingAs($this->receptionist)->post(route('app.reservations.charges.store', $reservation), $this->payload(['unit_price' => 500]));

        // One more night: lodging $4,000 at the base rate of $1,000.
        $this->put(route('app.reservations.update', $reservation), $this->updatePayload($reservation, ['check_out_date' => '2026-12-01']))
            ->assertSessionHasNoErrors();

        $reservation->refresh();

        $this->assertSame(4, $reservation->nights);
        $this->assertSame('4000.00', $reservation->lodging_amount);
        $this->assertSame('500.00', $reservation->extras_amount);
        $this->assertSame('4500.00', $reservation->total_amount);
    }

    public function test_a_manual_rate_changes_the_lodging_and_keeps_the_extras(): void
    {
        $reservation = $this->reservation();
        $this->actingAs($this->receptionist)->post(route('app.reservations.charges.store', $reservation), $this->payload(['unit_price' => 500]));

        $this->put(route('app.reservations.update', $reservation), $this->updatePayload($reservation, ['nightly_rate' => 900]))
            ->assertSessionHasNoErrors();

        $reservation->refresh();

        $this->assertSame('2700.00', $reservation->lodging_amount);
        $this->assertSame('3200.00', $reservation->total_amount);
    }

    public function test_a_new_reservation_starts_with_its_lodging_as_total_and_no_extras(): void
    {
        $this->actingAs($this->receptionist)
            ->post(route('app.reservations.store'), [
                'room_id' => $this->room->id,
                'guest_id' => $this->guest->id,
                'check_in_date' => '2026-12-10',
                'check_out_date' => '2026-12-12',
                'adults' => 2,
                'source' => 'direct',
            ])
            ->assertSessionHasNoErrors();

        $reservation = Reservation::query()->latest('id')->firstOrFail();

        $this->assertSame('2000.00', $reservation->lodging_amount);
        $this->assertSame('0.00', $reservation->extras_amount);
        $this->assertSame('2000.00', $reservation->total_amount);
    }

    public function test_the_financial_columns_cannot_be_mass_assigned(): void
    {
        $reservation = new Reservation(['paid_amount' => 999, 'extras_amount' => 999, 'lodging_amount' => 999, 'total_amount' => 999]);

        foreach (['paid_amount', 'extras_amount', 'lodging_amount', 'total_amount'] as $column) {
            $this->assertNotSame(999, $reservation->getAttribute($column), $column);
        }
    }

    public function test_checking_out_keeps_the_final_account(): void
    {
        $reservation = $this->reservation();
        $this->actingAs($this->receptionist)->post(route('app.reservations.charges.store', $reservation), $this->payload(['unit_price' => 500]));

        $this->patch(route('app.reservations.status.update', $reservation), ['status' => 'checked_out'])->assertSessionHasNoErrors();

        $reservation->refresh();

        $this->assertSame(ReservationStatus::CheckedOut, $reservation->status);
        $this->assertSame('3500.00', $reservation->total_amount);
    }

    public function test_the_reservations_page_exposes_the_folio(): void
    {
        $reservation = $this->reservation();
        $this->actingAs($this->receptionist)->post(route('app.reservations.charges.store', $reservation), $this->payload(['unit_price' => 280]));

        $this->get(route('app.reservations.index', ['view' => 'list']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('reservations.0.lodging_amount', 3000)
                ->where('reservations.0.extras_amount', 280)
                ->where('reservations.0.total_amount', 3280)
                ->where('reservations.0.charges.0.description', '2 chilaquiles y 2 cafés')
                ->where('reservations.0.charges.0.category_label', 'Servicio a la habitación / Restaurante')
                ->where('reservations.0.charges.0.category_icon', 'mdi-room-service-outline')
                ->where('reservations.0.charges.0.quantity', 1)
                ->where('reservations.0.charges.0.unit_price', 280)
                ->where('reservations.0.charges.0.total_amount', 280)
                ->where('reservations.0.charges.0.user.name', $this->receptionist->name)
                ->where('hotelContact.name', 'Posada Los Arcos')
                ->has('chargeCategories', 7));
    }

    // Deleting charges

    #[DataProvider('rolesThatDeleteCharges')]
    public function test_owners_and_managers_can_delete_a_charge_and_the_total_is_recalculated(UserRole $role): void
    {
        $reservation = $this->reservation();
        $this->actingAs($this->receptionist);
        $this->post(route('app.reservations.charges.store', $reservation), $this->payload(['unit_price' => 280]));
        $this->post(route('app.reservations.charges.store', $reservation), $this->payload(['description' => 'Vino', 'unit_price' => 520]));
        $charge = ReservationCharge::query()->where('description', 'Vino')->firstOrFail();

        $this->actingAs(User::factory()->for($this->hotelA)->role($role)->create())
            ->delete(route('app.reservations.charges.destroy', [$reservation, $charge]))
            ->assertSessionHas('success', 'Quitamos el cargo «Vino» por $520.00 MXN.');

        $reservation->refresh();

        $this->assertDatabaseCount('reservation_charges', 1);
        $this->assertSame('280.00', $reservation->extras_amount);
        $this->assertSame('3280.00', $reservation->total_amount);
        $this->assertSame('3000.00', $reservation->lodging_amount);
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function rolesThatDeleteCharges(): array
    {
        return ['owner' => [UserRole::Owner], 'manager' => [UserRole::Manager]];
    }

    public function test_receptionists_cannot_delete_charges(): void
    {
        $reservation = $this->reservation();
        $this->actingAs($this->receptionist)->post(route('app.reservations.charges.store', $reservation), $this->payload());
        $charge = ReservationCharge::query()->firstOrFail();

        $this->delete(route('app.reservations.charges.destroy', [$reservation, $charge]))->assertForbidden();

        $this->assertDatabaseCount('reservation_charges', 1);
        $this->assertSame('3280.00', $reservation->fresh()->total_amount);
    }

    public function test_housekeeping_staff_get_a_403_for_everything(): void
    {
        $reservation = $this->reservation();
        $charge = ReservationCharge::factory()->for($this->hotelA)->create(['reservation_id' => $reservation->id, 'user_id' => $this->owner->id]);

        $this->actingAs($this->housekeeper);

        $this->postJson(route('app.reservations.charges.store', $reservation), $this->payload())->assertForbidden();
        $this->deleteJson(route('app.reservations.charges.destroy', [$reservation, $charge]))->assertForbidden();

        $this->assertDatabaseCount('reservation_charges', 1);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $reservation = $this->reservation();

        $this->post(route('app.reservations.charges.store', $reservation), $this->payload())->assertRedirect(route('login'));
    }

    public function test_a_charge_cannot_be_deleted_through_another_reservation(): void
    {
        $reservation = $this->reservation();
        $other = $this->reservation(ReservationStatus::Confirmed);
        $charge = ReservationCharge::factory()->for($this->hotelA)->create(['reservation_id' => $other->id, 'user_id' => $this->owner->id]);

        $this->actingAs($this->owner)
            ->delete(route('app.reservations.charges.destroy', [$reservation, $charge]))
            ->assertNotFound();

        $this->assertDatabaseCount('reservation_charges', 1);
    }

    // Tenant isolation

    public function test_a_hotel_cannot_add_charges_to_the_reservations_of_another_hotel(): void
    {
        $reservation = $this->reservation();

        $this->actingAs($this->ownerB)
            ->postJson(route('app.reservations.charges.store', $reservation), $this->payload())
            ->assertNotFound();

        $this->assertDatabaseCount('reservation_charges', 0);
        $this->assertSame('3000.00', $reservation->fresh()->total_amount);
    }

    public function test_a_hotel_cannot_delete_the_charges_of_another_hotel(): void
    {
        $reservation = $this->reservation();
        $this->actingAs($this->receptionist)->post(route('app.reservations.charges.store', $reservation), $this->payload());
        $charge = ReservationCharge::query()->firstOrFail();

        $this->actingAs($this->ownerB)
            ->deleteJson(route('app.reservations.charges.destroy', [$reservation, $charge]))
            ->assertNotFound();

        $this->assertDatabaseCount('reservation_charges', 1);
        $this->assertSame('3280.00', $reservation->fresh()->total_amount);
    }

    public function test_a_hotel_does_not_see_the_charges_of_another_hotel(): void
    {
        $reservation = $this->reservation();
        $this->actingAs($this->receptionist)->post(route('app.reservations.charges.store', $reservation), $this->payload());
        $reservationB = $this->reservation(hotel: $this->hotelB);

        $this->actingAs($this->ownerB)
            ->get(route('app.reservations.index', ['view' => 'list']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('reservations', 1)
                ->where('reservations.0.id', $reservationB->id)
                ->where('reservations.0.charges', [])
                ->where('hotelContact.name', 'Hotel Boutique Casa Bugambilia'));
    }

    public function test_a_charge_is_always_recorded_under_the_hotel_of_its_reservation(): void
    {
        $reservationB = $this->reservation(hotel: $this->hotelB);

        $this->actingAs($this->ownerB)
            ->post(route('app.reservations.charges.store', $reservationB), $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertSame($this->hotelB->id, ReservationCharge::query()->withoutGlobalScopes()->firstOrFail()->hotel_id);
    }
}
