<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\SpaceBookingStatus;
use App\Enums\SpacePricingType;
use App\Enums\UserRole;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Space;
use App\Models\SpaceBooking;
use App\Models\SpaceBookingPayment;
use App\Models\SpaceType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Spaces for events (halls, gardens, restaurants): progressive visibility, catalog and permissions,
 * the overlap rule, event payments in the monthly balance and isolation between hotels.
 */
class SpacesAndEventsTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $owner;

    private User $manager;

    private User $receptionist;

    private User $housekeeper;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);
        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create();
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->housekeeper = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();
    }

    private function space(?Hotel $hotel = null, array $attributes = []): Space
    {
        return Space::factory()->for($hotel ?? $this->hotelA)->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function bookingPayload(Space $space, array $overrides = []): array
    {
        return [
            'space_id' => $space->id,
            'event_name' => 'Boda Familia López',
            'event_date' => '2026-12-20',
            'start_time' => '14:00',
            'end_time' => '22:00',
            'client_name' => 'Familia López',
            'client_phone' => '55 1234 5678',
            'guests_count' => 60,
            'total_amount' => 8000,
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function book(User $user, Space $space, array $overrides = []): TestResponse
    {
        return $this->actingAs($user)->post(route('app.space-bookings.store'), $this->bookingPayload($space, $overrides));
    }

    private function bookingOf(Space $space, string $start, string $end, SpaceBookingStatus $status = SpaceBookingStatus::Confirmed, string $date = '2026-12-20'): SpaceBooking
    {
        return SpaceBooking::factory()->for($space->hotel)->create([
            'space_id' => $space->id,
            'event_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'status' => $status,
            'event_name' => 'Evento de prueba',
        ]);
    }

    // Progressive visibility

    public function test_a_hotel_without_spaces_does_not_show_events_and_the_first_space_turns_them_on(): void
    {
        $this->actingAs($this->owner)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.hotel.has_spaces', false));

        $type = SpaceType::factory()->for($this->hotelA)->create();
        $this->actingAs($this->owner)
            ->post(route('app.spaces.store'), [
                'space_type_id' => $type->id,
                'name' => 'Jardín Los Arcos',
                'capacity' => 150,
                'pricing_type' => 'per_event',
                'base_price' => 25000,
                'is_active' => true,
            ])
            ->assertSessionHasNoErrors();

        // The next page already carries the flag, so the menu shows Eventos at once.
        $this->actingAs($this->owner)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.hotel.has_spaces', true));

        // Another hotel is not affected by it.
        $this->actingAs($this->ownerB)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.hotel.has_spaces', false));
    }

    public function test_an_inactive_space_still_counts_as_having_spaces(): void
    {
        $this->space(attributes: ['is_active' => false]);

        $this->actingAs($this->receptionist)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.hotel.has_spaces', true));
    }

    public function test_the_pages_render_with_their_data_and_a_hotel_without_spaces_gets_an_empty_state(): void
    {
        $this->actingAs($this->receptionist)
            ->get(route('app.space-bookings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('App/SpaceBookings/Index')->where('spaces', [])->has('bookings', 0));

        $space = $this->space();
        $booking = $this->bookingOf($space, '14:00:00', '22:00:00');

        $this->actingAs($this->receptionist)
            ->get(route('app.space-bookings.index', ['month' => '2026-12']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/SpaceBookings/Index')
                ->where('filters.month', '2026-12')
                ->has('bookings', 1)
                ->where('bookings.0.id', $booking->id)
                ->where('bookings.0.start_time', '14:00')
                ->where('bookings.0.end_time', '22:00')
                ->where('bookings.0.status', 'confirmed')
                ->where('bookings.0.paid_amount', 0)
                ->where('bookings.0.balance_due', 8000));

        $this->actingAs($this->owner)->get(route('app.spaces.index'))->assertInertia(fn (Assert $page) => $page->component('App/Spaces/Index')->has('spaces', 1));
        $this->actingAs($this->owner)->get(route('app.space-types.index'))->assertInertia(fn (Assert $page) => $page->component('App/SpaceTypes/Index')->has('spaceTypes', 1));
    }

    // Catalog and permissions

    #[DataProvider('catalogManagers')]
    public function test_owners_and_managers_manage_the_catalog_of_spaces(UserRole $role): void
    {
        $user = User::factory()->for($this->hotelA)->role($role)->create();

        $this->actingAs($user)
            ->post(route('app.space-types.store'), ['name' => 'Salón de fiestas', 'description' => 'Con mobiliario', 'is_active' => true])
            ->assertSessionHasNoErrors();

        $type = SpaceType::query()->where('name', 'Salón de fiestas')->firstOrFail();
        $this->assertSame($this->hotelA->id, $type->hotel_id);

        $this->actingAs($user)
            ->put(route('app.space-types.update', $type), ['name' => 'Salón principal', 'description' => null, 'is_active' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame('Salón principal', $type->fresh()->name);

        $this->actingAs($user)
            ->post(route('app.spaces.store'), [
                'space_type_id' => $type->id,
                'name' => 'Salón Los Arcos',
                'capacity' => 120,
                'pricing_type' => 'per_hour',
                'base_price' => 1500,
                'description' => 'Con aire acondicionado',
                'is_active' => true,
            ])
            ->assertSessionHasNoErrors();

        $space = Space::query()->where('name', 'Salón Los Arcos')->firstOrFail();
        $this->assertSame($this->hotelA->id, $space->hotel_id);
        $this->assertSame(SpacePricingType::PerHour, $space->pricing_type);

        $this->actingAs($user)
            ->put(route('app.spaces.update', $space), [
                'space_type_id' => $type->id,
                'name' => 'Salón Los Arcos',
                'capacity' => 140,
                'pricing_type' => 'per_day',
                'base_price' => 9000,
                'is_active' => false,
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(140, $space->fresh()->capacity);
        $this->assertFalse($space->fresh()->is_active);

        $this->actingAs($user)->delete(route('app.spaces.destroy', $space))->assertSessionHas('success');
        $this->actingAs($user)->delete(route('app.space-types.destroy', $type))->assertSessionHas('success');
        $this->assertSame(0, Space::query()->count() + SpaceType::query()->count());
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function catalogManagers(): array
    {
        return ['owner' => [UserRole::Owner], 'manager' => [UserRole::Manager]];
    }

    public function test_a_receptionist_cannot_manage_the_catalog_but_can_book_events_and_record_payments(): void
    {
        $space = $this->space();
        $type = $space->spaceType;

        $this->actingAs($this->receptionist)->get(route('app.spaces.index'))->assertForbidden();
        $this->actingAs($this->receptionist)->get(route('app.space-types.index'))->assertForbidden();
        $this->actingAs($this->receptionist)->post(route('app.space-types.store'), ['name' => 'Otro', 'is_active' => true])->assertForbidden();
        $this->actingAs($this->receptionist)->put(route('app.space-types.update', $type), ['name' => 'Otro', 'is_active' => true])->assertForbidden();
        $this->actingAs($this->receptionist)->delete(route('app.space-types.destroy', $type))->assertForbidden();
        $this->actingAs($this->receptionist)->post(route('app.spaces.store'), ['name' => 'Otro'])->assertForbidden();
        $this->actingAs($this->receptionist)->put(route('app.spaces.update', $space), ['name' => 'Otro'])->assertForbidden();
        $this->actingAs($this->receptionist)->delete(route('app.spaces.destroy', $space))->assertForbidden();

        $this->book($this->receptionist, $space)->assertSessionHasNoErrors();
        $booking = SpaceBooking::query()->firstOrFail();
        $this->assertSame($this->receptionist->id, $booking->created_by);
        $this->assertSame(SpaceBookingStatus::Pending, $booking->status);

        $this->actingAs($this->receptionist)
            ->post(route('app.space-bookings.payments.store', $booking), ['method' => 'cash', 'amount' => 2000])
            ->assertSessionHasNoErrors();
        $this->assertSame(2000.0, $booking->fresh()->paid_amount);
        $this->assertSame($this->receptionist->id, SpaceBookingPayment::query()->firstOrFail()->received_by);

        $this->actingAs($this->receptionist)
            ->patch(route('app.space-bookings.status.update', $booking), ['status' => 'confirmed'])
            ->assertSessionHasNoErrors();
        $this->assertSame(SpaceBookingStatus::Confirmed, $booking->fresh()->status);
    }

    public function test_housekeeping_staff_get_a_403_everywhere_in_the_module(): void
    {
        $space = $this->space();
        $booking = $this->bookingOf($space, '14:00:00', '22:00:00');
        $user = $this->actingAs($this->housekeeper);

        $user->get(route('app.space-types.index'))->assertForbidden();
        $user->get(route('app.spaces.index'))->assertForbidden();
        $user->get(route('app.space-bookings.index'))->assertForbidden();
        $user->post(route('app.space-bookings.store'), $this->bookingPayload($space))->assertForbidden();
        $user->put(route('app.space-bookings.update', $booking), $this->bookingPayload($space))->assertForbidden();
        $user->patch(route('app.space-bookings.status.update', $booking), ['status' => 'confirmed'])->assertForbidden();
        $user->post(route('app.space-bookings.payments.store', $booking), ['method' => 'cash', 'amount' => 100])->assertForbidden();

        $this->assertSame(1, SpaceBooking::query()->count());
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get(route('app.space-bookings.index'))->assertRedirect(route('login'));
        $this->get(route('app.spaces.index'))->assertRedirect(route('login'));
    }

    public function test_the_catalog_validates_its_data_and_keeps_names_unique_per_hotel(): void
    {
        $type = SpaceType::factory()->for($this->hotelA)->create(['name' => 'Jardín']);
        $this->space(attributes: ['name' => 'Jardín Los Arcos']);
        $this->space($this->hotelB, ['name' => 'Jardín Los Arcos']);

        $this->actingAs($this->owner)
            ->post(route('app.space-types.store'), ['name' => 'Jardín', 'is_active' => true])
            ->assertSessionHasErrors('name');
        // The same name in another hotel is fine.
        $this->actingAs($this->ownerB)
            ->post(route('app.space-types.store'), ['name' => 'Jardín', 'is_active' => true])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->owner)
            ->post(route('app.spaces.store'), ['space_type_id' => $type->id, 'name' => 'Jardín Los Arcos', 'capacity' => 0, 'pricing_type' => 'por_cabeza', 'base_price' => -5, 'is_active' => true])
            ->assertSessionHasErrors(['name', 'capacity', 'pricing_type', 'base_price']);
    }

    public function test_a_type_with_spaces_and_a_space_with_events_cannot_be_deleted(): void
    {
        $space = $this->space();
        $this->bookingOf($space, '14:00:00', '22:00:00');

        $this->actingAs($this->owner)->delete(route('app.space-types.destroy', $space->spaceType))->assertSessionHas('error');
        $this->actingAs($this->owner)->delete(route('app.spaces.destroy', $space))->assertSessionHas('error');

        $this->assertNotNull($space->fresh());
        $this->assertNotNull($space->spaceType->fresh());
    }

    // Overlaps and event rules

    public function test_the_end_time_must_be_after_the_start_time(): void
    {
        $space = $this->space();

        $this->book($this->receptionist, $space, ['start_time' => '22:00', 'end_time' => '14:00'])->assertSessionHasErrors('end_time');
        $this->book($this->receptionist, $space, ['start_time' => '14:00', 'end_time' => '14:00'])->assertSessionHasErrors('end_time');

        $this->assertSame(0, SpaceBooking::query()->count());
    }

    public function test_an_overlapping_event_in_the_same_space_and_day_is_rejected_with_the_busy_hours(): void
    {
        $space = $this->space();
        $this->bookingOf($space, '14:00:00', '22:00:00');

        foreach ([['13:00', '15:00'], ['21:00', '23:30'], ['15:00', '16:00'], ['10:00', '23:00'], ['14:00', '22:00']] as [$start, $end]) {
            $this->book($this->receptionist, $space, ['event_name' => 'Otro evento', 'start_time' => $start, 'end_time' => $end])
                ->assertSessionHasErrors('start_time');
        }

        $this->book($this->receptionist, $space, ['start_time' => '16:00', 'end_time' => '18:00'])->assertSessionHasErrors('start_time');
        $message = session('errors')->first('start_time');
        $this->assertStringContainsString('de 14:00 a 22:00', $message);
        $this->assertStringContainsString('Evento de prueba', $message);
        $this->assertSame(1, SpaceBooking::query()->count());
    }

    public function test_events_that_do_not_cross_are_allowed(): void
    {
        $space = $this->space();
        $otherSpace = $this->space();
        $this->bookingOf($space, '14:00:00', '22:00:00');

        // Right before, right after, another day and another space.
        $this->book($this->receptionist, $space, ['start_time' => '10:00', 'end_time' => '14:00'])->assertSessionHasNoErrors();
        $this->book($this->receptionist, $space, ['start_time' => '22:00', 'end_time' => '23:30'])->assertSessionHasNoErrors();
        $this->book($this->receptionist, $space, ['event_date' => '2026-12-21'])->assertSessionHasNoErrors();
        $this->book($this->receptionist, $otherSpace)->assertSessionHasNoErrors();

        $this->assertSame(5, SpaceBooking::query()->count());
    }

    public function test_a_cancelled_event_frees_the_hours_but_a_completed_one_does_not(): void
    {
        $space = $this->space();
        $cancelled = $this->bookingOf($space, '14:00:00', '22:00:00', SpaceBookingStatus::Cancelled);

        $this->book($this->receptionist, $space)->assertSessionHasNoErrors();
        $this->assertSame(2, SpaceBooking::query()->count());
        $this->assertSame(SpaceBookingStatus::Cancelled, $cancelled->fresh()->status);

        $this->bookingOf($space, '08:00:00', '12:00:00', SpaceBookingStatus::Completed);
        $this->book($this->receptionist, $space, ['start_time' => '09:00', 'end_time' => '10:00'])->assertSessionHasErrors('start_time');
    }

    public function test_editing_an_event_keeps_its_own_hours_free_but_cannot_move_it_over_another(): void
    {
        $space = $this->space();
        $first = $this->bookingOf($space, '14:00:00', '22:00:00');
        $second = $this->bookingOf($space, '08:00:00', '12:00:00');

        // Same hours, new name and total: it does not collide with itself.
        $this->actingAs($this->receptionist)
            ->put(route('app.space-bookings.update', $first), $this->bookingPayload($space, ['event_name' => 'Boda con otro nombre', 'total_amount' => 9500]))
            ->assertSessionHasNoErrors();
        $this->assertSame('Boda con otro nombre', $first->fresh()->event_name);
        $this->assertSame('9500.00', $first->fresh()->total_amount);

        $this->actingAs($this->receptionist)
            ->put(route('app.space-bookings.update', $second), $this->bookingPayload($space, ['start_time' => '11:00', 'end_time' => '15:00']))
            ->assertSessionHasErrors('start_time');
        $this->assertSame('08:00:00', $second->fresh()->start_time);
    }

    public function test_an_event_must_fit_the_space_and_the_space_must_be_in_use(): void
    {
        $space = $this->space(attributes: ['capacity' => 50]);
        $inactive = $this->space(attributes: ['is_active' => false]);

        $this->book($this->receptionist, $space, ['guests_count' => 51])->assertSessionHasErrors('guests_count');
        $this->book($this->receptionist, $space, ['guests_count' => 50])->assertSessionHasNoErrors();
        $this->book($this->receptionist, $inactive)->assertSessionHasErrors('space_id');
        $this->assertSame(1, SpaceBooking::query()->count());
    }

    public function test_the_status_of_an_event_follows_its_life(): void
    {
        $space = $this->space();
        $booking = $this->bookingOf($space, '14:00:00', '22:00:00', SpaceBookingStatus::Pending);
        $patch = fn (string $status) => $this->actingAs($this->receptionist)->patch(route('app.space-bookings.status.update', $booking), ['status' => $status]);

        $patch('completed')->assertSessionHasErrors('status');
        $patch('confirmed')->assertSessionHasNoErrors();
        $patch('completed')->assertSessionHasNoErrors();
        $this->assertSame(SpaceBookingStatus::Completed, $booking->fresh()->status);

        // A completed event is closed: it cannot be confirmed again, cancelled or edited.
        $patch('cancelled')->assertSessionHasErrors('status');
        $this->actingAs($this->receptionist)
            ->put(route('app.space-bookings.update', $booking), $this->bookingPayload($space, ['event_name' => 'Intento']))
            ->assertSessionHasErrors('status');
        $this->assertSame('Evento de prueba', $booking->fresh()->event_name);
    }

    public function test_an_event_can_be_linked_to_an_existing_guest(): void
    {
        $space = $this->space();
        $guest = Guest::factory()->for($this->hotelA)->create();

        $this->book($this->receptionist, $space, ['guest_id' => $guest->id])->assertSessionHasNoErrors();

        $this->assertSame($guest->id, SpaceBooking::query()->firstOrFail()->guest_id);
    }

    public function test_the_suggested_price_follows_the_pricing_type(): void
    {
        $perEvent = $this->space(attributes: ['pricing_type' => SpacePricingType::PerEvent, 'base_price' => 8000]);
        $perDay = $this->space(attributes: ['pricing_type' => SpacePricingType::PerDay, 'base_price' => 12000]);
        $perHour = $this->space(attributes: ['pricing_type' => SpacePricingType::PerHour, 'base_price' => 1500]);

        $this->assertSame(8000.0, $perEvent->suggestedTotal('14:00', '22:00'));
        $this->assertSame(12000.0, $perDay->suggestedTotal('09:00', '10:00'));
        $this->assertSame(12000.0, $perHour->suggestedTotal('14:00', '22:00'));
        $this->assertSame(3750.0, $perHour->suggestedTotal('14:00:00', '16:30:00'));
        $this->assertSame(0.0, $perHour->suggestedTotal('16:00', '14:00'));
    }

    // Payments and balance

    public function test_a_deposit_updates_the_balance_due_of_the_event(): void
    {
        $space = $this->space();
        $booking = $this->bookingOf($space, '14:00:00', '22:00:00');

        $this->actingAs($this->receptionist)
            ->post(route('app.space-bookings.payments.store', $booking), ['method' => 'transfer', 'amount' => 3000, 'notes' => 'Anticipo'])
            ->assertSessionHasNoErrors();

        $booking = SpaceBooking::query()->withSum('payments', 'amount')->findOrFail($booking->id);
        $this->assertSame(3000.0, $booking->paid_amount);
        $this->assertSame(5000.0, $booking->balance_due);

        $this->actingAs($this->receptionist)
            ->get(route('app.space-bookings.index', ['month' => '2026-12']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('bookings.0.paid_amount', 3000)
                ->where('bookings.0.balance_due', 5000)
                ->where('bookings.0.payments.0.method', 'transfer')
                ->where('bookings.0.payments.0.amount', 3000));

        $this->actingAs($this->receptionist)
            ->post(route('app.space-bookings.payments.store', $booking), ['method' => 'cash', 'amount' => 5000])
            ->assertSessionHasNoErrors();
        $this->assertSame(0.0, SpaceBooking::query()->findOrFail($booking->id)->balance_due);
    }

    public function test_a_payment_cannot_exceed_the_balance_nor_go_to_a_cancelled_event_nor_be_in_the_future(): void
    {
        $space = $this->space();
        $booking = $this->bookingOf($space, '14:00:00', '22:00:00');
        $pay = fn (SpaceBooking $booking, array $data) => $this->actingAs($this->receptionist)->post(route('app.space-bookings.payments.store', $booking), $data);

        $pay($booking, ['method' => 'cash', 'amount' => 8000.01])->assertSessionHasErrors('amount');
        $this->assertStringContainsString('$8,000.00 MXN', session('errors')->first('amount'));
        $pay($booking, ['method' => 'cash', 'amount' => 0])->assertSessionHasErrors('amount');
        $pay($booking, ['method' => 'bitcoin', 'amount' => 100])->assertSessionHasErrors('method');
        $pay($booking, ['method' => 'cash', 'amount' => 100, 'paid_at' => '2026-12-30'])->assertSessionHasErrors('paid_at');

        $cancelled = $this->bookingOf($space, '08:00:00', '10:00:00', SpaceBookingStatus::Cancelled);
        $pay($cancelled, ['method' => 'cash', 'amount' => 100])->assertSessionHasErrors('amount');

        $this->assertSame(0, SpaceBookingPayment::query()->count());
    }

    public function test_event_payments_add_up_in_the_monthly_balance_as_their_own_line(): void
    {
        $space = $this->space();
        $booking = $this->bookingOf($space, '14:00:00', '22:00:00');

        $this->actingAs($this->owner)
            ->get(route('app.balance.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('balance.events.visible', true)
                ->where('balance.events.collected', 0)
                ->where('balance.net_profit', 0));

        $this->actingAs($this->receptionist)->post(route('app.space-bookings.payments.store', $booking), ['method' => 'transfer', 'amount' => 3000]);
        $this->actingAs($this->receptionist)->post(route('app.space-bookings.payments.store', $booking), ['method' => 'cash', 'amount' => 1000]);
        // Paid in another month: not part of this one.
        SpaceBookingPayment::factory()->for($this->hotelA)->create(['space_booking_id' => $booking->id, 'amount' => 700, 'paid_at' => '2026-11-15 18:00:00']);

        $this->actingAs($this->owner)
            ->get(route('app.balance.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('balance.events.visible', true)
                ->where('balance.events.collected', 4000)
                ->where('balance.events.payments', 2)
                ->where('balance.events.by_method.transfer', 3000)
                ->where('balance.events.by_method.cash', 1000)
                // Reservations are untouched; the profit counts the events.
                ->where('balance.income.net', 0)
                ->where('balance.net_profit', 4000)
                ->where('balance.cash_flow.0.inflow', 1000));

        // The previous month shows what was collected then.
        $this->actingAs($this->owner)
            ->get(route('app.balance.index', ['date_from' => '2026-11-01', 'date_to' => '2026-11-30']))
            ->assertInertia(fn (Assert $page) => $page->where('balance.events.collected', 700));
    }

    public function test_the_balance_of_a_hotel_without_spaces_shows_no_events(): void
    {
        $this->actingAs($this->ownerB)
            ->get(route('app.balance.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('balance.events.visible', false)
                ->where('balance.events.collected', 0));
    }

    // Isolation between hotels

    public function test_a_hotel_never_sees_edits_or_books_the_spaces_of_another_hotel(): void
    {
        $spaceA = $this->space(attributes: ['name' => 'Jardín secreto de A']);
        $typeA = $spaceA->spaceType;
        $bookingA = $this->bookingOf($spaceA, '14:00:00', '22:00:00');
        $spaceB = $this->space($this->hotelB);

        // The lists only carry the own hotel's data.
        $this->actingAs($this->ownerB)->get(route('app.spaces.index'))->assertInertia(fn (Assert $page) => $page->has('spaces', 1)->where('spaces.0.id', $spaceB->id));
        $this->actingAs($this->ownerB)->get(route('app.space-types.index'))->assertInertia(fn (Assert $page) => $page->has('spaceTypes', 1));
        $this->actingAs($this->ownerB)->get(route('app.space-bookings.index', ['month' => '2026-12']))
            ->assertInertia(fn (Assert $page) => $page->has('bookings', 0)->has('spaces', 1)->where('spaces.0.id', $spaceB->id));

        // Another hotel's space cannot be booked, even with its id.
        $this->book($this->ownerB, $spaceA)->assertSessionHasErrors('space_id');
        $this->assertSame(1, SpaceBooking::query()->withoutGlobalScopes()->count());

        // Its records are 404 for any change.
        $this->actingAs($this->ownerB)->put(route('app.spaces.update', $spaceA), ['name' => 'Robado'])->assertNotFound();
        $this->actingAs($this->ownerB)->delete(route('app.spaces.destroy', $spaceA))->assertNotFound();
        $this->actingAs($this->ownerB)->put(route('app.space-types.update', $typeA), ['name' => 'Robado', 'is_active' => true])->assertNotFound();
        $this->actingAs($this->ownerB)->put(route('app.space-bookings.update', $bookingA), $this->bookingPayload($spaceB))->assertNotFound();
        $this->actingAs($this->ownerB)->patch(route('app.space-bookings.status.update', $bookingA), ['status' => 'cancelled'])->assertNotFound();
        $this->actingAs($this->ownerB)->post(route('app.space-bookings.payments.store', $bookingA), ['method' => 'cash', 'amount' => 100])->assertNotFound();

        $this->assertSame('Jardín secreto de A', $spaceA->fresh()->name);
        $this->assertSame(SpaceBookingStatus::Confirmed, $bookingA->fresh()->status);
        $this->assertSame(0, SpaceBookingPayment::query()->withoutGlobalScopes()->count());
    }

    public function test_a_space_type_or_guest_of_another_hotel_cannot_be_linked(): void
    {
        $typeB = SpaceType::factory()->for($this->hotelB)->create();
        $guestB = Guest::factory()->for($this->hotelB)->create();
        $space = $this->space();

        $this->actingAs($this->owner)
            ->post(route('app.spaces.store'), ['space_type_id' => $typeB->id, 'name' => 'Intruso', 'capacity' => 10, 'pricing_type' => 'per_event', 'base_price' => 100, 'is_active' => true])
            ->assertSessionHasErrors('space_type_id');
        $this->book($this->receptionist, $space, ['guest_id' => $guestB->id])->assertSessionHasErrors('guest_id');

        $this->assertSame(0, Space::query()->where('name', 'Intruso')->count());
        $this->assertSame(0, SpaceBooking::query()->count());
    }

    public function test_events_with_the_same_hours_in_different_hotels_do_not_collide(): void
    {
        $spaceA = $this->space();
        $spaceB = $this->space($this->hotelB);

        $this->book($this->owner, $spaceA)->assertSessionHasNoErrors();
        $this->book($this->ownerB, $spaceB)->assertSessionHasNoErrors();

        $this->assertSame(1, SpaceBooking::query()->withoutGlobalScopes()->where('hotel_id', $this->hotelA->id)->count());
        $this->assertSame(1, SpaceBooking::query()->withoutGlobalScopes()->where('hotel_id', $this->hotelB->id)->count());
    }

    public function test_the_hotel_balance_of_a_hotel_does_not_include_the_events_of_another(): void
    {
        $spaceB = $this->space($this->hotelB);
        $bookingB = $this->bookingOf($spaceB, '14:00:00', '22:00:00');
        $this->actingAs($this->ownerB)->post(route('app.space-bookings.payments.store', $bookingB), ['method' => 'cash', 'amount' => 2500]);
        $this->space();

        $this->actingAs($this->owner)
            ->get(route('app.balance.index'))
            ->assertInertia(fn (Assert $page) => $page->where('balance.events.collected', 0));
        $this->actingAs($this->ownerB)
            ->get(route('app.balance.index'))
            ->assertInertia(fn (Assert $page) => $page->where('balance.events.collected', 2500));
    }

    public function test_the_payment_method_enum_is_reused_for_events(): void
    {
        $payment = SpaceBookingPayment::factory()->for($this->hotelA)->create(['method' => PaymentMethod::Card]);

        $this->assertSame('Tarjeta', $payment->method->label());
    }

    // Calendar data endpoint

    public function test_the_calendar_endpoint_returns_active_spaces_and_events_in_range(): void
    {
        $space1 = $this->space(attributes: ['name' => 'Salón A', 'is_active' => true]);
        $space2 = $this->space(attributes: ['name' => 'Salón B', 'is_active' => true]);
        $space3 = $this->space(attributes: ['name' => 'Jardín', 'is_active' => false]);

        $bookingInRange = $this->bookingOf($space1, '14:00:00', '22:00:00', SpaceBookingStatus::Confirmed, '2026-12-15');
        $bookingOutOfRange = $this->bookingOf($space1, '14:00:00', '22:00:00', SpaceBookingStatus::Confirmed, '2026-12-25');
        $cancelledBooking = $this->bookingOf($space2, '10:00:00', '14:00:00', SpaceBookingStatus::Cancelled, '2026-12-15');

        $response = $this->actingAs($this->receptionist)
            ->json('GET', route('app.space-bookings.calendar'), ['start' => '2026-12-14', 'end' => '2026-12-21']);

        $response
            ->assertOk()
            ->assertJson([
                'calendarSpaces' => [
                    ['id' => $space1->id, 'name' => 'Salón A'],
                    ['id' => $space2->id, 'name' => 'Salón B'],
                ],
            ])
            ->assertJsonCount(2, 'calendarSpaces')
            ->assertJsonCount(1, 'calendarSpaceBookings')
            ->assertJson([
                'calendarSpaceBookings' => [
                    ['id' => $bookingInRange->id, 'space_id' => $space1->id, 'event_name' => 'Evento de prueba', 'start_time' => '14:00', 'end_time' => '22:00'],
                ],
            ]);

        $data = json_decode($response->getContent(), true);
        $this->assertFalse(
            collect($data['calendarSpaceBookings'])
                ->pluck('id')
                ->contains($cancelledBooking->id),
            'Cancelled bookings should not be included'
        );
    }

    public function test_the_calendar_endpoint_respects_multi_tenant_isolation(): void
    {
        $spaceA = $this->space($this->hotelA);
        $spaceB = $this->space($this->hotelB);
        $bookingA = $this->bookingOf($spaceA, '14:00:00', '22:00:00', SpaceBookingStatus::Confirmed, '2026-12-15');
        $bookingB = $this->bookingOf($spaceB, '14:00:00', '22:00:00', SpaceBookingStatus::Confirmed, '2026-12-15');

        // Owner of hotel A sees only their space and booking
        $this->actingAs($this->owner)
            ->json('GET', route('app.space-bookings.calendar'), ['start' => '2026-12-14', 'end' => '2026-12-21'])
            ->assertOk()
            ->assertJsonCount(1, 'calendarSpaces')
            ->assertJsonCount(1, 'calendarSpaceBookings')
            ->assertJson([
                'calendarSpaces' => [['id' => $spaceA->id]],
                'calendarSpaceBookings' => [['id' => $bookingA->id]],
            ]);

        // Owner of hotel B sees only their space and booking
        $this->actingAs($this->ownerB)
            ->json('GET', route('app.space-bookings.calendar'), ['start' => '2026-12-14', 'end' => '2026-12-21'])
            ->assertOk()
            ->assertJsonCount(1, 'calendarSpaces')
            ->assertJsonCount(1, 'calendarSpaceBookings')
            ->assertJson([
                'calendarSpaces' => [['id' => $spaceB->id]],
                'calendarSpaceBookings' => [['id' => $bookingB->id]],
            ]);
    }

    public function test_the_calendar_endpoint_returns_empty_arrays_when_hotel_has_no_spaces(): void
    {
        $otherHotel = Hotel::factory()->create();
        $userWithoutSpaces = User::factory()->for($otherHotel)->role(UserRole::Owner)->create();

        $this->actingAs($userWithoutSpaces)
            ->json('GET', route('app.space-bookings.calendar'), ['start' => '2026-12-14', 'end' => '2026-12-21'])
            ->assertOk()
            ->assertJson([
                'calendarSpaces' => [],
                'calendarSpaceBookings' => [],
            ]);
    }

    public function test_the_calendar_endpoint_validates_date_format(): void
    {
        $this->actingAs($this->receptionist)
            ->json('GET', route('app.space-bookings.calendar'), ['start' => 'invalid', 'end' => '2026-12-21'])
            ->assertStatus(400);

        $this->actingAs($this->receptionist)
            ->json('GET', route('app.space-bookings.calendar'), ['start' => '2026-12-14', 'end' => 'invalid'])
            ->assertStatus(400);

        $this->actingAs($this->receptionist)
            ->json('GET', route('app.space-bookings.calendar'), ['start' => '2026-12-14'])
            ->assertStatus(400);
    }

    public function test_the_calendar_endpoint_respects_permissions(): void
    {
        $this->space();

        $this->actingAs($this->housekeeper)
            ->json('GET', route('app.space-bookings.calendar'), ['start' => '2026-12-14', 'end' => '2026-12-21'])
            ->assertForbidden();

        $this->actingAs($this->receptionist)
            ->json('GET', route('app.space-bookings.calendar'), ['start' => '2026-12-14', 'end' => '2026-12-21'])
            ->assertOk();

        $this->actingAs($this->manager)
            ->json('GET', route('app.space-bookings.calendar'), ['start' => '2026-12-14', 'end' => '2026-12-21'])
            ->assertOk();
    }

    public function test_the_calendar_endpoint_includes_payment_data(): void
    {
        $space = $this->space();
        $booking = $this->bookingOf($space, '14:00:00', '22:00:00', SpaceBookingStatus::Confirmed, '2026-12-15');

        $this->actingAs($this->receptionist)
            ->post(route('app.space-bookings.payments.store', $booking), ['method' => 'cash', 'amount' => 3000]);

        $response = $this->actingAs($this->receptionist)
            ->json('GET', route('app.space-bookings.calendar'), ['start' => '2026-12-14', 'end' => '2026-12-21'])
            ->assertOk()
            ->assertJson([
                'calendarSpaceBookings' => [
                    [
                        'id' => $booking->id,
                        'total_amount' => 8000,
                        'paid_amount' => 3000,
                        'balance_due' => 5000,
                    ],
                ],
            ]);
    }

    public function test_the_calendar_endpoint_orders_spaces_by_name_and_bookings_by_date_and_time(): void
    {
        $spaceZ = $this->space(attributes: ['name' => 'Zen Garden']);
        $spaceA = $this->space(attributes: ['name' => 'Auditorio']);
        $spaceM = $this->space(attributes: ['name' => 'Main Hall']);

        $this->bookingOf($spaceM, '20:00:00', '23:00:00', SpaceBookingStatus::Confirmed, '2026-12-15');
        $this->bookingOf($spaceM, '14:00:00', '18:00:00', SpaceBookingStatus::Confirmed, '2026-12-15');
        $this->bookingOf($spaceM, '14:00:00', '18:00:00', SpaceBookingStatus::Confirmed, '2026-12-14');

        $response = $this->actingAs($this->receptionist)
            ->json('GET', route('app.space-bookings.calendar'), ['start' => '2026-12-14', 'end' => '2026-12-21']);

        $spaces = $response->json('calendarSpaces');
        $this->assertSame(['Auditorio', 'Main Hall', 'Zen Garden'], array_map(fn ($s) => $s['name'], $spaces));

        $bookings = $response->json('calendarSpaceBookings');
        $this->assertSame(['2026-12-14', '2026-12-15', '2026-12-15'], array_map(fn ($b) => $b['event_date'], $bookings));
        $this->assertSame(['14:00', '14:00', '20:00'], array_map(fn ($b) => $b['start_time'], $bookings));
    }

    public function test_the_calendar_endpoint_excludes_inactive_spaces(): void
    {
        $active = $this->space(attributes: ['name' => 'Active', 'is_active' => true]);
        $inactive = $this->space(attributes: ['name' => 'Inactive', 'is_active' => false]);

        $response = $this->actingAs($this->receptionist)
            ->json('GET', route('app.space-bookings.calendar'), ['start' => '2026-12-14', 'end' => '2026-12-21']);

        $spaces = $response->json('calendarSpaces');
        $this->assertCount(1, $spaces);
        $this->assertSame('Active', $spaces[0]['name']);
    }
}
