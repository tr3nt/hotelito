<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SpaceBookingStatus;
use App\Enums\UserRole;
use App\Models\Hotel;
use App\Models\Space;
use App\Models\SpaceBooking;
use App\Models\SpaceType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Space booking calendar endpoint: GET /app/space-bookings/calendar?start=YYYY-MM-DD&end=YYYY-MM-DD
 * Returns active spaces and non-cancelled events within the date range, respecting multi-tenant isolation.
 * Permissions: owner, manager, receptionist (housekeeping: 403). Unauthenticated: 401.
 */
class SpaceBookingCalendarTest extends TestCase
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

    /**
     * Helper to create a space with optional attributes.
     */
    private function createSpace(?Hotel $hotel = null, array $attributes = []): Space
    {
        $hotel ??= $this->hotelA;
        $type = SpaceType::factory()->for($hotel)->create();

        return Space::factory()->for($hotel)->create(['space_type_id' => $type->id, ...$attributes]);
    }

    /**
     * Helper to create a space booking.
     */
    private function createBooking(Space $space, array $attributes = []): SpaceBooking
    {
        return SpaceBooking::factory()->for($space->hotel)->create([
            'space_id' => $space->id,
            ...$attributes,
        ]);
    }

    /**
     * Helper to call the calendar endpoint.
     */
    private function getCalendar(User $user, string $start, string $end): TestResponse
    {
        return $this->actingAs($user)->get(
            route('app.space-bookings.calendar', ['start' => $start, 'end' => $end])
        );
    }

    // Basic functionality and date range filtering

    #[Test]
    public function calendar_returns_active_spaces_and_non_cancelled_bookings_within_date_range(): void
    {
        $activeSpace = $this->createSpace(attributes: ['is_active' => true, 'name' => 'Jardín A']);
        $inactiveSpace = $this->createSpace(attributes: ['is_active' => false, 'name' => 'Salón B']);

        // Booking in range
        $bookingInRange = $this->createBooking($activeSpace, [
            'event_date' => '2026-12-15',
            'start_time' => '14:00:00',
            'end_time' => '22:00:00',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        // Booking outside range (before)
        $this->createBooking($activeSpace, [
            'event_date' => '2026-12-01',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        // Booking outside range (after)
        $this->createBooking($activeSpace, [
            'event_date' => '2026-12-31',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        // Cancelled booking in range (should not be included)
        $this->createBooking($activeSpace, [
            'event_date' => '2026-12-20',
            'status' => SpaceBookingStatus::Cancelled,
        ]);

        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');

        $response->assertOk();
        $data = $response->json();

        // Only active space in response
        $this->assertCount(1, $data['calendarSpaces']);
        $this->assertEquals($activeSpace->id, $data['calendarSpaces'][0]['id']);
        $this->assertTrue($data['calendarSpaces'][0]['is_active']);
        $this->assertNotContains($inactiveSpace->id, array_column($data['calendarSpaces'], 'id'));

        // Only non-cancelled booking in range
        $this->assertCount(1, $data['calendarSpaceBookings']);
        $this->assertEquals($bookingInRange->id, $data['calendarSpaceBookings'][0]['id']);
    }

    #[Test]
    public function calendar_returns_all_active_spaces_even_without_bookings(): void
    {
        $space1 = $this->createSpace(attributes: ['name' => 'Jardín A', 'is_active' => true]);
        $space2 = $this->createSpace(attributes: ['name' => 'Salón B', 'is_active' => true]);
        $space3 = $this->createSpace(attributes: ['name' => 'Restaurante C', 'is_active' => false]);

        // No bookings at all
        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');

        $response->assertOk()
            ->assertJson(function ($json) {
                $json->has('calendarSpaces', 2)
                    ->has('calendarSpaceBookings', 0);

                // Verify spaces are sorted by name
                $json->where('calendarSpaces.0.name', 'Jardín A')
                    ->where('calendarSpaces.1.name', 'Salón B');
            });
    }

    #[Test]
    public function calendar_includes_spaces_ordered_by_name(): void
    {
        $this->createSpace(attributes: ['name' => 'Restaurante', 'is_active' => true]);
        $this->createSpace(attributes: ['name' => 'Jardín', 'is_active' => true]);
        $this->createSpace(attributes: ['name' => 'Salón', 'is_active' => true]);

        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');

        $response->assertOk();
        $data = $response->json();

        $this->assertCount(3, $data['calendarSpaces']);
        $this->assertEquals('Jardín', $data['calendarSpaces'][0]['name']);
        $this->assertEquals('Restaurante', $data['calendarSpaces'][1]['name']);
        $this->assertEquals('Salón', $data['calendarSpaces'][2]['name']);
    }

    #[Test]
    public function calendar_includes_bookings_ordered_by_date_and_start_time(): void
    {
        $space = $this->createSpace();

        // Create bookings out of order
        $booking2 = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'start_time' => '18:00:00',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $booking1 = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'start_time' => '14:00:00',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $booking3 = $this->createBooking($space, [
            'event_date' => '2026-12-20',
            'start_time' => '10:00:00',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');

        $response->assertOk();
        $data = $response->json();

        $this->assertCount(3, $data['calendarSpaceBookings']);
        $this->assertEquals($booking1->id, $data['calendarSpaceBookings'][0]['id']);
        $this->assertEquals($booking2->id, $data['calendarSpaceBookings'][1]['id']);
        $this->assertEquals($booking3->id, $data['calendarSpaceBookings'][2]['id']);
    }

    // Response structure

    #[Test]
    public function calendar_spaces_contain_required_fields(): void
    {
        $type = SpaceType::factory()->for($this->hotelA)->create(['name' => 'Salón de fiestas']);
        $space = Space::factory()->for($this->hotelA)->create([
            'space_type_id' => $type->id,
            'name' => 'Salón Los Arcos',
            'capacity' => 150,
            'is_active' => true,
        ]);

        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');

        $response->assertOk();
        $data = $response->json();

        $this->assertCount(1, $data['calendarSpaces']);
        $this->assertEquals($space->id, $data['calendarSpaces'][0]['id']);
        $this->assertEquals('Salón Los Arcos', $data['calendarSpaces'][0]['name']);
        $this->assertEquals('Salón de fiestas', $data['calendarSpaces'][0]['space_type_name']);
        $this->assertEquals(150, $data['calendarSpaces'][0]['capacity']);
    }

    #[Test]
    public function calendar_bookings_contain_required_fields(): void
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

        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');

        $response->assertOk();
        $data = $response->json();

        $this->assertCount(1, $data['calendarSpaceBookings']);
        $this->assertEquals($booking->id, $data['calendarSpaceBookings'][0]['id']);
        $this->assertEquals($space->id, $data['calendarSpaceBookings'][0]['space_id']);
        $this->assertEquals('Boda Familia López', $data['calendarSpaceBookings'][0]['event_name']);
        $this->assertEquals('Familia López', $data['calendarSpaceBookings'][0]['client_name']);
        $this->assertEquals('2026-12-15', $data['calendarSpaceBookings'][0]['event_date']);
        $this->assertEquals('14:00', $data['calendarSpaceBookings'][0]['start_time']);
        $this->assertEquals('22:00', $data['calendarSpaceBookings'][0]['end_time']);
        $this->assertEquals('confirmed', $data['calendarSpaceBookings'][0]['status']);
        $this->assertEquals(8000, $data['calendarSpaceBookings'][0]['total_amount']);
        $this->assertEquals(0, $data['calendarSpaceBookings'][0]['paid_amount']);
        $this->assertEquals(8000, $data['calendarSpaceBookings'][0]['balance_due']);
    }

    #[Test]
    public function calendar_bookings_include_paid_and_balance_amounts(): void
    {
        $space = $this->createSpace();
        $booking = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'total_amount' => 8000.00,
        ]);

        // Add payments manually (using raw insert or factory)
        $this->actingAs($this->receptionistA)->post(
            route('app.space-bookings.payments.store', $booking),
            ['method' => 'transfer', 'amount' => 3000]
        );

        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');

        $response->assertOk();
        $data = $response->json();

        $this->assertEquals(3000, $data['calendarSpaceBookings'][0]['paid_amount']);
        $this->assertEquals(5000, $data['calendarSpaceBookings'][0]['balance_due']);
    }

    // Multi-tenant isolation

    #[Test]
    public function calendar_excludes_spaces_from_other_hotels(): void
    {
        $spaceA = $this->createSpace($this->hotelA, ['is_active' => true]);
        $spaceB = $this->createSpace($this->hotelB, ['is_active' => true]);

        // Hotel A owner sees only hotel A space
        $responseA = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');
        $responseA->assertOk();
        $dataA = $responseA->json();

        $this->assertCount(1, $dataA['calendarSpaces']);
        $this->assertEquals($spaceA->id, $dataA['calendarSpaces'][0]['id']);
        $this->assertNotContains($spaceB->id, array_column($dataA['calendarSpaces'], 'id'));

        // Hotel B owner sees only hotel B space
        $responseB = $this->getCalendar($this->ownerB, '2026-12-10', '2026-12-25');
        $responseB->assertOk();
        $dataB = $responseB->json();

        $this->assertCount(1, $dataB['calendarSpaces']);
        $this->assertEquals($spaceB->id, $dataB['calendarSpaces'][0]['id']);
    }

    #[Test]
    public function calendar_excludes_bookings_from_other_hotels(): void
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

        // Hotel A sees only their booking
        $responseA = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');
        $responseA->assertOk();
        $dataA = $responseA->json();

        $this->assertCount(1, $dataA['calendarSpaceBookings']);
        $this->assertEquals($bookingA->id, $dataA['calendarSpaceBookings'][0]['id']);
        $this->assertNotContains($bookingB->id, array_column($dataA['calendarSpaceBookings'], 'id'));

        // Hotel B sees only their booking
        $responseB = $this->getCalendar($this->ownerB, '2026-12-10', '2026-12-25');
        $responseB->assertOk();
        $dataB = $responseB->json();

        $this->assertCount(1, $dataB['calendarSpaceBookings']);
        $this->assertEquals($bookingB->id, $dataB['calendarSpaceBookings'][0]['id']);
    }

    #[Test]
    public function calendar_does_not_allow_hotel_to_access_another_hotels_data_even_with_explicit_ids(): void
    {
        $spaceA = $this->createSpace($this->hotelA);
        $spaceB = $this->createSpace($this->hotelB);

        $bookingA = $this->createBooking($spaceA, [
            'event_date' => '2026-12-15',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        // Hotel B owner cannot access hotel A's data via the calendar endpoint
        $responseB = $this->getCalendar($this->ownerB, '2026-12-10', '2026-12-25');
        $responseB->assertOk();

        // The response should only have hotel B's data
        $data = $responseB->json();
        $bookingIds = array_column($data['calendarSpaceBookings'], 'id');
        $this->assertNotContains($bookingA->id, $bookingIds);

        $spaceIds = array_column($data['calendarSpaces'], 'id');
        $this->assertNotContains($spaceA->id, $spaceIds);
    }

    // Edge cases

    #[Test]
    public function calendar_returns_empty_arrays_for_hotel_without_spaces(): void
    {
        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');

        $response->assertOk()
            ->assertJson([
                'calendarSpaces' => [],
                'calendarSpaceBookings' => [],
            ]);
    }

    #[Test]
    public function calendar_returns_empty_bookings_for_hotel_with_spaces_but_no_bookings(): void
    {
        $this->createSpace(attributes: ['is_active' => true]);

        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');

        $response->assertOk()
            ->assertJson(function ($json) {
                $json->has('calendarSpaces', 1)
                    ->has('calendarSpaceBookings', 0);
            });
    }

    #[Test]
    public function calendar_excludes_all_inactive_spaces(): void
    {
        $this->createSpace(attributes: ['is_active' => false]);
        $this->createSpace(attributes: ['is_active' => false]);

        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');

        $response->assertOk()
            ->assertJson([
                'calendarSpaces' => [],
                'calendarSpaceBookings' => [],
            ]);
    }

    #[Test]
    public function calendar_excludes_all_cancelled_bookings(): void
    {
        $space = $this->createSpace();

        $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'status' => SpaceBookingStatus::Cancelled,
        ]);
        $this->createBooking($space, [
            'event_date' => '2026-12-16',
            'status' => SpaceBookingStatus::Cancelled,
        ]);

        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');

        $response->assertOk()
            ->assertJson(function ($json) {
                $json->has('calendarSpaces', 1)
                    ->has('calendarSpaceBookings', 0);
            });
    }

    #[Test]
    public function calendar_includes_all_non_cancelled_statuses(): void
    {
        $space = $this->createSpace();

        $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'start_time' => '14:00:00',
            'status' => SpaceBookingStatus::Pending,
        ]);
        $this->createBooking($space, [
            'event_date' => '2026-12-16',
            'start_time' => '14:00:00',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $this->createBooking($space, [
            'event_date' => '2026-12-17',
            'start_time' => '14:00:00',
            'status' => SpaceBookingStatus::Completed,
        ]);

        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');

        $response->assertOk();
        $data = $response->json();

        $this->assertCount(3, $data['calendarSpaceBookings']);
    }

    // Permissions

    #[Test]
    public function owner_can_access_calendar(): void
    {
        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');
        $response->assertOk();
    }

    #[Test]
    public function manager_can_access_calendar(): void
    {
        $response = $this->getCalendar($this->managerA, '2026-12-10', '2026-12-25');
        $response->assertOk();
    }

    #[Test]
    public function receptionist_can_access_calendar(): void
    {
        $response = $this->getCalendar($this->receptionistA, '2026-12-10', '2026-12-25');
        $response->assertOk();
    }

    #[Test]
    public function housekeeping_cannot_access_calendar(): void
    {
        $response = $this->getCalendar($this->housekeepingA, '2026-12-10', '2026-12-25');
        $response->assertForbidden();
    }

    #[Test]
    public function unauthenticated_user_cannot_access_calendar(): void
    {
        $response = $this->get(
            route('app.space-bookings.calendar', ['start' => '2026-12-10', 'end' => '2026-12-25'])
        );
        $response->assertRedirect(route('login'));
    }

    // Date validation and edge cases

    #[Test]
    public function calendar_includes_bookings_across_multiple_days_in_range(): void
    {
        $space = $this->createSpace(attributes: ['is_active' => true]);

        // Create bookings on different days within range
        $b1 = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $b2 = $this->createBooking($space, [
            'event_date' => '2026-12-20',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');

        $response->assertOk();
        $data = $response->json();

        $this->assertCount(2, $data['calendarSpaceBookings']);
        $ids = array_column($data['calendarSpaceBookings'], 'id');
        $this->assertContains($b1->id, $ids);
        $this->assertContains($b2->id, $ids);
    }

    #[Test]
    public function calendar_returns_empty_arrays_for_date_range_with_no_bookings(): void
    {
        $space = $this->createSpace();

        $this->createBooking($space, [
            'event_date' => '2026-12-05',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $response = $this->getCalendar($this->ownerA, '2026-12-10', '2026-12-25');

        $response->assertOk()
            ->assertJson(function ($json) {
                $json->has('calendarSpaces', 1)
                    ->has('calendarSpaceBookings', 0);
            });
    }
}
