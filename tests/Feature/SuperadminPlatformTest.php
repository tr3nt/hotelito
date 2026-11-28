<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Platform\CreateHotelWithOwnerAction;
use App\Enums\SubscriptionPlan;
use App\Enums\UserRole;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SuperadminPlatformTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $ownerA;

    protected function setUp(): void
    {
        parent::setUp();

        // Saturday 28/11/2026, 10:00 in Mexico City.
        $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00:00', 'America/Mexico_City'));

        $this->admin = User::factory()->superadmin()->create(['name' => 'Equipo Hotelito', 'email' => 'admin@hotelito.mx']);

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos', 'city' => 'Real de Catorce', 'state' => 'San Luis Potosí', 'plan' => SubscriptionPlan::Posada]);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia', 'city' => 'San Miguel de Allende', 'state' => 'Guanajuato', 'plan' => SubscriptionPlan::Boutique]);
        $this->ownerA = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create(['email' => 'maria@posadalosarcos.mx']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function hotelPayload(array $overrides = []): array
    {
        return [
            'name' => 'Hotel Vista Azul',
            'city' => 'Bacalar',
            'state' => 'Quintana Roo',
            'phone' => '983 834 2020',
            'email' => 'hola@vistaazul.mx',
            'plan' => SubscriptionPlan::Boutique->value,
            'subscription_ends_at' => '2026-12-28',
            'owner_name' => 'Ana Torres',
            'owner_email' => 'ana@vistaazul.mx',
            'owner_password' => 'clave-inicial-1',
            ...$overrides,
        ];
    }

    private function roomsFor(Hotel $hotel, int $count, bool $active = true): void
    {
        Room::factory()->count($count)->for($hotel)->create(['is_active' => $active]);
    }

    /**
     * A reservation in an existing room of the hotel, so it does not add rooms to the count.
     */
    private function reservationCreatedAt(Hotel $hotel, string $createdAt): Reservation
    {
        return Reservation::factory()->for($hotel)->create([
            'room_id' => Room::query()->withoutGlobalScopes()->where('hotel_id', $hotel->id)->firstOrFail()->id,
            'guest_id' => Guest::factory()->for($hotel)->create()->id,
            'created_at' => $createdAt,
        ]);
    }

    // Sign in

    public function test_the_superadmin_signs_in_and_lands_on_the_admin_dashboard(): void
    {
        $this->post(route('login.store'), ['email' => 'admin@hotelito.mx', 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($this->admin);

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->where('auth.user.is_superadmin', true)
                ->where('auth.user.role', null)
                ->where('auth.hotel', null));
    }

    public function test_hotel_users_still_land_on_their_own_dashboard(): void
    {
        $this->ownerA->update(['password' => 'password']);

        $this->post(route('login.store'), ['email' => 'maria@posadalosarcos.mx', 'password' => 'password'])
            ->assertRedirect(route('app.dashboard'));
    }

    public function test_a_deactivated_superadmin_cannot_sign_in(): void
    {
        $this->admin->is_active = false;
        $this->admin->save();

        $this->post(route('login.store'), ['email' => 'admin@hotelito.mx', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Tu cuenta está desactivada. Contacta al dueño del hotel.']);

        $this->assertGuest();
    }

    public function test_a_superadmin_who_is_already_signed_in_is_sent_away_from_the_login_page(): void
    {
        $this->actingAs($this->admin)->get('/login')->assertRedirect(route('admin.dashboard'));
    }

    public function test_a_superadmin_who_opens_the_hotel_panel_is_redirected_without_losing_the_session(): void
    {
        $this->actingAs($this->admin);

        foreach (['/app/dashboard', '/app/rooms', '/app/guests', '/app/payments'] as $url) {
            $this->get($url)->assertRedirect(route('admin.dashboard'));
        }

        $this->assertAuthenticatedAs($this->admin);
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_a_deactivated_superadmin_with_an_open_session_is_signed_out_of_the_hotel_panel_routes_and_blocked_from_admin(): void
    {
        $this->admin->is_active = false;
        $this->admin->save();

        $this->actingAs($this->admin->fresh())->get(route('admin.dashboard'))->assertForbidden();
        $this->get('/app/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    // Access control

    /**
     * @return array<string, array{0: UserRole}>
     */
    public static function hotelRoles(): array
    {
        return [
            'owner' => [UserRole::Owner],
            'manager' => [UserRole::Manager],
            'receptionist' => [UserRole::Receptionist],
        ];
    }

    #[DataProvider('hotelRoles')]
    public function test_hotel_users_get_403_on_every_admin_route(UserRole $role): void
    {
        $user = User::factory()->for($this->hotelA)->role($role)->create();

        $this->actingAs($user);

        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('admin.hotels.index'))->assertForbidden();
        $this->post(route('admin.hotels.store'), $this->hotelPayload())->assertForbidden();
        $this->put(route('admin.hotels.update', $this->hotelB), $this->hotelPayload())->assertForbidden();
        $this->patch(route('admin.hotels.toggle-active', $this->hotelB))->assertForbidden();

        $this->assertDatabaseMissing('hotels', ['name' => 'Hotel Vista Azul']);
        $this->assertTrue($this->hotelB->fresh()->is_active);
    }

    public function test_guests_are_redirected_to_login_from_the_admin_routes(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('admin.hotels.index'))->assertRedirect(route('login'));
        $this->post(route('admin.hotels.store'), [])->assertRedirect(route('login'));
    }

    public function test_the_superadmin_flag_cannot_be_set_through_mass_assignment(): void
    {
        $user = new User(['name' => 'Intruso', 'email' => 'intruso@example.com', 'password' => 'clave-1234', 'is_superadmin' => true]);

        $this->assertFalse($user->isSuperadmin());
    }

    public function test_hotel_users_are_not_flagged_as_superadmins_in_the_shared_props(): void
    {
        $this->actingAs($this->ownerA)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.is_superadmin', false)
                ->where('auth.user.role', 'owner'));
    }

    // Onboarding

    public function test_the_superadmin_creates_a_hotel_with_its_owner_who_can_sign_in_right_away(): void
    {
        $this->actingAs($this->admin)
            ->from(route('admin.hotels.index'))
            ->post(route('admin.hotels.store'), $this->hotelPayload())
            ->assertRedirect(route('admin.hotels.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Listo, dimos de alta «Hotel Vista Azul». Ana Torres ya puede entrar con su correo y la contraseña inicial.');

        $hotel = Hotel::query()->where('name', 'Hotel Vista Azul')->firstOrFail();

        $this->assertSame('hotel-vista-azul', $hotel->slug);
        $this->assertSame('Bacalar', $hotel->city);
        $this->assertSame(SubscriptionPlan::Boutique, $hotel->plan);
        $this->assertSame('2026-12-28', $hotel->subscription_ends_at->toDateString());
        $this->assertTrue($hotel->is_active);
        $this->assertSame('America/Mexico_City', $hotel->timezone);
        $this->assertSame('MXN', $hotel->currency);

        $owner = User::query()->where('email', 'ana@vistaazul.mx')->firstOrFail();

        $this->assertSame($hotel->id, $owner->hotel_id);
        $this->assertSame(UserRole::Owner, $owner->role);
        $this->assertTrue($owner->is_active);
        $this->assertFalse($owner->isSuperadmin());
        $this->assertTrue(Hash::check('clave-inicial-1', $owner->password));

        auth()->logout();

        $this->post(route('login.store'), ['email' => 'ana@vistaazul.mx', 'password' => 'clave-inicial-1'])
            ->assertRedirect(route('app.dashboard'));

        $this->get('/app/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Dashboard')
                ->where('auth.hotel.name', 'Hotel Vista Azul')
                ->where('auth.can.manage_team', true));
    }

    public function test_the_slug_is_unique_even_when_two_hotels_share_a_name(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('admin.hotels.store'), $this->hotelPayload())->assertSessionHasNoErrors();
        $this->post(route('admin.hotels.store'), $this->hotelPayload(['owner_email' => 'otro@vistaazul.mx']))->assertSessionHasNoErrors();
        $this->post(route('admin.hotels.store'), $this->hotelPayload(['owner_email' => 'tercero@vistaazul.mx', 'name' => 'Hotel Vista  Azul!']))->assertSessionHasNoErrors();

        $this->assertSame(
            ['hotel-vista-azul', 'hotel-vista-azul-2', 'hotel-vista-azul-3'],
            Hotel::query()->where('name', 'like', 'Hotel Vista%')->orderBy('id')->pluck('slug')->all(),
        );
    }

    public function test_the_hotel_and_its_owner_are_created_together_or_not_at_all(): void
    {
        User::factory()->for($this->hotelB)->create(['email' => 'ana@vistaazul.mx']);
        $hotels = Hotel::query()->count();

        try {
            // Skips validation on purpose: the database itself must refuse the repeated email and undo the hotel.
            app(CreateHotelWithOwnerAction::class)->handle($this->hotelPayload());

            $this->fail('The repeated email should have been refused by the database.');
        } catch (QueryException) {
            $this->assertSame($hotels, Hotel::query()->count());
            $this->assertDatabaseMissing('hotels', ['name' => 'Hotel Vista Azul']);
        }
    }

    public function test_a_hotel_can_be_created_without_a_due_date_or_contact_data(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.hotels.store'), $this->hotelPayload(['subscription_ends_at' => '', 'phone' => '', 'email' => '']))
            ->assertSessionHasNoErrors();

        $hotel = Hotel::query()->where('name', 'Hotel Vista Azul')->firstOrFail();

        $this->assertNull($hotel->subscription_ends_at);
        $this->assertNull($hotel->phone);
        $this->assertNull($hotel->email);
    }

    public function test_onboarding_without_data_shows_each_required_message(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.hotels.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'name' => 'Escribe el nombre del hotel.',
                'city' => 'Escribe la ciudad del hotel.',
                'state' => 'Escribe el estado del hotel.',
                'plan' => 'Elige el plan del hotel.',
                'owner_name' => 'Escribe el nombre del dueño.',
                'owner_email' => 'Escribe el correo del dueño. Lo usará para iniciar sesión.',
                'owner_password' => 'Escribe una contraseña inicial para el dueño.',
            ]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidHotelInputs(): array
    {
        return [
            'owner email already used by a hotel user' => [['owner_email' => 'maria@posadalosarcos.mx'], 'owner_email', 'Ese correo ya está registrado en Hotelito. Usa otro correo.'],
            'owner email already used by the superadmin' => [['owner_email' => 'admin@hotelito.mx'], 'owner_email', 'Ese correo ya está registrado en Hotelito. Usa otro correo.'],
            'malformed owner email' => [['owner_email' => 'ana@'], 'owner_email', 'Revisa el correo del dueño, parece que no es válido (por ejemplo, nombre@correo.com).'],
            'short password' => [['owner_password' => '1234567'], 'owner_password', 'La contraseña debe tener al menos 8 caracteres.'],
            'unknown plan' => [['plan' => 'premium'], 'plan', 'El plan elegido no es válido. Elige uno de la lista.'],
            'malformed due date' => [['subscription_ends_at' => '28/12/2026'], 'subscription_ends_at', 'La fecha de vencimiento no es válida.'],
            'name too long' => [['name' => str_repeat('a', 121)], 'name', 'El nombre es muy largo, usa máximo 120 caracteres.'],
            'phone with letters' => [['phone' => '55-ABCD'], 'phone', 'El teléfono solo puede llevar números, espacios y los signos + - ( ).'],
            'malformed hotel email' => [['email' => 'hola@'], 'email', 'Revisa el correo del hotel, parece que no es válido (por ejemplo, contacto@tuhotel.com).'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidHotelInputs')]
    public function test_invalid_onboarding_values_are_rejected_and_nothing_is_created(array $input, string $field, string $message): void
    {
        $hotels = Hotel::query()->count();
        $users = User::query()->count();

        $this->actingAs($this->admin)
            ->postJson(route('admin.hotels.store'), $this->hotelPayload($input))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message]);

        $this->assertSame($hotels, Hotel::query()->count());
        $this->assertSame($users, User::query()->count());
    }

    // Edit, suspend and reactivate

    public function test_the_superadmin_edits_the_plan_the_due_date_and_the_contact_of_a_hotel(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.hotels.update', $this->hotelA), [
                'name' => 'Posada Los Arcos de Catorce',
                'city' => 'Real de Catorce',
                'state' => 'San Luis Potosí',
                'plan' => SubscriptionPlan::Boutique->value,
                'subscription_ends_at' => '2027-01-15',
                'phone' => '488 887 2031',
                'email' => 'reservas@posadalosarcos.mx',
                // None of these can be changed from here.
                'owner_email' => 'otro@example.com',
                'is_active' => false,
                'slug' => 'otro-slug',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Guardamos los cambios de «Posada Los Arcos de Catorce».');

        $hotel = $this->hotelA->fresh();

        $this->assertSame('Posada Los Arcos de Catorce', $hotel->name);
        $this->assertSame(SubscriptionPlan::Boutique, $hotel->plan);
        $this->assertSame('2027-01-15', $hotel->subscription_ends_at->toDateString());
        $this->assertSame('reservas@posadalosarcos.mx', $hotel->email);
        $this->assertTrue($hotel->is_active);
        $this->assertSame($this->hotelA->slug, $hotel->slug);
        $this->assertSame('maria@posadalosarcos.mx', $this->ownerA->fresh()->email);
    }

    public function test_editing_a_hotel_does_not_ask_for_the_owner_account(): void
    {
        $this->actingAs($this->admin)
            ->putJson(route('admin.hotels.update', $this->hotelA), [
                'name' => 'Posada Los Arcos',
                'city' => 'Real de Catorce',
                'state' => 'San Luis Potosí',
                'plan' => 'posada',
            ])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->putJson(route('admin.hotels.update', $this->hotelA), ['name' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Escribe el nombre del hotel.', 'plan' => 'Elige el plan del hotel.'])
            ->assertJsonMissingValidationErrors('owner_email');
    }

    public function test_suspending_a_hotel_blocks_its_team_from_the_panel_and_reactivating_opens_it_again(): void
    {
        $manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create();

        $this->actingAs($this->ownerA)->get('/app/dashboard')->assertOk();

        $this->actingAs($this->admin)
            ->patch(route('admin.hotels.toggle-active', $this->hotelA))
            ->assertSessionHas('success', '«Posada Los Arcos» quedó suspendido. Su equipo ya no puede entrar al panel.');
        $this->assertFalse($this->hotelA->fresh()->is_active);

        foreach ([$this->ownerA->fresh(), $manager->fresh()] as $teamMember) {
            $this->actingAs($teamMember)
                ->get('/app/dashboard')
                ->assertRedirect(route('login'))
                ->assertSessionHas('error', 'Tu sesión se cerró porque tu hotel no está activo. Comunícate con soporte de Hotelito.');

            $this->assertGuest();
        }

        // Nor can they sign in again while the hotel is suspended.
        $this->ownerA->update(['password' => 'password']);
        $this->post(route('login.store'), ['email' => 'maria@posadalosarcos.mx', 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($this->admin)
            ->patch(route('admin.hotels.toggle-active', $this->hotelA))
            ->assertSessionHas('success', '«Posada Los Arcos» quedó activo de nuevo. Su equipo ya puede entrar al panel.');

        $this->actingAs($this->ownerA->fresh())->get('/app/dashboard')->assertOk();
    }

    public function test_suspending_one_hotel_does_not_affect_another(): void
    {
        $ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();

        $this->actingAs($this->admin)->patch(route('admin.hotels.toggle-active', $this->hotelA));

        $this->actingAs($ownerB->fresh())->get('/app/dashboard')->assertOk();
        $this->assertTrue($this->hotelB->fresh()->is_active);
    }

    // Hotel list

    public function test_the_hotel_list_shows_plans_due_dates_owners_and_counts(): void
    {
        $this->hotelA->update(['subscription_ends_at' => '2026-12-03']);
        $this->roomsFor($this->hotelA, 3);
        User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->reservationCreatedAt($this->hotelA, '2026-11-10 12:00:00');
        $this->reservationCreatedAt($this->hotelA, '2026-11-11 12:00:00');

        $this->actingAs($this->admin)
            ->get(route('admin.hotels.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Hotels/Index')
                ->has('hotels', 2)
                ->where('hotels.0.name', 'Hotel Boutique Casa Bugambilia')
                ->where('hotels.1.name', 'Posada Los Arcos')
                ->where('hotels.1.plan_label', 'Plan Posada')
                ->where('hotels.1.plan_price', 499)
                ->where('hotels.1.room_limit', 10)
                ->where('hotels.1.subscription_ends_at', '2026-12-03')
                ->where('hotels.1.days_until_renewal', 5)
                ->where('hotels.1.is_active', true)
                ->where('hotels.1.rooms_count', 3)
                ->where('hotels.1.users_count', 2)
                ->where('hotels.1.reservations_count', 2)
                ->where('hotels.1.owner.email', 'maria@posadalosarcos.mx')
                ->where('hotels.0.owner', null)
                ->where('pagination.total', 2)
                ->has('plans', 2));
    }

    public function test_the_hotel_list_can_be_searched_and_filtered(): void
    {
        $this->hotelB->is_active = false;
        $this->hotelB->save();
        User::factory()->for($this->hotelB)->role(UserRole::Owner)->create(['email' => 'carlos@casabugambilia.mx']);

        $this->actingAs($this->admin);

        $cases = [
            [['search' => 'arcos'], 'Posada Los Arcos'],
            [['search' => 'san miguel'], 'Hotel Boutique Casa Bugambilia'],
            [['search' => 'guanajuato'], 'Hotel Boutique Casa Bugambilia'],
            [['search' => 'carlos@casabugambilia'], 'Hotel Boutique Casa Bugambilia'],
            [['plan' => 'posada'], 'Posada Los Arcos'],
            [['plan' => 'boutique'], 'Hotel Boutique Casa Bugambilia'],
            [['status' => 'active'], 'Posada Los Arcos'],
            [['status' => 'suspended'], 'Hotel Boutique Casa Bugambilia'],
        ];

        foreach ($cases as [$query, $expectedName]) {
            $this->get(route('admin.hotels.index', $query))
                ->assertInertia(fn (Assert $page) => $page->has('hotels', 1)->where('hotels.0.name', $expectedName));
        }

        $this->get(route('admin.hotels.index', ['plan' => 'boutique', 'status' => 'active']))
            ->assertInertia(fn (Assert $page) => $page->has('hotels', 0));
        $this->get(route('admin.hotels.index', ['plan' => 'inexistente', 'status' => 'raro']))
            ->assertInertia(fn (Assert $page) => $page->has('hotels', 2)->where('filters.plan', null)->where('filters.status', null));
    }

    public function test_the_search_by_email_only_looks_at_owners(): void
    {
        User::factory()->for($this->hotelB)->role(UserRole::Receptionist)->create(['email' => 'recepcion@casabugambilia.mx']);

        $this->actingAs($this->admin)
            ->get(route('admin.hotels.index', ['search' => 'recepcion@casabugambilia']))
            ->assertInertia(fn (Assert $page) => $page->has('hotels', 0));
    }

    public function test_the_hotel_list_is_paginated_by_fifteen(): void
    {
        Hotel::factory()->count(16)->create();

        $this->actingAs($this->admin)
            ->get(route('admin.hotels.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('hotels', 15)
                ->where('pagination.total', 18)
                ->where('pagination.last_page', 2));
    }

    // Platform metrics

    public function test_the_metrics_add_up_every_hotel_of_the_platform(): void
    {
        $hotelC = Hotel::factory()->create(['plan' => SubscriptionPlan::Posada, 'is_active' => false]);
        Hotel::factory()->create(['plan' => SubscriptionPlan::Posada]);

        $this->roomsFor($this->hotelA, 3);
        $this->roomsFor($this->hotelA, 2, active: false);
        $this->roomsFor($this->hotelB, 4);
        $this->roomsFor($hotelC, 2);

        // Created this month in Mexico City: the 1st at 00:00 local is 06:00 UTC.
        $this->reservationCreatedAt($this->hotelA, '2026-11-01 06:00:00');
        $this->reservationCreatedAt($this->hotelA, '2026-11-20 12:00:00');
        $this->reservationCreatedAt($this->hotelB, '2026-11-27 12:00:00');
        $this->reservationCreatedAt($hotelC, '2026-11-10 12:00:00');
        // Not this month: the last second of October in Mexico City, and the first moment of December.
        $this->reservationCreatedAt($this->hotelA, '2026-11-01 05:59:59');
        $this->reservationCreatedAt($this->hotelB, '2026-12-01 06:00:00');

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.hotels_total', 4)
                ->where('metrics.hotels_active', 3)
                ->where('metrics.hotels_suspended', 1)
                // Active hotels only: Posada + Boutique + Posada. The suspended one does not pay.
                ->where('metrics.monthly_revenue', 1897)
                // 3 + 4 + 2 active rooms; the 2 inactive ones do not count.
                ->where('metrics.active_rooms', 9)
                ->where('metrics.reservations_this_month', 4));
    }

    public function test_the_dashboard_lists_the_latest_hotels_and_the_subscriptions_about_to_expire(): void
    {
        $this->hotelA->update(['subscription_ends_at' => '2026-12-05']);
        $this->hotelB->update(['subscription_ends_at' => '2026-12-20']);
        Hotel::factory()->create(['name' => 'Hotel Vencido', 'subscription_ends_at' => '2026-11-20']);
        Hotel::factory()->create(['name' => 'Hotel En Siete', 'subscription_ends_at' => '2026-12-05']);
        Hotel::factory()->create(['name' => 'Hotel En Ocho', 'subscription_ends_at' => '2026-12-06']);
        Hotel::factory()->create(['name' => 'Hotel Suspendido', 'subscription_ends_at' => '2026-11-25', 'is_active' => false]);
        Hotel::factory()->create(['name' => 'Hotel Sin Fecha']);

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('recentHotels', 5)
                ->where('recentHotels.0.name', 'Hotel Sin Fecha')
                ->where('recentHotels.1.name', 'Hotel Suspendido')
                ->has('expiringHotels', 3)
                ->where('expiringHotels.0.name', 'Hotel Vencido')
                ->where('expiringHotels.0.days_until_renewal', -8)
                ->where('expiringHotels.1.subscription_ends_at', '2026-12-05')
                ->where('expiringHotels.2.subscription_ends_at', '2026-12-05'));
    }

    public function test_the_platform_metrics_do_not_break_the_isolation_of_the_hotel_panel(): void
    {
        $this->roomsFor($this->hotelA, 2);
        $this->roomsFor($this->hotelB, 3);
        $ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();

        // The superadmin sees the whole platform...
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('metrics.active_rooms', 5));

        // ...while every hotel only sees its own data, right after.
        $this->actingAs($this->ownerA)
            ->get(route('app.rooms.index'))
            ->assertInertia(fn (Assert $page) => $page->has('rooms', 2)->where('totalRooms', 2));

        $this->actingAs($ownerB)
            ->get(route('app.rooms.index'))
            ->assertInertia(fn (Assert $page) => $page->has('rooms', 3)->where('totalRooms', 3));

        $this->actingAs($this->ownerA)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('stats.active_rooms', 2));
    }

    // Model and enum

    public function test_the_subscription_plans_expose_label_price_room_limit_and_color(): void
    {
        $this->assertSame(
            [
                ['value' => 'posada', 'label' => 'Plan Posada', 'price' => 499, 'room_limit' => 10, 'color' => 'secondary'],
                ['value' => 'boutique', 'label' => 'Plan Boutique', 'price' => 899, 'room_limit' => 30, 'color' => 'primary'],
            ],
            SubscriptionPlan::options(),
        );
        $this->assertSame(499, SubscriptionPlan::Posada->monthlyPrice());
        $this->assertSame(30, SubscriptionPlan::Boutique->roomLimit());
    }

    public function test_a_new_hotel_starts_on_the_posada_plan_without_a_due_date(): void
    {
        $hotel = Hotel::factory()->create();

        $this->assertSame(SubscriptionPlan::Posada, $hotel->plan);
        $this->assertSame(SubscriptionPlan::Posada, $hotel->fresh()->plan);
        $this->assertNull($hotel->fresh()->subscription_ends_at);
        $this->assertNull($hotel->daysUntilRenewal());
    }

    public function test_a_superadmin_has_no_hotel_and_no_role(): void
    {
        $this->assertNull($this->admin->hotel_id);
        $this->assertNull($this->admin->role);
        $this->assertTrue($this->admin->isSuperadmin());
        $this->assertFalse($this->ownerA->isSuperadmin());
    }

    public function test_a_superadmin_has_none_of_the_hotel_permissions(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.can.manage_team', false)
                ->where('auth.can.manage_rooms', false)
                ->where('auth.can.manage_settings', false)
                ->where('auth.can.manage_staff', false));
    }
}
