<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SpaceBookingStatus;
use App\Enums\UserRole;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Space;
use App\Models\SpaceBooking;
use App\Models\SpaceType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ReservationController::index includes space bookings calendar data when spaces exist.
 * Tests verify: multi-tenant isolation, date range filtering, and proper resource serialization.
 */
class ReservationIndexWithSpacesTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $ownerA;

    private User $managerA;

    private User $receptionistA;

    private User $housekeepingA;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();

        // Friday 04/12/2026, 10:00 in Mexico City.
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);

        $this->ownerA = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->managerA = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create();
        $this->receptionistA = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->housekeepingA = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();
    }

    private function createSpace(?Hotel $hotel = null, array $attributes = []): Space
    {
        $hotel ??= $this->hotelA;
        $type = SpaceType::factory()->for($hotel)->create();

        return Space::factory()->for($hotel)->create(['space_type_id' => $type->id, ...$attributes]);
    }

    private function createBooking(Space $space, array $attributes = []): SpaceBooking
    {
        return SpaceBooking::factory()->for($space->hotel)->create([
            'space_id' => $space->id,
            ...$attributes,
        ]);
    }

    // Calendar data with spaces

    #[Test]
    public function reservation_index_includes_calendar_spaces_when_hotel_has_spaces(): void
    {
        $space1 = $this->createSpace(attributes: ['name' => 'Jardín A', 'is_active' => true]);
        $space2 = $this->createSpace(attributes: ['name' => 'Salón B', 'is_active' => true]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaces', 2)
                ->where('calendarSpaces.0.name', 'Jardín A')
                ->where('calendarSpaces.1.name', 'Salón B')
        );
    }

    #[Test]
    public function reservation_index_returns_empty_calendar_spaces_when_hotel_has_no_spaces(): void
    {
        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaces', 0)
        );
    }

    #[Test]
    public function reservation_index_only_includes_active_spaces(): void
    {
        $this->createSpace(attributes: ['name' => 'Jardín A', 'is_active' => true]);
        $this->createSpace(attributes: ['name' => 'Salón B', 'is_active' => false]);
        $this->createSpace(attributes: ['name' => 'Restaurante C', 'is_active' => true]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaces', 2)
                ->where('calendarSpaces.0.name', 'Jardín A')
                ->where('calendarSpaces.1.name', 'Restaurante C')
        );
    }

    #[Test]
    public function reservation_index_spaces_are_ordered_by_name(): void
    {
        $this->createSpace(attributes: ['name' => 'Restaurante', 'is_active' => true]);
        $this->createSpace(attributes: ['name' => 'Jardín', 'is_active' => true]);
        $this->createSpace(attributes: ['name' => 'Salón', 'is_active' => true]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaces', 3)
                ->where('calendarSpaces.0.name', 'Jardín')
                ->where('calendarSpaces.1.name', 'Restaurante')
                ->where('calendarSpaces.2.name', 'Salón')
        );
    }

    #[Test]
    public function reservation_index_spaces_contain_required_fields(): void
    {
        $type = SpaceType::factory()->for($this->hotelA)->create(['name' => 'Salón de fiestas']);
        $space = Space::factory()->for($this->hotelA)->create([
            'space_type_id' => $type->id,
            'name' => 'Salón Los Arcos',
            'capacity' => 150,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaces', 1)
                ->where('calendarSpaces.0.id', $space->id)
                ->where('calendarSpaces.0.name', 'Salón Los Arcos')
                ->where('calendarSpaces.0.space_type_name', 'Salón de fiestas')
                ->where('calendarSpaces.0.capacity', 150)
        );
    }

    // Calendar data with space bookings

    #[Test]
    public function reservation_index_includes_calendar_space_bookings_within_date_range(): void
    {
        $space = $this->createSpace();

        $bookingInRange = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'start_time' => '14:00:00',
            'end_time' => '22:00:00',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        // Outside range
        $this->createBooking($space, [
            'event_date' => '2026-12-01',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $this->createBooking($space, [
            'event_date' => '2026-12-31',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 1)
                ->where('calendarSpaceBookings.0.id', $bookingInRange->id)
        );
    }

    #[Test]
    public function reservation_index_excludes_cancelled_space_bookings(): void
    {
        $space = $this->createSpace();

        $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $this->createBooking($space, [
            'event_date' => '2026-12-16',
            'status' => SpaceBookingStatus::Cancelled,
        ]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 1)
                ->where('calendarSpaceBookings.0.status', 'confirmed')
        );
    }

    #[Test]
    public function reservation_index_space_bookings_ordered_by_date_and_start_time(): void
    {
        $space = $this->createSpace();

        $b2 = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'start_time' => '18:00:00',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $b1 = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'start_time' => '14:00:00',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $b3 = $this->createBooking($space, [
            'event_date' => '2026-12-20',
            'start_time' => '10:00:00',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-14']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 3)
                ->where('calendarSpaceBookings.0.id', $b1->id)
                ->where('calendarSpaceBookings.1.id', $b2->id)
                ->where('calendarSpaceBookings.2.id', $b3->id)
        );
    }

    #[Test]
    public function reservation_index_space_bookings_contain_required_fields(): void
    {
        $space = $this->createSpace();
        $booking = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'start_time' => '14:00:00',
            'end_time' => '22:00:00',
            'event_name' => 'Boda Familia López',
            'client_name' => 'Familia López',
            'status' => SpaceBookingStatus::Confirmed,
            'total_amount' => 8000.00,
        ]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 1)
                ->where('calendarSpaceBookings.0.id', $booking->id)
                ->where('calendarSpaceBookings.0.space_id', $space->id)
                ->where('calendarSpaceBookings.0.event_name', 'Boda Familia López')
                ->where('calendarSpaceBookings.0.client_name', 'Familia López')
                ->where('calendarSpaceBookings.0.event_date', '2026-12-15')
                ->where('calendarSpaceBookings.0.start_time', '14:00')
                ->where('calendarSpaceBookings.0.end_time', '22:00')
                ->where('calendarSpaceBookings.0.status', 'confirmed')
                ->where('calendarSpaceBookings.0.total_amount', 8000)
                ->where('calendarSpaceBookings.0.paid_amount', 0)
                ->where('calendarSpaceBookings.0.balance_due', 8000)
        );
    }

    #[Test]
    public function reservation_index_space_bookings_include_paid_and_balance_amounts(): void
    {
        $space = $this->createSpace();
        $booking = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'total_amount' => 8000.00,
        ]);

        // Add a payment
        $this->actingAs($this->receptionistA)->post(
            route('app.space-bookings.payments.store', $booking),
            ['method' => 'transfer', 'amount' => 3000]
        );

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 1)
                ->where('calendarSpaceBookings.0.paid_amount', 3000)
                ->where('calendarSpaceBookings.0.balance_due', 5000)
        );
    }

    // Multi-tenant isolation

    #[Test]
    public function reservation_index_excludes_spaces_from_other_hotels(): void
    {
        $spaceA = $this->createSpace($this->hotelA, ['is_active' => true]);
        $spaceB = $this->createSpace($this->hotelB, ['is_active' => true]);

        $responseA = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));
        $responseA->assertOk();
        $responseA->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaces', 1)
                ->where('calendarSpaces.0.id', $spaceA->id)
        );

        $responseB = $this->actingAs($this->ownerB)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));
        $responseB->assertOk();
        $responseB->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaces', 1)
                ->where('calendarSpaces.0.id', $spaceB->id)
        );
    }

    #[Test]
    public function reservation_index_excludes_space_bookings_from_other_hotels(): void
    {
        $spaceA = $this->createSpace($this->hotelA);
        $spaceB = $this->createSpace($this->hotelB);

        $bookingA = $this->createBooking($spaceA, [
            'event_date' => '2026-12-15',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $bookingB = $this->createBooking($spaceB, [
            'event_date' => '2026-12-15',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $responseA = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));
        $responseA->assertOk();
        $responseA->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 1)
                ->where('calendarSpaceBookings.0.id', $bookingA->id)
        );

        $responseB = $this->actingAs($this->ownerB)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));
        $responseB->assertOk();
        $responseB->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 1)
                ->where('calendarSpaceBookings.0.id', $bookingB->id)
        );
    }

    // Permissions

    #[Test]
    public function owner_can_access_reservations_index_with_space_data(): void
    {
        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));
        $response->assertOk();
    }

    #[Test]
    public function manager_can_access_reservations_index_with_space_data(): void
    {
        $response = $this->actingAs($this->managerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));
        $response->assertOk();
    }

    #[Test]
    public function receptionist_can_access_reservations_index_with_space_data(): void
    {
        $response = $this->actingAs($this->receptionistA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));
        $response->assertOk();
    }

    #[Test]
    public function housekeeping_cannot_access_reservations_index(): void
    {
        $response = $this->actingAs($this->housekeepingA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));
        $response->assertForbidden();
    }
}
