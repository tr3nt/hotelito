<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoomManagementTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $ownerA;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);
        $this->ownerA = User::factory()->for($this->hotelA)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function roomTypeFor(Hotel $hotel, array $attributes = []): RoomType
    {
        return RoomType::factory()->for($hotel)->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function roomFor(Hotel $hotel, array $attributes = []): Room
    {
        return Room::factory()->for($hotel)->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function roomTypePayload(array $overrides = []): array
    {
        return [
            'name' => 'Suite Bugambilia',
            'description' => 'Suite con terraza.',
            'base_price' => '1450.00',
            'max_guests' => 3,
            'bed_configuration' => '1 cama King',
            'is_active' => true,
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function roomPayload(RoomType $roomType, array $overrides = []): array
    {
        return [
            'room_type_id' => $roomType->id,
            'name' => '101',
            'floor' => 'Planta baja',
            'status' => RoomStatus::Available->value,
            'notes' => null,
            'is_active' => true,
            ...$overrides,
        ];
    }

    // Access

    public function test_guests_are_redirected_to_login_from_every_room_route(): void
    {
        $roomType = $this->roomTypeFor($this->hotelA);
        $room = $this->roomFor($this->hotelA, ['room_type_id' => $roomType->id]);

        $this->get(route('app.rooms.index'))->assertRedirect(route('login'));
        $this->get(route('app.room-types.index'))->assertRedirect(route('login'));
        $this->post(route('app.rooms.store'), [])->assertRedirect(route('login'));
        $this->patch(route('app.rooms.status.update', $room), ['status' => 'cleaning'])->assertRedirect(route('login'));
        $this->delete(route('app.room-types.destroy', $roomType))->assertRedirect(route('login'));
    }

    public function test_users_of_an_inactive_hotel_cannot_open_the_room_list(): void
    {
        $user = User::factory()->for(Hotel::factory()->inactive())->create();

        $this->actingAs($user)->get(route('app.rooms.index'))->assertRedirect(route('login'));
    }

    // Room types: CRUD

    public function test_room_type_list_shows_rate_capacity_and_room_count(): void
    {
        $roomType = $this->roomTypeFor($this->hotelA, ['name' => 'Suite Los Arcos', 'base_price' => 1650]);
        $this->roomFor($this->hotelA, ['room_type_id' => $roomType->id, 'name' => '201']);
        $this->roomFor($this->hotelA, ['room_type_id' => $roomType->id, 'name' => '202']);

        $this->actingAs($this->ownerA)
            ->get(route('app.room-types.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/RoomTypes/Index')
                ->has('roomTypes', 1)
                ->where('roomTypes.0.name', 'Suite Los Arcos')
                ->where('roomTypes.0.base_price', 1650)
                ->where('roomTypes.0.rooms_count', 2));
    }

    public function test_a_room_type_can_be_created_in_the_hotel_of_the_user(): void
    {
        $this->actingAs($this->ownerA)
            ->from(route('app.room-types.index'))
            ->post(route('app.room-types.store'), $this->roomTypePayload())
            ->assertRedirect(route('app.room-types.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('room_types', [
            'hotel_id' => $this->hotelA->id,
            'name' => 'Suite Bugambilia',
            'base_price' => '1450.00',
            'max_guests' => 3,
            'bed_configuration' => '1 cama King',
            'is_active' => true,
        ]);
    }

    public function test_a_hotel_id_sent_in_the_payload_is_ignored_when_creating_a_room_type(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.room-types.store'), $this->roomTypePayload(['hotel_id' => $this->hotelB->id]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('room_types', ['name' => 'Suite Bugambilia', 'hotel_id' => $this->hotelA->id]);
        $this->assertDatabaseMissing('room_types', ['hotel_id' => $this->hotelB->id]);
    }

    public function test_a_room_type_can_be_updated_and_keep_its_own_name(): void
    {
        $roomType = $this->roomTypeFor($this->hotelA, ['name' => 'Suite Los Arcos', 'base_price' => 1650]);

        $this->actingAs($this->ownerA)
            ->put(route('app.room-types.update', $roomType), $this->roomTypePayload([
                'name' => 'Suite Los Arcos',
                'base_price' => '1800.50',
                'is_active' => false,
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('room_types', [
            'id' => $roomType->id,
            'name' => 'Suite Los Arcos',
            'base_price' => '1800.50',
            'is_active' => false,
        ]);
    }

    public function test_a_room_type_without_rooms_can_be_deleted(): void
    {
        $roomType = $this->roomTypeFor($this->hotelA);

        $this->actingAs($this->ownerA)
            ->delete(route('app.room-types.destroy', $roomType))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('room_types', ['id' => $roomType->id]);
    }

    public function test_a_room_type_with_rooms_cannot_be_deleted(): void
    {
        $roomType = $this->roomTypeFor($this->hotelA, ['name' => 'Suite Los Arcos']);
        $this->roomFor($this->hotelA, ['room_type_id' => $roomType->id]);

        $this->actingAs($this->ownerA)
            ->delete(route('app.room-types.destroy', $roomType))
            ->assertSessionHas(
                'error',
                'No puedes eliminar «Suite Los Arcos» porque tiene habitaciones asignadas. Cambia o elimina esas habitaciones primero.',
            );

        $this->assertDatabaseHas('room_types', ['id' => $roomType->id]);
    }

    // Room types: validation

    public function test_creating_a_room_type_without_data_shows_each_required_message(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.room-types.store'), [])
            ->assertSessionHasErrors([
                'name' => 'Escribe el nombre del tipo de habitación.',
                'base_price' => 'Escribe la tarifa base por noche.',
                'max_guests' => 'Indica cuántas personas caben como máximo.',
                'is_active' => 'Indica si el tipo de habitación está activo.',
            ]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidRoomTypeInputs(): array
    {
        return [
            'price of zero' => [['base_price' => 0], 'base_price', 'La tarifa base debe ser mayor a $0.00.'],
            'price with three decimals' => [['base_price' => '10.555'], 'base_price', 'La tarifa base solo puede tener hasta 2 decimales.'],
            'price that is not a number' => [['base_price' => 'mucho'], 'base_price', 'La tarifa base debe ser un número, por ejemplo 1450 o 1450.50.'],
            'no guests' => [['max_guests' => 0], 'max_guests', 'La capacidad debe ser de al menos 1 persona.'],
            'too many guests' => [['max_guests' => 21], 'max_guests', 'La capacidad máxima permitida es de 20 personas.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidRoomTypeInputs')]
    public function test_invalid_room_type_values_are_rejected_with_a_friendly_message(array $input, string $field, string $message): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.room-types.store'), $this->roomTypePayload($input))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('room_types', 0);
    }

    public function test_room_type_names_are_unique_only_inside_the_same_hotel(): void
    {
        $this->roomTypeFor($this->hotelA, ['name' => 'Suite Bugambilia']);

        $this->actingAs($this->ownerA)
            ->post(route('app.room-types.store'), $this->roomTypePayload())
            ->assertSessionHasErrors(['name' => 'Ya tienes un tipo de habitación con ese nombre. Elige otro nombre.']);

        $this->actingAs($this->ownerB)
            ->post(route('app.room-types.store'), $this->roomTypePayload())
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('room_types', ['hotel_id' => $this->hotelB->id, 'name' => 'Suite Bugambilia']);
    }

    public function test_a_room_type_cannot_take_the_name_of_another_room_type_of_the_same_hotel(): void
    {
        $this->roomTypeFor($this->hotelA, ['name' => 'Suite Bugambilia']);
        $other = $this->roomTypeFor($this->hotelA, ['name' => 'Habitación Estándar']);

        $this->actingAs($this->ownerA)
            ->put(route('app.room-types.update', $other), $this->roomTypePayload(['name' => 'Suite Bugambilia']))
            ->assertSessionHasErrors('name');
    }

    // Rooms: listing and filters

    public function test_room_list_returns_rooms_with_type_rate_floor_and_status_options(): void
    {
        $roomType = $this->roomTypeFor($this->hotelA, ['name' => 'Habitación Estándar', 'base_price' => 950]);
        $this->roomFor($this->hotelA, [
            'room_type_id' => $roomType->id,
            'name' => '101',
            'floor' => 'Planta baja',
            'status' => RoomStatus::Cleaning,
        ]);

        $this->actingAs($this->ownerA)
            ->get(route('app.rooms.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Rooms/Index')
                ->has('rooms', 1)
                ->where('rooms.0.name', '101')
                ->where('rooms.0.floor', 'Planta baja')
                ->where('rooms.0.status', 'cleaning')
                ->where('rooms.0.room_type.name', 'Habitación Estándar')
                ->where('rooms.0.room_type.base_price', 950)
                ->where('totalRooms', 1)
                ->has('roomTypes', 1)
                ->has('statuses', 4)
                ->where('statuses.1', [
                    'value' => 'cleaning',
                    'label' => 'En limpieza',
                    'color' => 'warning',
                    'icon' => 'mdi-broom',
                ]));
    }

    public function test_room_list_can_be_filtered_by_search_type_and_status(): void
    {
        $standard = $this->roomTypeFor($this->hotelA, ['name' => 'Estándar']);
        $suite = $this->roomTypeFor($this->hotelA, ['name' => 'Suite']);
        $this->roomFor($this->hotelA, ['room_type_id' => $standard->id, 'name' => '101']);
        $this->roomFor($this->hotelA, ['room_type_id' => $standard->id, 'name' => '102', 'status' => RoomStatus::Cleaning]);
        $this->roomFor($this->hotelA, ['room_type_id' => $suite->id, 'name' => 'Cabaña Copal', 'status' => RoomStatus::Cleaning]);

        $this->actingAs($this->ownerA);

        $this->get(route('app.rooms.index', ['search' => 'copal']))
            ->assertInertia(fn (Assert $page) => $page->has('rooms', 1)->where('rooms.0.name', 'Cabaña Copal'));

        $this->get(route('app.rooms.index', ['room_type_id' => $standard->id]))
            ->assertInertia(fn (Assert $page) => $page->has('rooms', 2)->where('filters.room_type_id', $standard->id));

        $this->get(route('app.rooms.index', ['status' => 'cleaning']))
            ->assertInertia(fn (Assert $page) => $page->has('rooms', 2)->where('filters.status', 'cleaning'));

        $this->get(route('app.rooms.index', ['room_type_id' => $standard->id, 'status' => 'cleaning', 'search' => '102']))
            ->assertInertia(fn (Assert $page) => $page->has('rooms', 1)->where('rooms.0.name', '102'));
    }

    public function test_an_unknown_status_filter_is_ignored(): void
    {
        $this->roomFor($this->hotelA);

        $this->actingAs($this->ownerA)
            ->get(route('app.rooms.index', ['status' => 'haunted']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('rooms', 1)->where('filters.status', null));
    }

    public function test_the_room_list_reports_when_the_hotel_has_no_room_types_yet(): void
    {
        $this->actingAs($this->ownerA)
            ->get(route('app.rooms.index'))
            ->assertInertia(fn (Assert $page) => $page->has('roomTypes', 0)->has('rooms', 0)->where('totalRooms', 0));
    }

    // Rooms: CRUD and quick status change

    public function test_a_room_can_be_created_in_the_hotel_of_the_user(): void
    {
        $roomType = $this->roomTypeFor($this->hotelA);

        $this->actingAs($this->ownerA)
            ->from(route('app.rooms.index'))
            ->post(route('app.rooms.store'), $this->roomPayload($roomType, ['name' => 'Cabaña Copal', 'notes' => 'Vista al jardín']))
            ->assertRedirect(route('app.rooms.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('rooms', [
            'hotel_id' => $this->hotelA->id,
            'room_type_id' => $roomType->id,
            'name' => 'Cabaña Copal',
            'floor' => 'Planta baja',
            'status' => 'available',
            'notes' => 'Vista al jardín',
            'is_active' => true,
        ]);
    }

    public function test_a_hotel_id_sent_in_the_payload_is_ignored_when_creating_a_room(): void
    {
        $roomType = $this->roomTypeFor($this->hotelA);

        $this->actingAs($this->ownerA)
            ->post(route('app.rooms.store'), $this->roomPayload($roomType, ['hotel_id' => $this->hotelB->id]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('rooms', ['name' => '101', 'hotel_id' => $this->hotelA->id]);
        $this->assertDatabaseMissing('rooms', ['hotel_id' => $this->hotelB->id]);
    }

    public function test_a_room_can_be_updated_and_keep_its_own_name(): void
    {
        $roomType = $this->roomTypeFor($this->hotelA);
        $otherType = $this->roomTypeFor($this->hotelA);
        $room = $this->roomFor($this->hotelA, ['room_type_id' => $roomType->id, 'name' => '101']);

        $this->actingAs($this->ownerA)
            ->put(route('app.rooms.update', $room), $this->roomPayload($otherType, [
                'name' => '101',
                'floor' => 'Primer piso',
                'status' => RoomStatus::Maintenance->value,
                'is_active' => false,
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('rooms', [
            'id' => $room->id,
            'room_type_id' => $otherType->id,
            'floor' => 'Primer piso',
            'status' => 'maintenance',
            'is_active' => false,
        ]);
    }

    public function test_the_status_of_a_room_can_be_changed_with_a_single_request(): void
    {
        $room = $this->roomFor($this->hotelA, ['name' => '101', 'status' => RoomStatus::Cleaning]);

        $this->actingAs($this->ownerA)
            ->patch(route('app.rooms.status.update', $room), ['status' => RoomStatus::Available->value])
            ->assertSessionHas('success', 'La habitación «101» ahora está: Limpia / Lista.');

        $this->assertSame(RoomStatus::Available, $room->fresh()->status);
    }

    public function test_the_status_change_rejects_values_outside_the_enum(): void
    {
        $room = $this->roomFor($this->hotelA, ['status' => RoomStatus::Cleaning]);

        $this->actingAs($this->ownerA)
            ->patch(route('app.rooms.status.update', $room), ['status' => 'occupied'])
            ->assertSessionHasErrors(['status' => 'El estado elegido no es válido. Elige uno de la lista.']);

        $this->actingAs($this->ownerA)
            ->patch(route('app.rooms.status.update', $room), [])
            ->assertSessionHasErrors(['status' => 'Elige el nuevo estado de la habitación.']);

        $this->assertSame(RoomStatus::Cleaning, $room->fresh()->status);
    }

    public function test_a_room_can_be_deleted(): void
    {
        $room = $this->roomFor($this->hotelA);

        $this->actingAs($this->ownerA)
            ->delete(route('app.rooms.destroy', $room))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('rooms', ['id' => $room->id]);
    }

    public function test_creating_a_room_without_data_shows_each_required_message(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.rooms.store'), [])
            ->assertSessionHasErrors([
                'room_type_id' => 'Elige el tipo de habitación.',
                'name' => 'Escribe el número o nombre de la habitación.',
                'status' => 'Elige el estado de la habitación.',
                'is_active' => 'Indica si la habitación está activa.',
            ]);
    }

    // Rooms: unique names per hotel

    public function test_two_hotels_can_each_have_a_room_named_101_but_one_hotel_cannot_have_two(): void
    {
        $typeA = $this->roomTypeFor($this->hotelA);
        $typeB = $this->roomTypeFor($this->hotelB);

        $this->actingAs($this->ownerA)
            ->post(route('app.rooms.store'), $this->roomPayload($typeA))
            ->assertSessionHasNoErrors();

        $this->actingAs($this->ownerB)
            ->post(route('app.rooms.store'), $this->roomPayload($typeB))
            ->assertSessionHasNoErrors();

        $this->actingAs($this->ownerA)
            ->post(route('app.rooms.store'), $this->roomPayload($typeA))
            ->assertSessionHasErrors(['name' => 'Ya tienes una habitación con ese número o nombre. Elige otro.']);

        $this->assertDatabaseHas('rooms', ['hotel_id' => $this->hotelA->id, 'name' => '101']);
        $this->assertDatabaseHas('rooms', ['hotel_id' => $this->hotelB->id, 'name' => '101']);
        $this->assertDatabaseCount('rooms', 2);
    }

    public function test_a_room_cannot_take_the_name_of_another_room_of_the_same_hotel(): void
    {
        $roomType = $this->roomTypeFor($this->hotelA);
        $this->roomFor($this->hotelA, ['room_type_id' => $roomType->id, 'name' => '101']);
        $other = $this->roomFor($this->hotelA, ['room_type_id' => $roomType->id, 'name' => '102']);

        $this->actingAs($this->ownerA)
            ->put(route('app.rooms.update', $other), $this->roomPayload($roomType, ['name' => '101']))
            ->assertSessionHasErrors('name');
    }

    // Tenant isolation

    public function test_a_hotel_does_not_see_rooms_or_room_types_of_another_hotel(): void
    {
        $typeA = $this->roomTypeFor($this->hotelA, ['name' => 'Suite Los Arcos']);
        $this->roomFor($this->hotelA, ['room_type_id' => $typeA->id, 'name' => '201']);
        $typeB = $this->roomTypeFor($this->hotelB, ['name' => 'Junior Suite Talavera']);
        $this->roomFor($this->hotelB, ['room_type_id' => $typeB->id, 'name' => '101']);

        $this->actingAs($this->ownerB)
            ->get(route('app.rooms.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('rooms', 1)
                ->where('rooms.0.name', '101')
                ->has('roomTypes', 1)
                ->where('roomTypes.0.name', 'Junior Suite Talavera')
                ->where('totalRooms', 1));

        $this->actingAs($this->ownerB)
            ->get(route('app.room-types.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('roomTypes', 1)
                ->where('roomTypes.0.name', 'Junior Suite Talavera')
                ->where('roomTypes.0.rooms_count', 1));
    }

    public function test_the_room_type_filter_cannot_be_used_to_peek_at_rooms_of_another_hotel(): void
    {
        $typeA = $this->roomTypeFor($this->hotelA);
        $this->roomFor($this->hotelA, ['room_type_id' => $typeA->id]);

        $this->actingAs($this->ownerB)
            ->get(route('app.rooms.index', ['room_type_id' => $typeA->id]))
            ->assertInertia(fn (Assert $page) => $page->has('rooms', 0));
    }

    public function test_a_hotel_gets_404_when_it_tries_to_change_a_room_of_another_hotel(): void
    {
        $typeA = $this->roomTypeFor($this->hotelA);
        $typeB = $this->roomTypeFor($this->hotelB);
        $roomOfA = $this->roomFor($this->hotelA, [
            'room_type_id' => $typeA->id,
            'name' => '101',
            'status' => RoomStatus::Cleaning,
        ]);

        $this->actingAs($this->ownerB);

        $this->put(route('app.rooms.update', $roomOfA), $this->roomPayload($typeB, ['name' => 'Hackeada']))->assertNotFound();
        $this->patch(route('app.rooms.status.update', $roomOfA), ['status' => 'available'])->assertNotFound();
        $this->delete(route('app.rooms.destroy', $roomOfA))->assertNotFound();

        $this->assertDatabaseHas('rooms', [
            'id' => $roomOfA->id,
            'hotel_id' => $this->hotelA->id,
            'name' => '101',
            'status' => 'cleaning',
        ]);
    }

    public function test_a_hotel_gets_404_when_it_tries_to_change_a_room_type_of_another_hotel(): void
    {
        $typeA = $this->roomTypeFor($this->hotelA, ['name' => 'Suite Los Arcos']);

        $this->actingAs($this->ownerB);

        $this->put(route('app.room-types.update', $typeA), $this->roomTypePayload(['name' => 'Hackeada']))->assertNotFound();
        $this->delete(route('app.room-types.destroy', $typeA))->assertNotFound();

        $this->assertDatabaseHas('room_types', ['id' => $typeA->id, 'name' => 'Suite Los Arcos']);
    }

    public function test_a_hotel_cannot_create_a_room_with_a_room_type_of_another_hotel(): void
    {
        $typeOfA = $this->roomTypeFor($this->hotelA);

        $this->actingAs($this->ownerB)
            ->postJson(route('app.rooms.store'), $this->roomPayload($typeOfA))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'room_type_id' => 'El tipo de habitación elegido no existe en tu hotel. Elige uno de la lista.',
            ]);

        $this->assertDatabaseCount('rooms', 0);
    }

    public function test_a_hotel_cannot_move_one_of_its_rooms_to_a_room_type_of_another_hotel(): void
    {
        $typeOfA = $this->roomTypeFor($this->hotelA);
        $typeOfB = $this->roomTypeFor($this->hotelB);
        $roomOfB = $this->roomFor($this->hotelB, ['room_type_id' => $typeOfB->id]);

        $this->actingAs($this->ownerB)
            ->putJson(route('app.rooms.update', $roomOfB), $this->roomPayload($typeOfA, ['name' => $roomOfB->name]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('room_type_id');

        $this->assertSame($typeOfB->id, $roomOfB->fresh()->room_type_id);
    }

    // Dashboard

    public function test_the_dashboard_counts_the_active_rooms_of_the_hotel_by_status(): void
    {
        $roomType = $this->roomTypeFor($this->hotelA);
        $this->roomFor($this->hotelA, ['room_type_id' => $roomType->id]);
        $this->roomFor($this->hotelA, ['room_type_id' => $roomType->id]);
        $this->roomFor($this->hotelA, ['room_type_id' => $roomType->id, 'status' => RoomStatus::Cleaning]);
        $this->roomFor($this->hotelA, ['room_type_id' => $roomType->id, 'status' => RoomStatus::Maintenance]);
        $this->roomFor($this->hotelA, ['room_type_id' => $roomType->id, 'status' => RoomStatus::OutOfService]);
        $this->roomFor($this->hotelA, ['room_type_id' => $roomType->id])->update(['is_active' => false]);
        $this->roomFor($this->hotelB);

        $this->actingAs($this->ownerA)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.active_rooms', 5)
                ->where('stats.available_rooms', 2)
                ->where('stats.cleaning_rooms', 1)
                ->where('stats.maintenance_rooms', 1));
    }

    public function test_the_dashboard_shows_zero_rooms_for_a_new_hotel(): void
    {
        $this->roomFor($this->hotelB);

        $this->actingAs($this->ownerA)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.active_rooms', 0)
                ->where('stats.available_rooms', 0)
                ->where('stats.cleaning_rooms', 0)
                ->where('stats.maintenance_rooms', 0));
    }

    // Factories and enum

    public function test_the_room_factory_keeps_the_room_and_its_type_in_the_same_hotel(): void
    {
        $room = $this->roomFor($this->hotelA);

        $this->assertSame($this->hotelA->id, $room->hotel_id);
        $this->assertSame($this->hotelA->id, RoomType::query()->withoutGlobalScopes()->findOrFail($room->room_type_id)->hotel_id);
    }

    public function test_room_status_exposes_label_color_and_icon(): void
    {
        $this->assertSame(
            [
                ['value' => 'available', 'label' => 'Limpia / Lista', 'color' => 'success', 'icon' => 'mdi-check-circle-outline'],
                ['value' => 'cleaning', 'label' => 'En limpieza', 'color' => 'warning', 'icon' => 'mdi-broom'],
                ['value' => 'maintenance', 'label' => 'Mantenimiento', 'color' => 'error', 'icon' => 'mdi-wrench-outline'],
                ['value' => 'out_of_service', 'label' => 'Fuera de servicio', 'color' => 'grey', 'icon' => 'mdi-cancel'],
            ],
            RoomStatus::options(),
        );
    }

    // Occupancy is derived from checked-in reservations, not stored on the room

    private function stay(Room $room, ReservationStatus $status, string $checkIn = '2026-11-28', string $checkOut = '2026-11-30', ?Guest $guest = null): Reservation
    {
        return Reservation::factory()
            ->for($room->hotel)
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
    private function roomsProps(User $user, array $query = []): array
    {
        $props = [];

        $this->actingAs($user)
            ->get(route('app.rooms.index', $query))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    public function test_a_room_with_a_checked_in_reservation_is_occupied_until_check_out(): void
    {
        $room = $this->roomFor($this->hotelA, ['name' => '101', 'status' => RoomStatus::Available]);
        $guest = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Jorge Luis', 'last_name' => 'Treviño']);
        $reservation = $this->stay($room, ReservationStatus::CheckedIn, guest: $guest);

        // The cleaning status stays "Limpia / Lista" while the guest is in the room.
        $this->actingAs($this->ownerA)
            ->get(route('app.rooms.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('rooms.0.status', 'available')
                ->where('rooms.0.is_occupied', true)
                ->where('rooms.0.current_stay', [
                    'reservation_id' => $reservation->id,
                    'code' => $reservation->code,
                    'guest_name' => 'Jorge Luis Treviño',
                    'check_out_date' => '30/11/2026',
                ]));

        $this->actingAs($this->ownerA)
            ->patch(route('app.reservations.status.update', $reservation), ['status' => 'checked_out'])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->ownerA)
            ->get(route('app.rooms.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('rooms.0.is_occupied', false)
                ->where('rooms.0.current_stay', null)
                ->where('rooms.0.status', 'cleaning'));
    }

    public function test_only_checked_in_reservations_make_a_room_occupied(): void
    {
        foreach ([
            ReservationStatus::Pending,
            ReservationStatus::Confirmed,
            ReservationStatus::CheckedOut,
            ReservationStatus::Cancelled,
            ReservationStatus::NoShow,
        ] as $index => $status) {
            $room = $this->roomFor($this->hotelA, ['name' => 'R'.$index]);
            $this->stay($room, $status);
        }

        $rooms = $this->roomsProps($this->ownerA)['rooms'];

        $this->assertCount(5, $rooms);
        $this->assertSame([false], array_values(array_unique(array_column($rooms, 'is_occupied'))));
        $this->assertSame([null], array_values(array_unique(array_column($rooms, 'current_stay'))));
    }

    public function test_the_current_stay_keeps_the_name_of_an_archived_guest(): void
    {
        $room = $this->roomFor($this->hotelA);
        $guest = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Ana', 'last_name' => 'Soto']);
        $this->stay($room, ReservationStatus::CheckedIn, guest: $guest);
        $guest->delete();

        $this->assertSame('Ana Soto', $this->roomsProps($this->ownerA)['rooms'][0]['current_stay']['guest_name']);
    }

    public function test_rooms_can_be_filtered_by_occupancy(): void
    {
        $occupied = $this->roomFor($this->hotelA, ['name' => '101']);
        $vacant = $this->roomFor($this->hotelA, ['name' => '102']);
        $this->stay($occupied, ReservationStatus::CheckedIn);
        $this->stay($vacant, ReservationStatus::Confirmed, '2026-12-01', '2026-12-03');

        $this->assertSame(['101', '102'], array_column($this->roomsProps($this->ownerA)['rooms'], 'name'));
        $this->assertSame(['101', '102'], array_column($this->roomsProps($this->ownerA, ['occupancy' => 'all'])['rooms'], 'name'));
        $this->assertSame(['101'], array_column($this->roomsProps($this->ownerA, ['occupancy' => 'occupied'])['rooms'], 'name'));
        $this->assertSame(['102'], array_column($this->roomsProps($this->ownerA, ['occupancy' => 'vacant'])['rooms'], 'name'));

        $props = $this->roomsProps($this->ownerA, ['occupancy' => 'occupied']);

        $this->assertSame('occupied', $props['filters']['occupancy']);
        $this->assertSame(2, $props['totalRooms']);
        $this->assertNull($this->roomsProps($this->ownerA, ['occupancy' => 'nonsense'])['filters']['occupancy']);
    }

    public function test_the_occupancy_filter_combines_with_the_cleaning_status(): void
    {
        $this->stay($this->roomFor($this->hotelA, ['name' => '101', 'status' => RoomStatus::Available]), ReservationStatus::CheckedIn);
        $this->stay($this->roomFor($this->hotelA, ['name' => '102', 'status' => RoomStatus::Cleaning]), ReservationStatus::CheckedIn);
        $this->roomFor($this->hotelA, ['name' => '103', 'status' => RoomStatus::Available]);

        $props = $this->roomsProps($this->ownerA, ['occupancy' => 'occupied', 'status' => 'available']);

        $this->assertSame(['101'], array_column($props['rooms'], 'name'));
    }

    public function test_a_stay_of_another_hotel_never_marks_a_room_as_occupied(): void
    {
        $roomA = $this->roomFor($this->hotelA, ['name' => '101']);
        $roomB = $this->roomFor($this->hotelB, ['name' => '101']);
        $this->stay($roomB, ReservationStatus::CheckedIn);

        $this->assertFalse($this->roomsProps($this->ownerA)['rooms'][0]['is_occupied']);
        $this->assertTrue($this->roomsProps($this->ownerB)['rooms'][0]['is_occupied']);
        $this->assertNotSame($roomA->id, $roomB->id);
    }
}
