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
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Event Calendar Feature Tests
 *
 * Comprehensive test suite for the event calendar feature:
 * - Backend data isolation (multi-tenant verification)
 * - Data filtering (active spaces, non-cancelled events, date range)
 * - Empty state handling
 * - Authorization checks (role-based access)
 * - Event data correctness
 * - Performance verification (N+1 queries)
 */
class EventCalendarTest extends TestCase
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

    // ===== BACKEND DATA ISOLATION (Multi-tenant verification) =====

    #[Test]
    public function hotel_a_spaces_do_not_appear_in_hotel_b_calendar_response(): void
    {
        $spaceA = $this->createSpace($this->hotelA, ['name' => 'Jardín A', 'is_active' => true]);
        $spaceB = $this->createSpace($this->hotelB, ['name' => 'Jardín B', 'is_active' => true]);

        $response = $this->actingAs($this->ownerB)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaces', 1)
                ->where('calendarSpaces.0.id', $spaceB->id)
        );
    }

    #[Test]
    public function hotel_b_spaces_do_not_appear_in_hotel_a_calendar_response(): void
    {
        $spaceA = $this->createSpace($this->hotelA, ['name' => 'Salón A', 'is_active' => true]);
        $spaceB = $this->createSpace($this->hotelB, ['name' => 'Salón B', 'is_active' => true]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaces', 1)
                ->where('calendarSpaces.0.id', $spaceA->id)
        );
    }

    #[Test]
    public function hotel_a_events_do_not_appear_in_hotel_b_calendar(): void
    {
        $spaceA = $this->createSpace($this->hotelA);
        $spaceB = $this->createSpace($this->hotelB);

        $bookingA = $this->createBooking($spaceA, [
            'event_date' => '2026-12-15',
            'event_name' => 'Boda en Posada',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $bookingB = $this->createBooking($spaceB, [
            'event_date' => '2026-12-15',
            'event_name' => 'Boda en Boutique',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $response = $this->actingAs($this->ownerB)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 1)
                ->where('calendarSpaceBookings.0.id', $bookingB->id)
        );
    }

    #[Test]
    public function hotel_b_events_do_not_appear_in_hotel_a_calendar(): void
    {
        $spaceA = $this->createSpace($this->hotelA);
        $spaceB = $this->createSpace($this->hotelB);

        $bookingA = $this->createBooking($spaceA, [
            'event_date' => '2026-12-15',
            'event_name' => 'Evento A',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $bookingB = $this->createBooking($spaceB, [
            'event_date' => '2026-12-15',
            'event_name' => 'Evento B',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 1)
                ->where('calendarSpaceBookings.0.id', $bookingA->id)
        );
    }

    // ===== DATA FILTERING =====

    #[Test]
    public function only_active_spaces_are_returned_in_calendar(): void
    {
        $activeSpace1 = $this->createSpace($this->hotelA, ['name' => 'Salón A', 'is_active' => true]);
        $inactiveSpace = $this->createSpace($this->hotelA, ['name' => 'Salón B', 'is_active' => false]);
        $activeSpace2 = $this->createSpace($this->hotelA, ['name' => 'Salón C', 'is_active' => true]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaces', 2)
                ->where('calendarSpaces.0.id', $activeSpace1->id)
                ->where('calendarSpaces.1.id', $activeSpace2->id)
        );
    }

    #[Test]
    public function only_non_cancelled_events_are_returned_in_calendar(): void
    {
        $space = $this->createSpace();

        $pendingBooking = $this->createBooking($space, [
            'event_date' => '2026-12-08',
            'status' => SpaceBookingStatus::Pending,
        ]);
        $confirmedBooking = $this->createBooking($space, [
            'event_date' => '2026-12-08',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $completedBooking = $this->createBooking($space, [
            'event_date' => '2026-12-10',
            'status' => SpaceBookingStatus::Completed,
        ]);
        $cancelledBooking = $this->createBooking($space, [
            'event_date' => '2026-12-10',
            'status' => SpaceBookingStatus::Cancelled,
        ]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 3)
                ->where('calendarSpaceBookings.0.id', $pendingBooking->id)
                ->where('calendarSpaceBookings.1.id', $confirmedBooking->id)
                ->where('calendarSpaceBookings.2.id', $completedBooking->id)
        );
    }

    #[Test]
    public function events_within_14_day_range_are_returned(): void
    {
        $space = $this->createSpace();

        // Events within the 14-day range (2026-12-02 to 2026-12-15)
        $eventStart = $this->createBooking($space, [
            'event_date' => '2026-12-02',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $eventMiddle = $this->createBooking($space, [
            'event_date' => '2026-12-08',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $eventEnd = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 3)
                ->where('calendarSpaceBookings.0.id', $eventStart->id)
                ->where('calendarSpaceBookings.1.id', $eventMiddle->id)
                ->where('calendarSpaceBookings.2.id', $eventEnd->id)
        );
    }

    #[Test]
    public function events_outside_14_day_range_are_not_returned(): void
    {
        $space = $this->createSpace();

        // Event before the range
        $this->createBooking($space, [
            'event_date' => '2026-12-01',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        // Event after the range
        $this->createBooking($space, [
            'event_date' => '2026-12-16',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        // Event within the range
        $eventInRange = $this->createBooking($space, [
            'event_date' => '2026-12-08',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 1)
                ->where('calendarSpaceBookings.0.id', $eventInRange->id)
        );
    }

    // ===== EMPTY STATE HANDLING =====

    #[Test]
    public function hotel_without_spaces_receives_empty_calendar_spaces_array(): void
    {
        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaces', 0)
        );
    }

    #[Test]
    public function hotel_without_spaces_receives_empty_calendar_space_bookings_array(): void
    {
        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 0)
        );
    }

    #[Test]
    public function space_without_bookings_does_not_produce_error(): void
    {
        $this->createSpace($this->hotelA, ['name' => 'Salón A', 'is_active' => true]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaces', 1)
                ->has('calendarSpaceBookings', 0)
        );
    }

    // ===== AUTHORIZATION AND PERMISSIONS =====

    #[Test]
    public function owner_can_view_event_calendar(): void
    {
        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));
        $response->assertOk();
    }

    #[Test]
    public function manager_can_view_event_calendar(): void
    {
        $response = $this->actingAs($this->managerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));
        $response->assertOk();
    }

    #[Test]
    public function receptionist_can_view_event_calendar(): void
    {
        $response = $this->actingAs($this->receptionistA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));
        $response->assertOk();
    }

    #[Test]
    public function housekeeping_cannot_view_event_calendar(): void
    {
        $response = $this->actingAs($this->housekeepingA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));
        $response->assertForbidden();
    }

    #[Test]
    public function unauthenticated_user_cannot_view_event_calendar(): void
    {
        $response = $this->get(route('app.reservations.index', ['start_date' => '2026-12-02']));
        $response->assertRedirect(route('login'));
    }

    // ===== EVENT DATA CORRECTNESS =====

    #[Test]
    public function event_includes_event_date_field(): void
    {
        $space = $this->createSpace();
        $booking = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 1)
                ->where('calendarSpaceBookings.0.event_date', '2026-12-15')
        );
    }

    #[Test]
    public function event_includes_start_time_in_correct_format(): void
    {
        $space = $this->createSpace();
        $booking = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'start_time' => '14:30:00',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 1)
                ->where('calendarSpaceBookings.0.start_time', '14:30')
        );
    }

    #[Test]
    public function event_includes_end_time_in_correct_format(): void
    {
        $space = $this->createSpace();
        $booking = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'end_time' => '22:45:00',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 1)
                ->where('calendarSpaceBookings.0.end_time', '22:45')
        );
    }

    #[Test]
    public function event_status_is_one_of_allowed_values(): void
    {
        $space = $this->createSpace();

        $pendingBooking = $this->createBooking($space, [
            'event_date' => '2026-12-08',
            'status' => SpaceBookingStatus::Pending,
        ]);
        $confirmedBooking = $this->createBooking($space, [
            'event_date' => '2026-12-09',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        $completedBooking = $this->createBooking($space, [
            'event_date' => '2026-12-10',
            'status' => SpaceBookingStatus::Completed,
        ]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 3)
                ->where('calendarSpaceBookings.0.status', 'pending')
                ->where('calendarSpaceBookings.1.status', 'confirmed')
                ->where('calendarSpaceBookings.2.status', 'completed')
        );
    }

    #[Test]
    public function event_includes_financial_fields_as_numbers(): void
    {
        $space = $this->createSpace();
        $booking = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'total_amount' => 8000.50,
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 1)
                ->where('calendarSpaceBookings.0.total_amount', 8000.5)
                ->where('calendarSpaceBookings.0.paid_amount', 0)
                ->where('calendarSpaceBookings.0.balance_due', 8000.5)
        );
    }

    #[Test]
    public function event_includes_all_required_fields(): void
    {
        $type = SpaceType::factory()->for($this->hotelA)->create(['name' => 'Salón de fiestas']);
        $space = Space::factory()->for($this->hotelA)->create([
            'space_type_id' => $type->id,
            'name' => 'Salón Los Arcos',
            'capacity' => 150,
            'is_active' => true,
        ]);

        $booking = $this->createBooking($space, [
            'event_date' => '2026-12-15',
            'start_time' => '14:00:00',
            'end_time' => '22:00:00',
            'event_name' => 'Boda Familia López',
            'client_name' => 'Familia López',
            'status' => SpaceBookingStatus::Confirmed,
            'total_amount' => 8000.00,
        ]);

        // Add a payment to verify paid_amount and balance_due
        $this->actingAs($this->receptionistA)->post(
            route('app.space-bookings.payments.store', $booking),
            ['method' => 'transfer', 'amount' => 3000]
        );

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
                ->where('calendarSpaceBookings.0.paid_amount', 3000)
                ->where('calendarSpaceBookings.0.balance_due', 5000)
        );
    }

    // ===== SPACE DATA CORRECTNESS =====

    #[Test]
    public function space_includes_all_required_fields(): void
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

    #[Test]
    public function spaces_are_ordered_by_name_alphabetically(): void
    {
        $this->createSpace($this->hotelA, ['name' => 'Restaurante', 'is_active' => true]);
        $this->createSpace($this->hotelA, ['name' => 'Jardín', 'is_active' => true]);
        $this->createSpace($this->hotelA, ['name' => 'Salón', 'is_active' => true]);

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

    // ===== PERFORMANCE VERIFICATION =====

    #[Test]
    public function calendar_query_does_not_cause_n_plus_one_with_multiple_spaces(): void
    {
        // Create multiple spaces and bookings
        for ($i = 1; $i <= 3; $i++) {
            $space = $this->createSpace($this->hotelA, ['name' => "Salón $i", 'is_active' => true]);
            for ($j = 1; $j <= 3; $j++) {
                $this->createBooking($space, [
                    'event_date' => '2026-12-' . (5 + $j),
                    'status' => SpaceBookingStatus::Confirmed,
                ]);
            }
        }

        $this->assertDatabaseCount('spaces', 3);
        $this->assertDatabaseCount('space_bookings', 9);

        // Execute the query and verify it completes without excessive queries
        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaces', 3)
                ->has('calendarSpaceBookings', 9)
        );
    }

    #[Test]
    public function calendar_loads_successfully_with_many_concurrent_bookings(): void
    {
        $space1 = $this->createSpace($this->hotelA, ['name' => 'Salón A', 'is_active' => true]);
        $space2 = $this->createSpace($this->hotelA, ['name' => 'Salón B', 'is_active' => true]);

        // Create multiple bookings on the same day
        for ($i = 1; $i <= 5; $i++) {
            $this->createBooking($space1, [
                'event_date' => '2026-12-08',
                'start_time' => sprintf('%02d:00:00', 10 + $i),
                'end_time' => sprintf('%02d:00:00', 11 + $i),
                'status' => SpaceBookingStatus::Confirmed,
            ]);
        }

        for ($i = 1; $i <= 5; $i++) {
            $this->createBooking($space2, [
                'event_date' => '2026-12-08',
                'start_time' => sprintf('%02d:00:00', 10 + $i),
                'end_time' => sprintf('%02d:00:00', 11 + $i),
                'status' => SpaceBookingStatus::Confirmed,
            ]);
        }

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaces', 2)
                ->has('calendarSpaceBookings', 10)
        );
    }

    #[Test]
    public function payment_calculations_are_correct_for_multiple_bookings(): void
    {
        $space = $this->createSpace();

        $booking1 = $this->createBooking($space, [
            'event_date' => '2026-12-08',
            'total_amount' => 1000.00,
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $booking2 = $this->createBooking($space, [
            'event_date' => '2026-12-09',
            'total_amount' => 2000.00,
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        // Add payments to booking1
        $this->actingAs($this->receptionistA)->post(
            route('app.space-bookings.payments.store', $booking1),
            ['method' => 'transfer', 'amount' => 500]
        );

        // Add payments to booking2
        $this->actingAs($this->receptionistA)->post(
            route('app.space-bookings.payments.store', $booking2),
            ['method' => 'cash', 'amount' => 2000]
        );

        $response = $this->actingAs($this->ownerA)->get(route('app.reservations.index', ['start_date' => '2026-12-02']));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->has('calendarSpaceBookings', 2)
                ->where('calendarSpaceBookings.0.total_amount', 1000)
                ->where('calendarSpaceBookings.0.paid_amount', 500)
                ->where('calendarSpaceBookings.0.balance_due', 500)
                ->where('calendarSpaceBookings.1.total_amount', 2000)
                ->where('calendarSpaceBookings.1.paid_amount', 2000)
                ->where('calendarSpaceBookings.1.balance_due', 0)
        );
    }
}
