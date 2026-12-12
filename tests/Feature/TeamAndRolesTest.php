<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Payments\RecordPaymentAction;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\Permission;
use App\Enums\ReservationSource;
use App\Enums\RoomStatus;
use App\Enums\UserRole;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TeamAndRolesTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $owner;

    private User $manager;

    private User $receptionist;

    private User $ownerB;

    private RoomType $roomType;

    private Room $room;

    private Guest $guest;

    private Reservation $reservation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);

        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create(['name' => 'María Hernández', 'email' => 'maria@posadalosarcos.mx']);
        $this->manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create(['name' => 'Luisa Soto', 'email' => 'luisa@posadalosarcos.mx']);
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create(['name' => 'Diego Ríos', 'email' => 'diego@posadalosarcos.mx']);
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create(['name' => 'Carlos Ramírez', 'email' => 'carlos@casabugambilia.mx']);

        $this->roomType = RoomType::factory()->for($this->hotelA)->create(['base_price' => 1000]);
        $this->room = Room::factory()->for($this->hotelA)->create(['room_type_id' => $this->roomType->id, 'name' => '101']);
        $this->guest = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Ana Sofía', 'last_name' => 'Ramírez']);
        $this->reservation = Reservation::factory()
            ->for($this->hotelA)
            ->state(['nightly_rate' => 1000])
            ->between('2026-11-28', '2026-11-30')
            ->create(['room_id' => $this->room->id, 'guest_id' => $this->guest->id, 'code' => 'RES-0001']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function memberPayload(array $overrides = []): array
    {
        return [
            'name' => 'Rosa Medina',
            'email' => 'rosa@posadalosarcos.mx',
            'role' => UserRole::Receptionist->value,
            'password' => 'temporal-123',
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function roomPayload(array $overrides = []): array
    {
        return [
            'room_type_id' => $this->roomType->id,
            'name' => '305',
            'floor' => null,
            'status' => RoomStatus::Available->value,
            'notes' => null,
            'is_active' => true,
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function guestPayload(array $overrides = []): array
    {
        return [
            'first_name' => 'Luis',
            'last_name' => 'Pérez',
            'country' => 'México',
            'is_vip' => false,
            ...$overrides,
        ];
    }

    private function recordedPayment(PaymentMethod $method = PaymentMethod::Cash, float $amount = 500): Payment
    {
        $this->actingAs($this->owner);

        return app(RecordPaymentAction::class)->handle($this->reservation, [
            'type' => PaymentType::Payment,
            'method' => $method,
            'amount' => $amount,
        ]);
    }

    // Team management (owner)

    public function test_an_owner_lists_the_members_of_their_own_hotel_ordered_by_role_and_name(): void
    {
        User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create(['name' => 'Ana Torres']);

        $this->actingAs($this->owner)
            ->get(route('app.team.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Team/Index')
                ->has('members', 4)
                ->where('members.0.name', 'María Hernández')
                ->where('members.0.is_current', true)
                ->where('members.0.role_label', 'Dueño')
                ->where('members.1.name', 'Luisa Soto')
                ->where('members.1.role', 'manager')
                ->where('members.2.name', 'Ana Torres')
                ->where('members.3.name', 'Diego Ríos')
                ->where('members.3.is_current', false)
                ->where('members.3.is_active', true)
                ->missing('members.0.password')
                ->has('roles', 5)
                ->where('roles.1.value', 'manager')
                ->has('permissionMatrix', 19));
    }

    public function test_an_owner_adds_a_member_to_their_own_hotel_who_can_then_sign_in(): void
    {
        $this->actingAs($this->owner)
            ->from(route('app.team.index'))
            ->post(route('app.team.store'), $this->memberPayload([
                'hotel_id' => $this->hotelB->id,
                'is_active' => false,
            ]))
            ->assertRedirect(route('app.team.index'))
            ->assertSessionHas('success', 'Listo, agregamos a «Rosa Medina» al equipo como recepcionista.');

        $member = User::query()->where('email', 'rosa@posadalosarcos.mx')->firstOrFail();

        $this->assertSame($this->hotelA->id, $member->hotel_id);
        $this->assertSame(UserRole::Receptionist, $member->role);
        $this->assertTrue($member->is_active);
        $this->assertTrue(Hash::check('temporal-123', $member->password));

        auth()->logout();
        $this->post(route('login.store'), ['email' => 'rosa@posadalosarcos.mx', 'password' => 'temporal-123'])
            ->assertRedirect(route('app.dashboard'));
        $this->assertAuthenticatedAs($member);
    }

    public function test_creating_a_member_without_data_shows_each_required_message(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.team.store'), [])
            ->assertSessionHasErrors([
                'name' => 'Escribe el nombre de la persona.',
                'email' => 'Escribe el correo electrónico. Lo usará para iniciar sesión.',
                'role' => 'Elige el rol de la persona.',
                'password' => 'Escribe una contraseña temporal.',
            ]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidMemberInputs(): array
    {
        return [
            'malformed email' => [['email' => 'rosa@'], 'email', 'Revisa el correo, parece que no es válido (por ejemplo, nombre@correo.com).'],
            'email used in the same hotel' => [['email' => 'diego@posadalosarcos.mx'], 'email', 'Ese correo ya está registrado en Hotelito. Usa otro correo.'],
            'email used in another hotel' => [['email' => 'carlos@casabugambilia.mx'], 'email', 'Ese correo ya está registrado en Hotelito. Usa otro correo.'],
            'short password' => [['password' => '1234567'], 'password', 'La contraseña debe tener al menos 8 caracteres.'],
            'unknown role' => [['role' => 'superadmin'], 'role', 'El rol elegido no es válido. Elige uno de la lista.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidMemberInputs')]
    public function test_invalid_member_values_are_rejected_with_a_friendly_message(array $input, string $field, string $message): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.team.store'), $this->memberPayload($input))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseMissing('users', ['name' => 'Rosa Medina']);
    }

    public function test_an_owner_edits_a_member_and_an_empty_password_keeps_the_current_one(): void
    {
        $oldHash = $this->receptionist->password;

        $this->actingAs($this->owner)
            ->put(route('app.team.update', $this->receptionist), $this->memberPayload([
                'name' => 'Diego Ríos Vega',
                'email' => 'diego@posadalosarcos.mx',
                'role' => UserRole::Manager->value,
                'password' => '',
                'hotel_id' => $this->hotelB->id,
                'is_active' => false,
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Guardamos los cambios de «Diego Ríos Vega».');

        $member = $this->receptionist->fresh();

        $this->assertSame('Diego Ríos Vega', $member->name);
        $this->assertSame(UserRole::Manager, $member->role);
        $this->assertSame($oldHash, $member->password);
        $this->assertSame($this->hotelA->id, $member->hotel_id);
        $this->assertTrue($member->is_active);
    }

    public function test_an_owner_can_set_a_new_password_and_change_the_email_of_a_member(): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.team.update', $this->receptionist), $this->memberPayload([
                'email' => 'diego.rios@posadalosarcos.mx',
                'password' => 'nueva-clave-99',
            ]))
            ->assertSessionHasNoErrors();

        $member = $this->receptionist->fresh();

        $this->assertSame('diego.rios@posadalosarcos.mx', $member->email);
        $this->assertTrue(Hash::check('nueva-clave-99', $member->password));
    }

    public function test_a_member_cannot_take_an_email_that_belongs_to_someone_else(): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.team.update', $this->receptionist), $this->memberPayload(['email' => 'carlos@casabugambilia.mx', 'password' => null]))
            ->assertSessionHasErrors(['email' => 'Ese correo ya está registrado en Hotelito. Usa otro correo.']);

        $this->assertSame('diego@posadalosarcos.mx', $this->receptionist->fresh()->email);
    }

    public function test_a_new_password_must_have_at_least_eight_characters(): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.team.update', $this->receptionist), $this->memberPayload(['password' => 'corta']))
            ->assertSessionHasErrors(['password' => 'La contraseña debe tener al menos 8 caracteres.']);
    }

    public function test_an_owner_deactivates_and_reactivates_a_member_without_deleting_them(): void
    {
        $this->actingAs($this->owner);

        $this->patch(route('app.team.toggle-active', $this->receptionist))
            ->assertSessionHas('success', '«Diego Ríos» ya no puede entrar al sistema. Su historial se conserva.');
        $this->assertFalse($this->receptionist->fresh()->is_active);

        $this->patch(route('app.team.toggle-active', $this->receptionist))
            ->assertSessionHas('success', '«Diego Ríos» ya puede entrar de nuevo al sistema.');
        $this->assertTrue($this->receptionist->fresh()->is_active);

        $this->assertDatabaseHas('users', ['id' => $this->receptionist->id]);
    }

    public function test_a_deactivated_member_keeps_the_payments_they_recorded(): void
    {
        $this->actingAs($this->receptionist);
        app(RecordPaymentAction::class)->handle($this->reservation, [
            'type' => PaymentType::Payment,
            'method' => PaymentMethod::Cash,
            'amount' => 300,
        ]);

        $this->actingAs($this->owner)->patch(route('app.team.toggle-active', $this->receptionist));

        $this->assertDatabaseHas('payments', ['user_id' => $this->receptionist->id, 'amount' => '300.00']);
        $this->actingAs($this->owner)
            ->get(route('app.payments.index'))
            ->assertInertia(fn (Assert $page) => $page->where('payments.0.user.name', 'Diego Ríos'));
    }

    // Deactivated users

    public function test_a_deactivated_user_cannot_sign_in(): void
    {
        $this->receptionist->update(['password' => 'clave-correcta-1']);
        $this->receptionist->is_active = false;
        $this->receptionist->save();

        $this->post(route('login.store'), ['email' => 'diego@posadalosarcos.mx', 'password' => 'clave-correcta-1'])
            ->assertSessionHasErrors(['email' => 'Tu cuenta está desactivada. Contacta al dueño del hotel.']);

        $this->assertGuest();
    }

    public function test_a_wrong_password_does_not_reveal_that_the_account_is_deactivated(): void
    {
        $this->receptionist->is_active = false;
        $this->receptionist->save();

        $this->post(route('login.store'), ['email' => 'diego@posadalosarcos.mx', 'password' => 'incorrecta'])
            ->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos. Revísalos e inténtalo de nuevo.']);
    }

    public function test_a_user_deactivated_while_signed_in_is_signed_out_of_every_app_route(): void
    {
        $this->actingAs($this->owner)->patch(route('app.team.toggle-active', $this->manager));
        $deactivated = $this->manager->fresh();

        foreach (['app.dashboard', 'app.rooms.index', 'app.guests.index', 'app.reservations.index', 'app.payments.index'] as $routeName) {
            $this->actingAs($deactivated)
                ->get(route($routeName))
                ->assertRedirect(route('login'))
                ->assertSessionHas('error', 'Tu sesión se cerró porque tu cuenta fue desactivada. Contacta al dueño del hotel.');

            $this->assertGuest();
        }
    }

    public function test_a_reactivated_user_can_sign_in_again(): void
    {
        $this->manager->update(['password' => 'clave-correcta-1']);
        $this->manager->is_active = false;
        $this->manager->save();

        $this->actingAs($this->owner)->patch(route('app.team.toggle-active', $this->manager));
        auth()->logout();

        $this->post(route('login.store'), ['email' => 'luisa@posadalosarcos.mx', 'password' => 'clave-correcta-1'])
            ->assertRedirect(route('app.dashboard'));
    }

    // The last owner

    public function test_an_owner_cannot_deactivate_their_own_account(): void
    {
        $this->actingAs($this->owner)
            ->patchJson(route('app.team.toggle-active', $this->owner))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['member' => 'No puedes desactivar tu propia cuenta. Pídele a otro dueño que lo haga si es necesario.']);

        $this->assertTrue($this->owner->fresh()->is_active);
    }

    public function test_an_owner_cannot_deactivate_themselves_even_when_there_are_other_owners(): void
    {
        User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();

        $this->actingAs($this->owner)
            ->patchJson(route('app.team.toggle-active', $this->owner))
            ->assertUnprocessable();

        $this->assertTrue($this->owner->fresh()->is_active);
    }

    public function test_the_only_active_owner_cannot_change_their_own_role(): void
    {
        $this->actingAs($this->owner)
            ->putJson(route('app.team.update', $this->owner), $this->memberPayload([
                'name' => $this->owner->name,
                'email' => $this->owner->email,
                'role' => UserRole::Manager->value,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role' => 'Eres el único dueño activo del hotel. Nombra a otro dueño antes de cambiar tu propio rol.']);

        $this->assertSame(UserRole::Owner, $this->owner->fresh()->role);
    }

    public function test_an_inactive_second_owner_does_not_count_as_a_backup(): void
    {
        $other = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $other->is_active = false;
        $other->save();

        $this->actingAs($this->owner)
            ->putJson(route('app.team.update', $this->owner), $this->memberPayload([
                'name' => $this->owner->name,
                'email' => $this->owner->email,
                'role' => UserRole::Receptionist->value,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');
    }

    public function test_an_owner_can_change_their_own_role_when_another_owner_is_active(): void
    {
        User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();

        $this->actingAs($this->owner)
            ->put(route('app.team.update', $this->owner), $this->memberPayload([
                'name' => $this->owner->name,
                'email' => $this->owner->email,
                'role' => UserRole::Manager->value,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame(UserRole::Manager, $this->owner->fresh()->role);
    }

    public function test_an_owner_keeps_their_role_when_only_other_fields_change(): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.team.update', $this->owner), $this->memberPayload([
                'name' => 'María Hernández Ruiz',
                'email' => $this->owner->email,
                'role' => UserRole::Owner->value,
                'password' => null,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('María Hernández Ruiz', $this->owner->fresh()->name);
    }

    public function test_an_owner_can_deactivate_another_owner(): void
    {
        $other = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();

        $this->actingAs($this->owner)->patch(route('app.team.toggle-active', $other))->assertSessionHasNoErrors();

        $this->assertFalse($other->fresh()->is_active);
    }

    // Permissions by role

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function nonOwnerRoles(): array
    {
        return [
            'manager' => ['manager', 'luisa@posadalosarcos.mx'],
            'receptionist' => ['receptionist', 'diego@posadalosarcos.mx'],
        ];
    }

    #[DataProvider('nonOwnerRoles')]
    public function test_managers_and_receptionists_get_403_on_every_team_route(string $role, string $email): void
    {
        $user = User::query()->where('email', $email)->firstOrFail();
        $target = $this->receptionist;

        $this->actingAs($user);

        $this->get(route('app.team.index'))->assertForbidden();
        $this->post(route('app.team.store'), $this->memberPayload())->assertForbidden();
        $this->put(route('app.team.update', $target), $this->memberPayload())->assertForbidden();
        $this->patch(route('app.team.toggle-active', $target))->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'rosa@posadalosarcos.mx']);
        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_a_receptionist_can_change_the_cleaning_status_of_a_room_and_see_rooms_and_room_types(): void
    {
        $this->actingAs($this->receptionist);

        $this->patch(route('app.rooms.status.update', $this->room), ['status' => 'cleaning'])->assertSessionHas('success');
        $this->assertSame(RoomStatus::Cleaning, $this->room->fresh()->status);

        $this->patch(route('app.rooms.status.update', $this->room), ['status' => 'maintenance'])->assertSessionHas('success');
        $this->assertSame(RoomStatus::Maintenance, $this->room->fresh()->status);

        $this->get(route('app.rooms.index'))->assertOk();
        $this->get(route('app.room-types.index'))->assertOk();
    }

    public function test_a_receptionist_can_record_a_payment(): void
    {
        $this->actingAs($this->receptionist)
            ->post(route('app.reservations.payments.store', $this->reservation), [
                'type' => 'payment',
                'method' => 'cash',
                'amount' => '800',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payments', ['user_id' => $this->receptionist->id, 'type' => 'payment', 'amount' => '800.00']);
        $this->assertSame('800.00', $this->reservation->fresh()->paid_amount);
    }

    public function test_a_receptionist_gets_403_on_refunds_and_on_deleting_payments(): void
    {
        $payment = $this->recordedPayment(amount: 1000);

        $this->actingAs($this->receptionist)
            ->post(route('app.reservations.payments.store', $this->reservation), [
                'type' => 'refund',
                'method' => 'cash',
                'amount' => '200',
            ])
            ->assertForbidden();

        $this->delete(route('app.payments.destroy', $payment))->assertForbidden();

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('1000.00', $this->reservation->fresh()->paid_amount);
    }

    public function test_a_receptionist_gets_403_when_changing_rooms_or_room_types(): void
    {
        $this->actingAs($this->receptionist);

        $this->post(route('app.rooms.store'), $this->roomPayload())->assertForbidden();
        $this->put(route('app.rooms.update', $this->room), $this->roomPayload(['name' => 'Hackeada']))->assertForbidden();
        $this->delete(route('app.rooms.destroy', $this->room))->assertForbidden();
        $this->post(route('app.room-types.store'), ['name' => 'Suite', 'base_price' => 1500, 'max_guests' => 2, 'is_active' => true])->assertForbidden();
        $this->put(route('app.room-types.update', $this->roomType), ['name' => 'Hackeado', 'base_price' => 1, 'max_guests' => 2, 'is_active' => true])->assertForbidden();
        $this->delete(route('app.room-types.destroy', $this->roomType))->assertForbidden();

        $this->assertDatabaseMissing('rooms', ['name' => '305']);
        $this->assertDatabaseHas('rooms', ['id' => $this->room->id, 'name' => '101']);
        $this->assertDatabaseHas('room_types', ['id' => $this->roomType->id]);
    }

    public function test_a_receptionist_can_create_and_edit_guests_but_not_delete_them(): void
    {
        $this->actingAs($this->receptionist);

        $this->post(route('app.guests.store'), $this->guestPayload())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('guests', ['first_name' => 'Luis', 'hotel_id' => $this->hotelA->id]);

        $this->put(route('app.guests.update', $this->guest), $this->guestPayload(['first_name' => 'Ana María']))->assertSessionHasNoErrors();
        $this->assertSame('Ana María', $this->guest->fresh()->first_name);

        $this->delete(route('app.guests.destroy', $this->guest))->assertForbidden();
        $this->assertNull($this->guest->fresh()->deleted_at);
    }

    public function test_a_receptionist_can_handle_reservations_and_see_the_cash_register(): void
    {
        $this->actingAs($this->receptionist);

        $this->get(route('app.reservations.index'))->assertOk();
        $this->get(route('app.payments.index'))->assertOk();
        $this->get(route('app.dashboard'))->assertOk();

        $this->post(route('app.reservations.store'), [
            'room_id' => $this->room->id,
            'guest_id' => $this->guest->id,
            'check_in_date' => '2026-12-10',
            'check_out_date' => '2026-12-12',
            'adults' => 2,
            'source' => ReservationSource::Direct->value,
        ])->assertSessionHasNoErrors();

        $this->patch(route('app.reservations.status.update', $this->reservation), ['status' => 'checked_in'])->assertSessionHasNoErrors();
        $this->patch(route('app.reservations.status.update', $this->reservation), ['status' => 'checked_out'])->assertSessionHasNoErrors();
        $this->assertSame(RoomStatus::Cleaning, $this->room->fresh()->status);
    }

    public function test_a_receptionist_can_cancel_a_reservation(): void
    {
        $this->actingAs($this->receptionist)
            ->patch(route('app.reservations.status.update', $this->reservation), ['status' => 'cancelled'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reservations', ['id' => $this->reservation->id, 'status' => 'cancelled']);
    }

    public function test_a_manager_runs_the_whole_operation(): void
    {
        $payment = $this->recordedPayment(amount: 1000);
        $this->actingAs($this->manager);

        $this->post(route('app.rooms.store'), $this->roomPayload())->assertSessionHasNoErrors();
        $this->post(route('app.room-types.store'), ['name' => 'Suite', 'base_price' => 1500, 'max_guests' => 2, 'is_active' => true])->assertSessionHasNoErrors();
        $this->post(route('app.reservations.payments.store', $this->reservation), ['type' => 'refund', 'method' => 'cash', 'amount' => '100'])
            ->assertSessionHasNoErrors();
        $this->delete(route('app.payments.destroy', $payment))->assertSessionHas('success');
        $this->delete(route('app.guests.destroy', $this->guest))->assertSessionHas('success');

        $this->assertDatabaseHas('rooms', ['name' => '305']);
        $this->assertSoftDeleted('guests', ['id' => $this->guest->id]);
    }

    public function test_an_owner_can_do_everything(): void
    {
        $payment = $this->recordedPayment(amount: 1000);

        $this->get(route('app.team.index'))->assertOk();
        $this->post(route('app.rooms.store'), $this->roomPayload())->assertSessionHasNoErrors();
        $this->delete(route('app.payments.destroy', $payment))->assertSessionHas('success');
        $this->delete(route('app.guests.destroy', $this->guest))->assertSessionHas('success');
    }

    // Permissions shared with the frontend

    /**
     * @return array<string, array{0: string, 1: array<string, bool>}>
     */
    public static function sharedPermissions(): array
    {
        return [
            'owner' => ['maria@posadalosarcos.mx', [
                'access_front_desk' => true, 'manage_team' => true, 'manage_rooms' => true, 'delete_guests' => true, 'refund_payments' => true, 'delete_payments' => true, 'manage_settings' => true, 'manage_staff' => true, 'manage_expenses' => true, 'manage_supplies' => true, 'manage_public_api' => true, 'manage_logo' => true, 'access_housekeeping_board' => true, 'access_invoices' => true, 'manage_invoices' => true,
            ]],
            'manager' => ['luisa@posadalosarcos.mx', [
                'access_front_desk' => true, 'manage_team' => false, 'manage_rooms' => true, 'delete_guests' => true, 'refund_payments' => true, 'delete_payments' => true, 'manage_settings' => false, 'manage_staff' => true, 'manage_expenses' => true, 'manage_supplies' => true, 'manage_public_api' => true, 'manage_logo' => true, 'access_housekeeping_board' => true, 'access_invoices' => true, 'manage_invoices' => true,
            ]],
            'receptionist' => ['diego@posadalosarcos.mx', [
                'access_front_desk' => true, 'manage_team' => false, 'manage_rooms' => false, 'delete_guests' => false, 'refund_payments' => false, 'delete_payments' => false, 'manage_settings' => false, 'manage_staff' => false, 'manage_expenses' => false, 'manage_supplies' => false, 'manage_public_api' => false, 'manage_logo' => false, 'access_housekeeping_board' => true, 'access_invoices' => true, 'manage_invoices' => false,
            ]],
        ];
    }

    /**
     * @param  array<string, bool>  $expected
     */
    #[DataProvider('sharedPermissions')]
    public function test_every_page_shares_the_permissions_of_the_user(string $email, array $expected): void
    {
        $user = User::query()->where('email', $email)->firstOrFail();

        $this->actingAs($user)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.can', $expected));
    }

    // Tenant isolation

    public function test_an_owner_does_not_see_the_members_of_another_hotel(): void
    {
        $this->actingAs($this->ownerB)
            ->get(route('app.team.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('members', 1)
                ->where('members.0.email', 'carlos@casabugambilia.mx'));
    }

    public function test_an_owner_gets_404_when_editing_or_deactivating_a_member_of_another_hotel(): void
    {
        $this->actingAs($this->ownerB);

        $this->put(route('app.team.update', $this->receptionist), $this->memberPayload(['name' => 'Hackeada']))->assertNotFound();
        $this->patch(route('app.team.toggle-active', $this->receptionist))->assertNotFound();
        $this->patch(route('app.team.toggle-active', $this->owner))->assertNotFound();

        $this->assertSame('Diego Ríos', $this->receptionist->fresh()->name);
        $this->assertTrue($this->receptionist->fresh()->is_active);
        $this->assertTrue($this->owner->fresh()->is_active);
    }

    public function test_a_member_created_by_one_hotel_never_appears_in_another(): void
    {
        $this->actingAs($this->owner)->post(route('app.team.store'), $this->memberPayload())->assertSessionHasNoErrors();

        $this->actingAs($this->ownerB)
            ->get(route('app.team.index'))
            ->assertInertia(fn (Assert $page) => $page->has('members', 1));
    }

    public function test_guests_are_redirected_to_login_from_the_team_routes(): void
    {
        $this->get(route('app.team.index'))->assertRedirect(route('login'));
        $this->post(route('app.team.store'), [])->assertRedirect(route('login'));
        $this->put(route('app.team.update', $this->receptionist), [])->assertRedirect(route('login'));
        $this->patch(route('app.team.toggle-active', $this->receptionist))->assertRedirect(route('login'));
    }

    // Role matrix

    public function test_the_role_matrix_is_defined_in_one_place(): void
    {
        $this->assertSame(Permission::cases(), UserRole::Owner->permissions());
        $this->assertSame(
            [Permission::AccessFrontDesk, Permission::ManageRooms, Permission::DeleteGuests, Permission::RefundPayments, Permission::DeletePayments, Permission::ManageStaff, Permission::ManageExpenses, Permission::ManageSupplies, Permission::ManagePublicApi, Permission::ManageLogo, Permission::AccessHousekeepingBoard, Permission::AccessInvoices, Permission::ManageInvoices],
            UserRole::Manager->permissions(),
        );
        $this->assertSame([Permission::AccessFrontDesk, Permission::AccessHousekeepingBoard, Permission::AccessInvoices], UserRole::Receptionist->permissions());
        $this->assertSame([Permission::AccessHousekeepingBoard], UserRole::Housekeeping->permissions());
        // Accounting works only with invoices: not even the cleaning board.
        $this->assertSame([Permission::AccessInvoices, Permission::ManageInvoices], UserRole::Accountant->permissions());
        $this->assertFalse(UserRole::Accountant->can(Permission::AccessFrontDesk));
        $this->assertFalse(UserRole::Accountant->can(Permission::AccessHousekeepingBoard));
        $this->assertFalse(UserRole::Housekeeping->can(Permission::AccessFrontDesk));
        $this->assertFalse(UserRole::Manager->can(Permission::ManageTeam));
        $this->assertTrue(UserRole::Owner->can(Permission::ManageTeam));
    }

    public function test_the_permission_matrix_lists_what_each_role_can_do(): void
    {
        $matrix = collect(UserRole::permissionMatrix())->keyBy('label');

        $this->assertCount(19, $matrix);
        $roles = ['owner', 'manager', 'receptionist', 'housekeeping', 'accountant'];

        $this->assertSame(
            ['owner' => true, 'manager' => false, 'receptionist' => false, 'housekeeping' => false, 'accountant' => false],
            collect($matrix['Administrar al equipo (altas, roles y accesos)'])->only($roles)->all(),
        );
        $this->assertSame(
            ['owner' => true, 'manager' => true, 'receptionist' => true, 'housekeeping' => false, 'accountant' => false],
            collect($matrix['Registrar pagos y ver el corte de caja'])->only($roles)->all(),
        );
        $this->assertSame(
            ['owner' => true, 'manager' => true, 'receptionist' => false, 'housekeeping' => false, 'accountant' => false],
            collect($matrix['Registrar devoluciones'])->only($roles)->all(),
        );
        $this->assertSame(
            ['owner' => true, 'manager' => true, 'receptionist' => false, 'housekeeping' => false, 'accountant' => false],
            collect($matrix['Registrar gastos operativos y ver el balance mensual'])->only($roles)->all(),
        );
        $this->assertSame(
            ['owner' => true, 'manager' => true, 'receptionist' => true, 'housekeeping' => true, 'accountant' => false],
            collect($matrix['Ver el tablero de limpieza y marcar habitaciones como limpias o con falla'])->only($roles)->all(),
        );
        $this->assertSame(
            ['owner' => true, 'manager' => true, 'receptionist' => true, 'housekeeping' => false, 'accountant' => false],
            collect($matrix['Entrar a recepción: inicio, reservas, huéspedes, caja y listado de habitaciones'])->only($roles)->all(),
        );
        $this->assertSame(
            ['owner' => true, 'manager' => true, 'receptionist' => true, 'housekeeping' => false, 'accountant' => true],
            collect($matrix['Entrar a Facturas: ver, subir y descargar las facturas de ingresos y usar el convertidor de XML a PDF'])->only($roles)->all(),
        );
        $this->assertSame(
            ['owner' => true, 'manager' => true, 'receptionist' => false, 'housekeeping' => false, 'accountant' => true],
            collect($matrix['Facturas de egresos (compras y gastos) y eliminar facturas cargadas'])->only($roles)->all(),
        );
    }

    public function test_user_roles_expose_label_color_and_description(): void
    {
        $this->assertSame(
            [
                ['value' => 'owner', 'label' => 'Dueño', 'description' => 'Control total del hotel, incluido el equipo de trabajo.', 'color' => 'primary'],
                ['value' => 'manager', 'label' => 'Encargado', 'description' => 'Opera todo el hotel, pero no administra al equipo.', 'color' => 'secondary'],
                ['value' => 'receptionist', 'label' => 'Recepcionista', 'description' => 'Atiende el mostrador: reservas, huéspedes, cobros y limpieza de habitaciones.', 'color' => 'accent'],
                ['value' => 'housekeeping', 'label' => 'Limpieza / Camarista', 'description' => 'Solo ve el tablero de limpieza: marca habitaciones como limpias o reporta fallas. No entra a reservas, huéspedes ni pagos.', 'color' => 'info'],
                ['value' => 'accountant', 'label' => 'Contabilidad', 'description' => 'Solo entra a Facturas: sube y descarga los XML de ingresos y egresos y genera el PDF. No ve reservas, caja, personal ni configuración.', 'color' => 'success'],
            ],
            UserRole::options(),
        );
    }
}
