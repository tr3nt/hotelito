<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\UserRole;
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

class HousekeepingTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $housekeeper;

    private User $housekeeperB;

    private RoomType $roomTypeA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);

        $this->housekeeper = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create([
            'name' => 'Rosa Martínez',
            'email' => 'rosa@posadalosarcos.mx',
        ]);
        $this->housekeeperB = User::factory()->for($this->hotelB)->role(UserRole::Housekeeping)->create([
            'name' => 'Lupita Gómez',
            'email' => 'lupita@casabugambilia.mx',
        ]);

        $this->roomTypeA = RoomType::factory()->for($this->hotelA)->create(['name' => 'Habitación Estándar']);
    }

    private function room(string $name, RoomStatus $status, ?Hotel $hotel = null, array $attributes = []): Room
    {
        $hotel ??= $this->hotelA;
        $roomType = $hotel->is($this->hotelA) ? $this->roomTypeA : RoomType::factory()->for($hotel)->create();

        return Room::factory()->for($hotel)->create([
            'room_type_id' => $roomType->id,
            'name' => $name,
            'status' => $status,
            ...$attributes,
        ]);
    }

    private function reservation(Room $room, string $checkIn, string $checkOut, ReservationStatus $status = ReservationStatus::Confirmed, ?Guest $guest = null): Reservation
    {
        return Reservation::factory()
            ->for($room->hotel)
            ->state(['nightly_rate' => 1250])
            ->between($checkIn, $checkOut)
            ->withStatus($status)
            ->create([
                'room_id' => $room->id,
                'guest_id' => ($guest ?? Guest::factory()->for($room->hotel)->create())->id,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function boardProps(User $user): array
    {
        $props = [];

        $this->actingAs($user)
            ->get(route('app.housekeeping.index'))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    // Sign-in redirect

    public function test_housekeeping_staff_land_on_the_cleaning_board_after_signing_in(): void
    {
        $this->post('/login', ['email' => 'rosa@posadalosarcos.mx', 'password' => 'password'])
            ->assertRedirect(route('app.housekeeping.index'));

        $this->assertAuthenticatedAs($this->housekeeper);
    }

    public function test_a_remembered_front_desk_url_does_not_send_housekeeping_staff_to_a_403(): void
    {
        $this->withSession(['url.intended' => url('/app/dashboard')])
            ->post('/login', ['email' => 'rosa@posadalosarcos.mx', 'password' => 'password'])
            ->assertRedirect(route('app.housekeeping.index'));
    }

    public function test_the_app_root_and_the_login_page_send_each_role_to_their_home(): void
    {
        $receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();

        $this->actingAs($this->housekeeper)->get('/app')->assertRedirect(route('app.housekeeping.index'));
        $this->actingAs($this->housekeeper)->get('/login')->assertRedirect(route('app.housekeeping.index'));

        $this->actingAs($receptionist)->get('/app')->assertRedirect(route('app.dashboard'));
        $this->actingAs($receptionist)->get('/login')->assertRedirect(route('app.dashboard'));
    }

    public function test_other_roles_still_land_on_the_dashboard_after_signing_in(): void
    {
        $owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create(['email' => 'maria@posadalosarcos.mx']);

        $this->post('/login', ['email' => $owner->email, 'password' => 'password'])
            ->assertRedirect(route('app.dashboard'));
    }

    // The board

    public function test_the_board_lists_active_rooms_by_operational_priority_with_counters(): void
    {
        $this->room('101', RoomStatus::Cleaning);
        $arrival = $this->room('102', RoomStatus::Cleaning);
        $this->room('103', RoomStatus::Maintenance, attributes: ['notes' => 'Fuga en la regadera.']);
        $this->room('104', RoomStatus::Available);
        $this->room('105', RoomStatus::Cleaning, attributes: ['is_active' => false]);
        $this->room('106', RoomStatus::OutOfService);
        $arrivesTomorrow = $this->room('107', RoomStatus::Cleaning);
        $cancelled = $this->room('108', RoomStatus::Cleaning);

        $this->reservation($arrival, '2026-11-28', '2026-11-30');
        $this->reservation($arrivesTomorrow, '2026-11-29', '2026-11-30');
        $this->reservation($cancelled, '2026-11-28', '2026-11-30', ReservationStatus::Cancelled);

        $props = $this->boardProps($this->housekeeper);

        $this->assertSame(
            ['102', '101', '107', '108', '103', '104'],
            array_column($props['rooms'], 'name'),
        );
        $this->assertSame(
            ['102' => true, '101' => false, '107' => false, '108' => false, '103' => false, '104' => false],
            array_column($props['rooms'], 'has_arrival_today', 'name'),
        );
        $this->assertSame(['to_clean' => 4, 'maintenance' => 1, 'ready' => 1], $props['counters']);

        $maintenance = collect($props['rooms'])->firstWhere('name', '103');

        $this->assertSame('maintenance', $maintenance['status']);
        $this->assertSame('Fuga en la regadera.', $maintenance['notes']);
        $this->assertSame('Habitación Estándar', $maintenance['room_type_name']);
    }

    public function test_the_board_tells_which_rooms_have_a_guest_staying_in_them(): void
    {
        $withGuest = $this->room('101', RoomStatus::Cleaning);
        $cleanWithGuest = $this->room('102', RoomStatus::Available);
        $this->room('103', RoomStatus::Cleaning);
        $upcoming = $this->room('104', RoomStatus::Cleaning);
        $checkedOut = $this->room('105', RoomStatus::Cleaning);
        $roomOfB = $this->room('B-1', RoomStatus::Cleaning, $this->hotelB);

        $this->reservation($withGuest, '2026-11-27', '2026-11-30', ReservationStatus::CheckedIn);
        $this->reservation($cleanWithGuest, '2026-11-26', '2026-12-01', ReservationStatus::CheckedIn);
        $this->reservation($upcoming, '2026-11-29', '2026-12-01');
        $this->reservation($checkedOut, '2026-11-24', '2026-11-27', ReservationStatus::CheckedOut);
        $this->reservation($roomOfB, '2026-11-27', '2026-11-30', ReservationStatus::CheckedIn);

        $occupied = array_column($this->boardProps($this->housekeeper)['rooms'], 'is_occupied', 'name');
        ksort($occupied);

        $this->assertSame(
            ['101' => true, '102' => true, '103' => false, '104' => false, '105' => false],
            $occupied,
        );
    }

    public function test_an_arrival_is_calculated_with_the_hotel_time_zone(): void
    {
        // 21:00 on Nov 28 in Mexico City is already Nov 29 in UTC.
        $this->travelTo(CarbonImmutable::parse('2026-11-29 03:00:00', 'UTC'));

        $today = $this->room('201', RoomStatus::Cleaning);
        $utcToday = $this->room('202', RoomStatus::Cleaning);

        $this->reservation($today, '2026-11-28', '2026-11-30');
        $this->reservation($utcToday, '2026-11-29', '2026-11-30');

        $rooms = collect($this->boardProps($this->housekeeper)['rooms'])->pluck('has_arrival_today', 'name');

        $this->assertTrue($rooms['201']);
        $this->assertFalse($rooms['202']);
    }

    public function test_the_board_only_exposes_operational_data(): void
    {
        $guest = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Zoraida', 'last_name' => 'Quintanilla', 'email' => 'zoraida@example.com']);
        $room = $this->room('101', RoomStatus::Cleaning);
        $this->reservation($room, '2026-11-28', '2026-11-30', guest: $guest);

        $props = $this->boardProps($this->housekeeper);

        $this->assertSame(
            ['id', 'name', 'floor', 'room_type_name', 'status', 'notes', 'has_arrival_today', 'is_occupied'],
            array_keys($props['rooms'][0]),
        );

        $json = json_encode($props, JSON_THROW_ON_ERROR);

        foreach (['Zoraida', 'Quintanilla', 'zoraida@example.com', 'nightly_rate', 'total_amount', 'paid_amount', '2500'] as $leak) {
            $this->assertStringNotContainsString($leak, $json);
        }
    }

    public function test_the_board_shows_the_role_and_hides_front_desk_permissions(): void
    {
        $this->actingAs($this->housekeeper)
            ->get(route('app.housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Housekeeping/Index')
                ->where('auth.user.role', 'housekeeping')
                ->where('auth.user.role_label', 'Limpieza / Camarista')
                ->where('auth.can.access_front_desk', false)
                ->where('auth.can.manage_rooms', false));
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function rolesWithAccessToTheBoard(): array
    {
        return [
            'owner' => [UserRole::Owner],
            'manager' => [UserRole::Manager],
            'receptionist' => [UserRole::Receptionist],
            'housekeeping' => [UserRole::Housekeeping],
        ];
    }

    #[DataProvider('rolesWithAccessToTheBoard')]
    public function test_every_role_can_open_the_cleaning_board(UserRole $role): void
    {
        $this->room('101', RoomStatus::Cleaning);

        $this->actingAs(User::factory()->for($this->hotelA)->role($role)->create())
            ->get(route('app.housekeeping.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('App/Housekeeping/Index')->has('rooms', 1));
    }

    public function test_front_desk_roles_can_still_open_the_dashboard(): void
    {
        $this->actingAs(User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create())
            ->get(route('app.dashboard'))
            ->assertOk();
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $room = $this->room('101', RoomStatus::Cleaning);

        $this->get(route('app.housekeeping.index'))->assertRedirect(route('login'));
        $this->patch(route('app.housekeeping.rooms.update', $room), ['status' => 'available'])->assertRedirect(route('login'));
    }

    // Updating a room

    public function test_housekeeping_can_mark_a_cleaned_room_as_available(): void
    {
        $room = $this->room('102', RoomStatus::Cleaning);

        $this->actingAs($this->housekeeper)
            ->from(route('app.housekeeping.index'))
            ->patch(route('app.housekeeping.rooms.update', $room), ['status' => 'available'])
            ->assertRedirect(route('app.housekeeping.index'))
            ->assertSessionHas('success', 'Habitación 102 marcada como limpia y disponible.');

        $this->assertSame(RoomStatus::Available, $room->fresh()->status);
    }

    public function test_cleaning_a_room_keeps_the_notes_the_hotel_left_on_it(): void
    {
        $room = $this->room('102', RoomStatus::Cleaning, attributes: ['notes' => 'Tiene cama extra.']);

        $this->actingAs($this->housekeeper)
            ->patch(route('app.housekeeping.rooms.update', $room), ['status' => 'available']);

        $this->assertSame('Tiene cama extra.', $room->fresh()->notes);
    }

    public function test_housekeeping_can_report_a_failure_with_a_note(): void
    {
        $room = $this->room('102', RoomStatus::Cleaning);

        $this->actingAs($this->housekeeper)
            ->patch(route('app.housekeeping.rooms.update', $room), ['status' => 'maintenance', 'notes' => '  La regadera gotea.  '])
            ->assertSessionHas('success', 'Registramos la falla de la habitación 102. Quedó en mantenimiento.');

        $room->refresh();

        $this->assertSame(RoomStatus::Maintenance, $room->status);
        $this->assertSame('La regadera gotea.', $room->notes);
    }

    public function test_reporting_a_failure_requires_a_note(): void
    {
        $room = $this->room('102', RoomStatus::Cleaning);

        foreach ([[], ['notes' => ''], ['notes' => '   ']] as $payload) {
            $this->actingAs($this->housekeeper)
                ->patch(route('app.housekeeping.rooms.update', $room), ['status' => 'maintenance', ...$payload])
                ->assertSessionHasErrors(['notes' => 'Cuéntanos qué falló para que mantenimiento pueda revisarlo.']);
        }

        $this->assertSame(RoomStatus::Cleaning, $room->fresh()->status);
    }

    public function test_the_failure_note_has_a_maximum_length(): void
    {
        $room = $this->room('102', RoomStatus::Cleaning);

        $this->actingAs($this->housekeeper)
            ->patch(route('app.housekeeping.rooms.update', $room), ['status' => 'maintenance', 'notes' => str_repeat('a', 501)])
            ->assertSessionHasErrors(['notes' => 'La nota es muy larga, usa máximo 500 caracteres.']);
    }

    public function test_marking_a_repaired_room_as_available_clears_the_failure_report(): void
    {
        $room = $this->room('201', RoomStatus::Maintenance, attributes: ['notes' => 'Fuga en la regadera.']);

        $this->actingAs($this->housekeeper)
            ->patch(route('app.housekeeping.rooms.update', $room), ['status' => 'available'])
            ->assertSessionHas('success', 'Habitación 201 reparada y marcada como disponible.');

        $room->refresh();

        $this->assertSame(RoomStatus::Available, $room->status);
        $this->assertNull($room->notes);
    }

    public function test_new_notes_replace_the_failure_report_when_the_room_is_made_available(): void
    {
        $room = $this->room('201', RoomStatus::Maintenance, attributes: ['notes' => 'Fuga en la regadera.']);

        $this->actingAs($this->housekeeper)
            ->patch(route('app.housekeeping.rooms.update', $room), ['status' => 'available', 'notes' => 'Se cambió el empaque.']);

        $this->assertSame('Se cambió el empaque.', $room->fresh()->notes);
    }

    public function test_marking_an_available_room_again_is_harmless(): void
    {
        $room = $this->room('104', RoomStatus::Available);

        $this->actingAs($this->housekeeper)
            ->patch(route('app.housekeeping.rooms.update', $room), ['status' => 'available'])
            ->assertSessionHas('success', 'La habitación 104 ya estaba disponible.');

        $this->assertSame(RoomStatus::Available, $room->fresh()->status);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function statusesHousekeepingCannotSet(): array
    {
        return [
            'cleaning' => ['cleaning'],
            'out of service' => ['out_of_service'],
            'unknown' => ['occupied'],
            'missing' => [''],
        ];
    }

    #[DataProvider('statusesHousekeepingCannotSet')]
    public function test_housekeeping_can_only_set_available_or_maintenance(string $status): void
    {
        $room = $this->room('102', RoomStatus::Cleaning);

        $this->actingAs($this->housekeeper)
            ->patch(route('app.housekeeping.rooms.update', $room), ['status' => $status, 'notes' => 'Nota'])
            ->assertSessionHasErrors('status');

        $this->assertSame(RoomStatus::Cleaning, $room->fresh()->status);
    }

    public function test_a_room_out_of_service_cannot_be_changed_from_the_board(): void
    {
        $room = $this->room('106', RoomStatus::OutOfService);

        $this->actingAs($this->housekeeper)
            ->patch(route('app.housekeeping.rooms.update', $room), ['status' => 'available'])
            ->assertSessionHasErrors(['status' => 'La habitación 106 está fuera de servicio. Avisa en recepción para cambiar su estado.']);

        $this->assertSame(RoomStatus::OutOfService, $room->fresh()->status);
    }

    public function test_an_inactive_room_cannot_be_changed_from_the_board(): void
    {
        $room = $this->room('105', RoomStatus::Cleaning, attributes: ['is_active' => false]);

        $this->actingAs($this->housekeeper)
            ->patch(route('app.housekeeping.rooms.update', $room), ['status' => 'available'])
            ->assertNotFound();

        $this->assertSame(RoomStatus::Cleaning, $room->fresh()->status);
    }

    public function test_other_roles_can_use_the_same_endpoint(): void
    {
        $room = $this->room('102', RoomStatus::Cleaning);

        $this->actingAs(User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create())
            ->patch(route('app.housekeeping.rooms.update', $room), ['status' => 'available'])
            ->assertSessionHas('success');

        $this->assertSame(RoomStatus::Available, $room->fresh()->status);
    }

    // Role restriction

    /**
     * @return array<string, array{string, string}>
     */
    public static function frontDeskEndpoints(): array
    {
        return [
            'dashboard' => ['GET', '/app/dashboard'],
            'reservations' => ['GET', '/app/reservations'],
            'guests' => ['GET', '/app/guests'],
            'guest search' => ['GET', '/app/guests/search'],
            'payments' => ['GET', '/app/payments'],
            'staff' => ['GET', '/app/staff'],
            'team' => ['GET', '/app/team'],
            'settings' => ['GET', '/app/settings'],
            'rooms' => ['GET', '/app/rooms'],
            'room types' => ['GET', '/app/room-types'],
            'create a room' => ['POST', '/app/rooms'],
            'create a guest' => ['POST', '/app/guests'],
            'create a reservation' => ['POST', '/app/reservations'],
            'change the room status' => ['PATCH', '/app/rooms/{room}/status'],
            'change a reservation status' => ['PATCH', '/app/reservations/{reservation}/status'],
            'record a payment' => ['POST', '/app/reservations/{reservation}/payments'],
        ];
    }

    #[DataProvider('frontDeskEndpoints')]
    public function test_housekeeping_staff_get_a_403_everywhere_outside_the_cleaning_board(string $method, string $uri): void
    {
        $room = $this->room('101', RoomStatus::Cleaning);
        $reservation = $this->reservation($room, '2026-11-28', '2026-11-30');

        $uri = str_replace(['{room}', '{reservation}'], [(string) $room->id, (string) $reservation->id], $uri);

        $this->actingAs($this->housekeeper)
            ->call($method, $uri, ['status' => 'available'])
            ->assertForbidden();

        $this->assertSame(RoomStatus::Cleaning, $room->fresh()->status);
    }

    public function test_housekeeping_staff_cannot_see_the_front_desk_menu_items(): void
    {
        $this->actingAs($this->housekeeper)
            ->get(route('app.housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.can.access_front_desk', false)
                ->where('auth.can.manage_staff', false)
                ->where('auth.can.manage_team', false)
                ->where('auth.can.manage_settings', false));
    }

    // Tenant isolation

    public function test_a_housekeeper_only_sees_the_rooms_of_their_own_hotel(): void
    {
        $this->room('101', RoomStatus::Cleaning);
        $this->room('B-1', RoomStatus::Cleaning, $this->hotelB);
        $this->room('B-2', RoomStatus::Available, $this->hotelB);

        $this->assertSame(['101'], array_column($this->boardProps($this->housekeeper)['rooms'], 'name'));
        $this->assertSame(['B-1', 'B-2'], array_column($this->boardProps($this->housekeeperB)['rooms'], 'name'));
    }

    public function test_a_housekeeper_cannot_update_a_room_of_another_hotel(): void
    {
        $roomOfA = $this->room('101', RoomStatus::Cleaning, attributes: ['notes' => 'Original']);

        $this->actingAs($this->housekeeperB)
            ->patch(route('app.housekeeping.rooms.update', $roomOfA), ['status' => 'maintenance', 'notes' => 'Intento de otro hotel'])
            ->assertNotFound();

        $roomOfA->refresh();

        $this->assertSame(RoomStatus::Cleaning, $roomOfA->status);
        $this->assertSame('Original', $roomOfA->notes);
    }

    public function test_arrivals_of_another_hotel_do_not_mark_a_room(): void
    {
        $roomOfA = $this->room('101', RoomStatus::Cleaning);
        $roomOfB = $this->room('101', RoomStatus::Cleaning, $this->hotelB);

        $this->reservation($roomOfB, '2026-11-28', '2026-11-30');

        $this->assertFalse($this->boardProps($this->housekeeper)['rooms'][0]['has_arrival_today']);
        $this->assertTrue($this->boardProps($this->housekeeperB)['rooms'][0]['has_arrival_today']);
        $this->assertNotSame($roomOfA->id, $roomOfB->id);
    }
}
