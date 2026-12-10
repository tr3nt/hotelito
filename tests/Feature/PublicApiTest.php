<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\SpaceBookingStatus;
use App\Enums\SpacePricingType;
use App\Enums\UserRole;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SeasonalRate;
use App\Models\Space;
use App\Models\SpaceBooking;
use App\Models\User;
use App\Services\PublicApi\HotelPublicApiKeyService;
use App\Services\PublicApi\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The public API v1 for the hotel websites (key, tenant isolation, CORS, rate limits, honeypot, rooms, spaces)
 * and the internal endpoints that manage the key.
 */
class PublicApiTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/public';

    private Hotel $hotelA;

    private Hotel $hotelB;

    private string $keyA;

    private string $keyB;

    private User $ownerA;

    private User $managerA;

    private User $receptionistA;

    private User $housekeeperA;

    private User $ownerB;

    private RoomType $roomTypeA;

    private RoomType $roomTypeB;

    private Space $hallA;

    private Space $terraceA;

    private Space $hallB;

    protected function setUp(): void
    {
        parent::setUp();

        // Friday 04/12/2026, 10:00 in Mexico City.
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos', 'phone' => '444 123 4567', 'email' => 'hola@losarcos.mx']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);

        $this->ownerA = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->managerA = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create();
        $this->receptionistA = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->housekeeperA = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();

        $this->keyA = $this->enableApi($this->hotelA);
        $this->keyB = $this->enableApi($this->hotelB);

        $this->roomTypeA = RoomType::factory()->for($this->hotelA)->create(['name' => 'Habitación Doble', 'base_price' => 1000, 'max_guests' => 3, 'description' => 'Cama king y balcón']);
        Room::factory()->for($this->hotelA)->create(['room_type_id' => $this->roomTypeA->id, 'name' => 'Cabaña Copal']);
        Room::factory()->for($this->hotelA)->create(['room_type_id' => $this->roomTypeA->id, 'name' => 'Cabaña Nogal']);

        $this->roomTypeB = RoomType::factory()->for($this->hotelB)->create(['name' => 'Suite Bugambilia', 'base_price' => 3000, 'max_guests' => 4]);
        Room::factory()->for($this->hotelB)->create(['room_type_id' => $this->roomTypeB->id, 'name' => 'Suite Secreta']);

        $this->hallA = Space::factory()->for($this->hotelA)->create(['name' => 'Salón Bugambilia', 'capacity' => 80, 'base_price' => 8000, 'pricing_type' => SpacePricingType::PerEvent]);
        $this->terraceA = Space::factory()->for($this->hotelA)->create(['name' => 'Terraza', 'capacity' => 30, 'base_price' => 500, 'pricing_type' => SpacePricingType::PerHour]);
        $this->hallB = Space::factory()->for($this->hotelB)->create(['name' => 'Jardín del Otro Hotel', 'capacity' => 200, 'base_price' => 20000]);
    }

    /**
     * The creating endpoints allow 5 requests a minute; tests that send more start a new minute.
     */
    private function resetRateLimits(): void
    {
        Cache::flush();
    }

    private function enableApi(Hotel $hotel, ?array $origins = null): string
    {
        $key = app(HotelPublicApiKeyService::class)->rotate($hotel);
        $hotel->update(['public_api_enabled' => true, 'allowed_web_origins' => $origins]);

        return $key;
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, string>  $headers
     */
    private function apiGet(string $path, array $query = [], ?string $key = null, array $headers = []): TestResponse
    {
        return $this->getJson(self::BASE.$path.($query === [] ? '' : '?'.http_build_query($query)), [
            'X-Hotel-Api-Key' => $key ?? $this->keyA,
            ...$headers,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    private function apiPost(string $path, array $payload, ?string $key = null, array $headers = []): TestResponse
    {
        return $this->postJson(self::BASE.$path, $payload, [
            'X-Hotel-Api-Key' => $key ?? $this->keyA,
            ...$headers,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function reservationPayload(array $overrides = []): array
    {
        return [
            'room_type_id' => $this->roomTypeA->id,
            'check_in' => '2026-12-10',
            'check_out' => '2026-12-12',
            'guests_count' => 2,
            'guest_name' => 'Ana Ramírez',
            'guest_phone' => '+52 444 123 4567',
            'guest_email' => 'ana@correo.mx',
            'notes' => 'Llegamos tarde',
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function eventPayload(array $overrides = []): array
    {
        return [
            'space_id' => $this->hallA->id,
            'event_name' => 'Boda Familia López',
            'event_date' => '2026-12-20',
            'start_time' => '14:00',
            'end_time' => '22:00',
            'client_name' => 'Familia López',
            'client_phone' => '55 1234 5678',
            'client_email' => 'lopez@correo.mx',
            'guests_count' => 60,
            'notes' => 'Con mariachi',
            ...$overrides,
        ];
    }

    private function bookEvent(Space $space, string $status, string $start, string $end, string $date = '2026-12-20'): SpaceBooking
    {
        return SpaceBooking::factory()->for($space->hotel)->create([
            'space_id' => $space->id,
            'event_name' => 'Evento Reservado Privado',
            'client_name' => 'Cliente Confidencial',
            'client_phone' => '55 9999 0000',
            'event_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'status' => $status,
        ]);
    }

    // ----------------------------------------------------------------------------------------------------
    // Key, authentication and tenant
    // ----------------------------------------------------------------------------------------------------

    public function test_a_request_without_a_key_is_rejected_with_a_generic_message(): void
    {
        $this->getJson(self::BASE.'/hotel')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Credenciales de API inválidas o integración desactivada.']);
    }

    public function test_an_unknown_key_is_rejected(): void
    {
        $this->apiGet('/hotel', key: 'htl_live_'.str_repeat('x', 40))
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Credenciales de API inválidas o integración desactivada.']);
    }

    public function test_a_valid_key_of_a_disabled_integration_is_rejected(): void
    {
        $this->hotelA->update(['public_api_enabled' => false]);

        $this->apiGet('/hotel')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Credenciales de API inválidas o integración desactivada.']);
    }

    public function test_a_valid_key_of_an_inactive_hotel_is_rejected(): void
    {
        $this->hotelA->forceFill(['is_active' => false])->save();

        $this->apiGet('/hotel')->assertUnauthorized();
    }

    public function test_the_key_is_stored_only_as_a_sha256_hash_with_a_visible_prefix(): void
    {
        $hotel = $this->hotelA->fresh();

        $this->assertStringStartsWith('htl_live_', $this->keyA);
        $this->assertSame(49, strlen($this->keyA));
        $this->assertSame(hash('sha256', $this->keyA), $hotel->public_api_key_hash);
        $this->assertSame(substr($this->keyA, 0, 13), $hotel->public_api_key_prefix);
        $this->assertDatabaseMissing('hotels', ['public_api_key_hash' => $this->keyA]);
        $this->assertArrayNotHasKey('public_api_key_hash', $hotel->toArray());
    }

    public function test_the_hotel_endpoint_returns_only_safe_public_data(): void
    {
        $this->hotelA->update(['whatsapp_access_token' => 'secreto-whatsapp']);

        $response = $this->apiGet('/hotel')
            ->assertOk()
            ->assertExactJson([
                'name' => 'Posada Los Arcos',
                'city' => 'Real de Catorce',
                'state' => 'San Luis Potosí',
                'phone' => '444 123 4567',
                'email' => 'hola@losarcos.mx',
                'check_in_time' => '15:00',
                'check_out_time' => '12:00',
                'currency' => 'MXN',
                'has_spaces' => true,
            ]);

        $this->assertStringNotContainsString('secreto-whatsapp', $response->getContent());
        $this->assertStringNotContainsString($this->keyA, $response->getContent());
    }

    public function test_has_spaces_is_false_when_the_hotel_has_no_active_space(): void
    {
        $this->hotelA->spaces()->update(['is_active' => false]);

        $this->apiGet('/hotel')->assertOk()->assertJsonPath('has_spaces', false);
    }

    public function test_a_hotel_id_sent_by_the_client_is_ignored(): void
    {
        $this->apiGet('/hotel', ['hotel_id' => $this->hotelB->id])
            ->assertOk()
            ->assertJsonPath('name', 'Posada Los Arcos');

        $this->apiGet('/spaces', ['hotel_id' => $this->hotelB->id])
            ->assertOk()
            ->assertJsonCount(2, 'spaces');

        $response = $this->apiPost('/space-bookings', $this->eventPayload(['hotel_id' => $this->hotelB->id]))->assertCreated();

        $this->assertSame($this->hotelA->id, SpaceBooking::query()->findOrFail($response->json('id'))->hotel_id);
    }

    public function test_the_tenant_context_filters_models_and_is_cleared_after_each_request(): void
    {
        $this->apiGet('/hotel')->assertOk();

        $this->assertNull(app(TenantContext::class)->hotelId());
        $this->assertSame(3, Space::query()->count());

        app(TenantContext::class)->set($this->hotelA->id);
        $this->assertSame(2, Space::query()->count());
        app(TenantContext::class)->clear();
    }

    // ----------------------------------------------------------------------------------------------------
    // CORS and limits
    // ----------------------------------------------------------------------------------------------------

    public function test_an_origin_outside_the_hotel_list_is_forbidden(): void
    {
        $this->hotelA->update(['allowed_web_origins' => ['https://hotelposada.com']]);

        $this->apiGet('/hotel', headers: ['Origin' => 'https://sitio-malo.com'])
            ->assertForbidden()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_an_allowed_origin_gets_the_cors_headers(): void
    {
        $this->hotelA->update(['allowed_web_origins' => ['https://hotelposada.com', 'https://www.hotelposada.com']]);

        $this->apiGet('/hotel', headers: ['Origin' => 'https://www.hotelposada.com'])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'https://www.hotelposada.com')
            ->assertHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->assertHeader('Access-Control-Allow-Headers', 'Content-Type, X-Hotel-Api-Key, Accept');
    }

    public function test_without_a_list_of_origins_any_website_can_call_with_a_valid_key(): void
    {
        $this->apiGet('/hotel', headers: ['Origin' => 'https://cualquiera.com'])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*');
    }

    public function test_cors_headers_are_also_sent_on_validation_errors(): void
    {
        $this->hotelA->update(['allowed_web_origins' => ['https://hotelposada.com']]);

        $this->apiPost('/reservations', [], headers: ['Origin' => 'https://hotelposada.com'])
            ->assertUnprocessable()
            ->assertHeader('Access-Control-Allow-Origin', 'https://hotelposada.com');
    }

    public function test_the_browser_preflight_is_answered_without_a_key(): void
    {
        $this->call('OPTIONS', self::BASE.'/reservations', [], [], [], [
            'HTTP_ORIGIN' => 'https://hotelposada.com',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type,x-hotel-api-key',
        ])
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->assertHeader('Access-Control-Allow-Headers', 'Content-Type, X-Hotel-Api-Key, Accept');
    }

    public function test_reading_is_limited_to_sixty_requests_a_minute_per_hotel(): void
    {
        for ($request = 0; $request < 60; $request++) {
            $this->apiGet('/hotel')->assertOk();
        }

        $this->apiGet('/hotel')
            ->assertStatus(429)
            ->assertJsonPath('message', 'Demasiadas solicitudes. Espera un momento e inténtalo de nuevo.');

        // Another hotel has its own allowance.
        $this->apiGet('/hotel', key: $this->keyB)->assertOk();
    }

    public function test_creating_is_limited_to_five_requests_a_minute_per_hotel(): void
    {
        for ($request = 0; $request < 5; $request++) {
            $this->apiPost('/reservations', [])->assertUnprocessable();
        }

        $this->apiPost('/reservations', [])->assertStatus(429);
        $this->apiPost('/space-bookings', [])->assertStatus(429);
        $this->apiPost('/reservations', [], key: $this->keyB)->assertUnprocessable();
    }

    // ----------------------------------------------------------------------------------------------------
    // Rooms
    // ----------------------------------------------------------------------------------------------------

    public function test_availability_lists_room_types_with_the_seasonal_price_night_by_night(): void
    {
        SeasonalRate::factory()->for($this->hotelA)->between('2026-12-20', '2026-12-21')->percentage(20)->create(['name' => 'Fin de año']);

        $response = $this->apiGet('/availability', ['check_in' => '2026-12-19', 'check_out' => '2026-12-22', 'guests' => 2])
            ->assertOk()
            ->assertJsonPath('nights', 3)
            ->assertJsonPath('currency', 'MXN')
            ->assertJsonCount(1, 'room_types')
            ->assertJsonPath('room_types.0.room_type_id', $this->roomTypeA->id)
            ->assertJsonPath('room_types.0.name', 'Habitación Doble')
            ->assertJsonPath('room_types.0.description', 'Cama king y balcón')
            ->assertJsonPath('room_types.0.max_occupancy', 3)
            ->assertJsonPath('room_types.0.available_rooms', 2)
            ->assertJsonPath('room_types.0.nights', 3)
            ->assertJsonPath('room_types.0.total_amount', 3400)
            ->assertJsonPath('room_types.0.nightly_breakdown.0.rate', 1000)
            ->assertJsonPath('room_types.0.nightly_breakdown.1.rate', 1200)
            ->assertJsonPath('room_types.0.nightly_breakdown.1.season_name', 'Fin de año')
            ->assertJsonPath('room_types.0.nightly_breakdown.2.rate', 1200);

        $this->assertStringNotContainsString('Cabaña', $response->getContent());
        $this->assertStringNotContainsString('Suite', $response->getContent());
    }

    public function test_availability_counts_only_free_rooms_and_hides_room_numbers_and_guests(): void
    {
        $guest = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Huésped', 'last_name' => 'Hospedado']);
        Reservation::factory()->for($this->hotelA)->between('2026-12-10', '2026-12-12')->withStatus(ReservationStatus::CheckedIn)->create([
            'room_id' => Room::query()->where('name', 'Cabaña Copal')->value('id'),
            'guest_id' => $guest->id,
        ]);

        $response = $this->apiGet('/availability', ['check_in' => '2026-12-10', 'check_out' => '2026-12-11'])
            ->assertOk()
            ->assertJsonPath('room_types.0.available_rooms', 1);

        $this->assertStringNotContainsString('Cabaña', $response->getContent());
        $this->assertStringNotContainsString('Hospedado', $response->getContent());

        // Both rooms taken: the room type is no longer offered.
        Reservation::factory()->for($this->hotelA)->between('2026-12-10', '2026-12-12')->create([
            'room_id' => Room::query()->where('name', 'Cabaña Nogal')->value('id'),
            'guest_id' => $guest->id,
        ]);

        $this->apiGet('/availability', ['check_in' => '2026-12-10', 'check_out' => '2026-12-11'])
            ->assertOk()
            ->assertJsonCount(0, 'room_types');
    }

    public function test_availability_skips_inactive_room_types_and_those_too_small_for_the_guests(): void
    {
        $this->apiGet('/availability', ['check_in' => '2026-12-10', 'check_out' => '2026-12-11', 'guests' => 4])
            ->assertOk()
            ->assertJsonCount(0, 'room_types');

        $this->roomTypeA->update(['is_active' => false]);

        $this->apiGet('/availability', ['check_in' => '2026-12-10', 'check_out' => '2026-12-11'])
            ->assertOk()
            ->assertJsonCount(0, 'room_types');
    }

    public function test_availability_never_shows_rooms_or_prices_of_another_hotel(): void
    {
        $response = $this->apiGet('/availability', ['check_in' => '2026-12-10', 'check_out' => '2026-12-11'])->assertOk();

        $this->assertStringNotContainsString('Suite', $response->getContent());
        $this->assertStringNotContainsString('Secreta', $response->getContent());

        $this->apiGet('/availability', ['check_in' => '2026-12-10', 'check_out' => '2026-12-11'], key: $this->keyB)
            ->assertOk()
            ->assertJsonPath('room_types.0.name', 'Suite Bugambilia')
            ->assertJsonPath('room_types.0.total_amount', 3000);
    }

    public function test_availability_validates_its_dates(): void
    {
        $this->apiGet('/availability')->assertUnprocessable()->assertJsonValidationErrors(['check_in', 'check_out']);

        $this->apiGet('/availability', ['check_in' => '2026-12-03', 'check_out' => '2026-12-05'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['check_in']);

        $this->apiGet('/availability', ['check_in' => '2026-12-10', 'check_out' => '2026-12-10'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['check_out']);

        $this->apiGet('/availability', ['check_in' => '2026-12-10', 'check_out' => '2026-12-11', 'guests' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['guests']);

        $this->apiGet('/availability', ['check_in' => '2026-12-10', 'check_out' => '2027-06-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['check_out']);

        // Today, in the hotel's time zone, is a valid check-in.
        $this->apiGet('/availability', ['check_in' => '2026-12-04', 'check_out' => '2026-12-05'])->assertOk();
    }

    public function test_a_reservation_request_is_created_as_pending_with_the_price_calculated_by_the_server(): void
    {
        SeasonalRate::factory()->for($this->hotelA)->between('2026-12-11', '2026-12-11')->percentage(50)->create();

        $this->apiPost('/reservations', $this->reservationPayload([
            'total_amount' => 1,
            'nightly_rate' => 1,
            'status' => 'confirmed',
            'paid_amount' => 5000,
        ]))
            ->assertCreated()
            ->assertJsonPath('code', 'RES-0001')
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('status_label', 'Pendiente de confirmación')
            ->assertJsonPath('check_in', '2026-12-10')
            ->assertJsonPath('check_out', '2026-12-12')
            ->assertJsonPath('nights', 2)
            ->assertJsonPath('total_amount', 2500)
            ->assertJsonPath('message', 'Solicitud de reserva recibida. El hotel confirmará tu estancia a la brevedad.');

        $reservation = Reservation::query()->firstOrFail();
        $this->assertSame($this->hotelA->id, $reservation->hotel_id);
        $this->assertSame(ReservationStatus::Pending, $reservation->status);
        $this->assertSame('2500.00', $reservation->total_amount);
        $this->assertSame('0.00', $reservation->paid_amount);
        $this->assertSame(2, $reservation->adults);
        $this->assertStringContainsString('Llegamos tarde', (string) $reservation->notes);
        $this->assertSame('Ana', $reservation->guest->first_name);
        $this->assertSame('Ramírez', $reservation->guest->last_name);
    }

    public function test_a_reservation_request_reuses_the_guest_with_the_same_normalized_phone(): void
    {
        $existing = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Ana', 'last_name' => 'Ramírez', 'phone' => '444-123-4567', 'email' => null]);
        $otherHotelGuest = Guest::factory()->for($this->hotelB)->create(['phone' => '444 123 4567']);

        $this->apiPost('/reservations', $this->reservationPayload(['guest_name' => 'Ana R.']))->assertCreated();

        $this->assertSame($existing->id, Reservation::query()->firstOrFail()->guest_id);
        $this->assertSame(1, Guest::query()->where('hotel_id', $this->hotelA->id)->count());
        $this->assertNotSame($otherHotelGuest->id, Reservation::query()->firstOrFail()->guest_id);
    }

    public function test_a_reservation_request_with_a_filled_honeypot_is_rejected_and_creates_nothing(): void
    {
        $this->apiPost('/reservations', $this->reservationPayload(['website' => 'http://spam.example']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['website']);

        $this->apiPost('/reservations', $this->reservationPayload(['company_website' => 'spam']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['company_website']);

        $this->assertSame(0, Reservation::query()->count());
        $this->assertSame(0, Guest::query()->count());

        // An empty honeypot is what a person sends.
        $this->apiPost('/reservations', $this->reservationPayload(['website' => '']))->assertCreated();
    }

    public function test_a_reservation_request_cannot_overbook_a_room_type(): void
    {
        $this->apiPost('/reservations', $this->reservationPayload())->assertCreated();
        $this->apiPost('/reservations', $this->reservationPayload(['guest_name' => 'Luis Pérez', 'guest_phone' => '55 1111 2222']))->assertCreated();

        $this->apiPost('/reservations', $this->reservationPayload(['guest_name' => 'Marta Gómez', 'guest_phone' => '55 3333 4444']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_type_id'])
            ->assertJsonPath('errors.room_type_id.0', 'Ya no hay habitaciones disponibles de ese tipo para las fechas elegidas. Prueba con otras fechas.');

        $this->assertSame(2, Reservation::query()->count());
        $this->assertSame(2, Reservation::query()->distinct('room_id')->count('room_id'));
        $this->assertSame(0, Guest::query()->where('first_name', 'Marta')->count());
    }

    public function test_a_reservation_request_cannot_use_a_room_type_of_another_hotel(): void
    {
        $this->apiPost('/reservations', $this->reservationPayload(['room_type_id' => $this->roomTypeB->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_type_id']);

        $this->assertSame(0, Reservation::query()->count());
    }

    public function test_a_reservation_request_validates_capacity_dates_and_contact_data(): void
    {
        $this->apiPost('/reservations', $this->reservationPayload(['guests_count' => 4]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.guests_count.0', 'Este tipo de habitación admite hasta 3 personas.');

        $this->apiPost('/reservations', $this->reservationPayload(['check_in' => '2026-12-01', 'check_out' => '2026-12-03']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['check_in']);

        $this->apiPost('/reservations', $this->reservationPayload(['guest_email' => 'no-es-correo', 'guest_phone' => 'abc']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['guest_email', 'guest_phone']);

        $this->apiPost('/reservations', $this->reservationPayload(['notes' => str_repeat('a', 501)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['notes']);

        $this->resetRateLimits();

        $this->apiPost('/reservations', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_type_id', 'check_in', 'check_out', 'guests_count', 'guest_name', 'guest_phone']);

        $this->assertSame(0, Reservation::query()->count());
    }

    // ----------------------------------------------------------------------------------------------------
    // Spaces and events
    // ----------------------------------------------------------------------------------------------------

    public function test_the_spaces_catalog_lists_only_active_spaces_of_the_hotel(): void
    {
        Space::factory()->for($this->hotelA)->inactive()->create(['name' => 'Salón Cerrado']);

        $response = $this->apiGet('/spaces')
            ->assertOk()
            ->assertJsonCount(2, 'spaces')
            ->assertJsonPath('spaces.0.name', 'Salón Bugambilia')
            ->assertJsonPath('spaces.0.capacity', 80)
            ->assertJsonPath('spaces.0.pricing_type', 'per_event')
            ->assertJsonPath('spaces.0.base_price', 8000)
            ->assertJsonPath('spaces.1.name', 'Terraza')
            ->assertJsonMissingPath('spaces.0.available')
            ->assertJsonMissingPath('spaces.0.estimated_price');

        $this->assertStringNotContainsString('Salón Cerrado', $response->getContent());
        $this->assertStringNotContainsString('Otro Hotel', $response->getContent());
    }

    public function test_the_spaces_catalog_filters_by_capacity(): void
    {
        $this->apiGet('/spaces', ['guests_count' => 50])
            ->assertOk()
            ->assertJsonCount(1, 'spaces')
            ->assertJsonPath('spaces.0.name', 'Salón Bugambilia');

        $this->apiGet('/spaces', ['guests_count' => 500])->assertOk()->assertJsonCount(0, 'spaces');
    }

    public function test_spaces_report_availability_without_revealing_any_event_data(): void
    {
        $this->bookEvent($this->hallA, 'confirmed', '14:00:00', '20:00:00');

        $busy = $this->apiGet('/spaces', ['event_date' => '2026-12-20', 'start_time' => '16:00', 'end_time' => '22:00'])->assertOk();
        $this->assertFalse($busy->json('spaces.0.available'));
        $this->assertSame('Salón Bugambilia', $busy->json('spaces.0.name'));
        $this->assertEquals(8000, $busy->json('spaces.0.estimated_price'));
        $this->assertTrue($busy->json('spaces.1.available'));

        foreach (['Evento Reservado Privado', 'Cliente Confidencial', '9999', 'client_name', 'event_name', 'balance_due', 'paid_amount'] as $secret) {
            $this->assertStringNotContainsString($secret, $busy->getContent());
        }

        $free = $this->apiGet('/spaces', ['event_date' => '2026-12-20', 'start_time' => '09:00', 'end_time' => '13:00'])->assertOk();
        $this->assertTrue($free->json('spaces.0.available'));

        // An event that starts exactly when the other ends does not overlap.
        $touching = $this->apiGet('/spaces', ['event_date' => '2026-12-20', 'start_time' => '20:00', 'end_time' => '23:00'])->assertOk();
        $this->assertTrue($touching->json('spaces.0.available'));

        $otherDay = $this->apiGet('/spaces', ['event_date' => '2026-12-21', 'start_time' => '16:00', 'end_time' => '22:00'])->assertOk();
        $this->assertTrue($otherDay->json('spaces.0.available'));
    }

    public function test_a_cancelled_event_does_not_hold_the_space(): void
    {
        $this->bookEvent($this->hallA, 'cancelled', '14:00:00', '20:00:00');

        $this->apiGet('/spaces', ['event_date' => '2026-12-20', 'start_time' => '16:00', 'end_time' => '22:00'])
            ->assertOk()
            ->assertJsonPath('spaces.0.available', true);
    }

    public function test_the_estimated_price_follows_the_pricing_type_of_each_space(): void
    {
        $response = $this->apiGet('/spaces', ['event_date' => '2026-12-20', 'start_time' => '16:00', 'end_time' => '19:30'])->assertOk();

        $this->assertEquals(8000, $response->json('spaces.0.estimated_price'));
        $this->assertEquals(1750, $response->json('spaces.1.estimated_price'));

        $perDay = Space::factory()->for($this->hotelA)->pricedBy(SpacePricingType::PerDay, 12000)->create(['name' => 'Zona de Jardín']);
        $this->assertEquals(12000, collect($this->apiGet('/spaces', ['event_date' => '2026-12-20', 'start_time' => '10:00', 'end_time' => '12:00'])->json('spaces'))->firstWhere('id', $perDay->id)['estimated_price']);
    }

    public function test_spaces_isolates_events_of_other_hotels(): void
    {
        $this->bookEvent($this->hallB, 'confirmed', '14:00:00', '20:00:00');
        $this->bookEvent($this->hallA, 'confirmed', '10:00:00', '12:00:00');

        $response = $this->apiGet('/spaces', ['event_date' => '2026-12-20', 'start_time' => '14:00', 'end_time' => '20:00'])->assertOk();

        $this->assertTrue($response->json('spaces.0.available'));
        $this->assertCount(2, $response->json('spaces'));
    }

    public function test_the_spaces_query_validates_the_date_and_time_slot(): void
    {
        $this->apiGet('/spaces', ['event_date' => '2026-12-20'])->assertUnprocessable()->assertJsonValidationErrors(['start_time', 'end_time']);
        $this->apiGet('/spaces', ['start_time' => '10:00', 'end_time' => '09:00', 'event_date' => '2026-12-20'])->assertUnprocessable()->assertJsonValidationErrors(['end_time']);
        $this->apiGet('/spaces', ['event_date' => '2026-12-03', 'start_time' => '10:00', 'end_time' => '12:00'])->assertUnprocessable()->assertJsonValidationErrors(['event_date']);
        $this->apiGet('/spaces', ['event_date' => '2026-12-20', 'start_time' => '25:00', 'end_time' => '12:00'])->assertUnprocessable()->assertJsonValidationErrors(['start_time']);
    }

    public function test_an_event_request_is_created_as_pending_with_the_total_calculated_by_the_server(): void
    {
        $this->apiPost('/space-bookings', $this->eventPayload([
            'total_amount' => 1,
            'status' => 'confirmed',
            'created_by' => $this->housekeeperA->id,
        ]))
            ->assertCreated()
            ->assertJsonPath('space_name', 'Salón Bugambilia')
            ->assertJsonPath('event_name', 'Boda Familia López')
            ->assertJsonPath('event_date', '2026-12-20')
            ->assertJsonPath('start_time', '14:00')
            ->assertJsonPath('end_time', '22:00')
            ->assertJsonPath('estimated_total', 8000)
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('status_label', 'Por aprobar')
            ->assertJsonPath('message', 'Tu solicitud de evento quedó registrada con estatus Por aprobar. El hotel revisará los detalles y se pondrá en contacto contigo para confirmar.');

        $booking = SpaceBooking::query()->firstOrFail();
        $this->assertSame($this->hotelA->id, $booking->hotel_id);
        $this->assertSame(SpaceBookingStatus::Pending, $booking->status);
        $this->assertSame('8000.00', $booking->total_amount);
        $this->assertSame($this->ownerA->id, $booking->created_by);
        $this->assertNotNull($booking->guest_id);
        $this->assertSame(60, $booking->guests_count);
        $this->assertStringContainsString('Con mariachi', (string) $booking->notes);
    }

    public function test_an_hourly_space_is_charged_by_the_hours_of_the_request(): void
    {
        $this->apiPost('/space-bookings', $this->eventPayload(['space_id' => $this->terraceA->id, 'guests_count' => 20, 'start_time' => '16:00', 'end_time' => '19:30']))
            ->assertCreated()
            ->assertJsonPath('estimated_total', 1750);
    }

    public function test_an_event_request_for_an_occupied_time_gets_a_generic_error(): void
    {
        $this->bookEvent($this->hallA, 'confirmed', '14:00:00', '20:00:00');

        $response = $this->apiPost('/space-bookings', $this->eventPayload(['start_time' => '16:00', 'end_time' => '22:00']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['start_time'])
            ->assertJsonPath('errors.start_time.0', 'El horario seleccionado no está disponible para este espacio.');

        foreach (['Evento Reservado Privado', 'Cliente Confidencial', '14:00', '20:00'] as $secret) {
            $this->assertStringNotContainsString($secret, $response->getContent());
        }

        $this->assertSame(1, SpaceBooking::query()->count());

        // Cancelled events and free hours do not block.
        $this->apiPost('/space-bookings', $this->eventPayload(['start_time' => '20:00', 'end_time' => '23:00']))->assertCreated();
    }

    public function test_an_event_request_cannot_overlap_a_request_made_a_moment_before(): void
    {
        $this->apiPost('/space-bookings', $this->eventPayload())->assertCreated();

        $this->apiPost('/space-bookings', $this->eventPayload(['event_name' => 'Otra boda', 'start_time' => '15:00', 'end_time' => '18:00']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['start_time']);

        $this->assertSame(1, SpaceBooking::query()->count());
    }

    public function test_an_event_request_cannot_use_a_space_of_another_hotel_or_an_inactive_one(): void
    {
        $this->apiPost('/space-bookings', $this->eventPayload(['space_id' => $this->hallB->id]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.space_id.0', 'No encontramos ese espacio.');

        $this->hallA->update(['is_active' => false]);

        $this->apiPost('/space-bookings', $this->eventPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['space_id']);

        $this->assertSame(0, SpaceBooking::query()->count());
    }

    public function test_an_event_request_cannot_exceed_the_capacity_of_the_space(): void
    {
        $this->apiPost('/space-bookings', $this->eventPayload(['guests_count' => 81]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.guests_count.0', 'Este espacio admite hasta 80 personas.');

        $this->assertSame(0, SpaceBooking::query()->count());
    }

    public function test_an_event_request_with_a_filled_honeypot_is_rejected_and_creates_nothing(): void
    {
        $this->apiPost('/space-bookings', $this->eventPayload(['website' => 'http://spam.example']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['website']);

        $this->apiPost('/space-bookings', $this->eventPayload(['company_website' => 'x']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['company_website']);

        $this->assertSame(0, SpaceBooking::query()->count());
        $this->assertSame(0, Guest::query()->count());
    }

    public function test_an_event_request_validates_its_fields(): void
    {
        $this->apiPost('/space-bookings', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['space_id', 'event_name', 'event_date', 'start_time', 'end_time', 'client_name', 'client_phone']);

        $this->resetRateLimits();

        $this->apiPost('/space-bookings', $this->eventPayload(['event_date' => '2026-12-03']))->assertUnprocessable()->assertJsonValidationErrors(['event_date']);
        $this->apiPost('/space-bookings', $this->eventPayload(['start_time' => '22:00', 'end_time' => '14:00']))->assertUnprocessable()->assertJsonValidationErrors(['end_time']);
        $this->apiPost('/space-bookings', $this->eventPayload(['client_email' => 'nope']))->assertUnprocessable()->assertJsonValidationErrors(['client_email']);
        $this->apiPost('/space-bookings', $this->eventPayload(['event_name' => str_repeat('a', 151)]))->assertUnprocessable()->assertJsonValidationErrors(['event_name']);
        $this->apiPost('/space-bookings', $this->eventPayload(['notes' => str_repeat('a', 501)]))->assertUnprocessable()->assertJsonValidationErrors(['notes']);

        $this->assertSame(0, SpaceBooking::query()->count());
    }

    // ----------------------------------------------------------------------------------------------------
    // Internal management of the key
    // ----------------------------------------------------------------------------------------------------

    public function test_an_owner_and_a_manager_can_generate_the_key_and_see_it_only_once(): void
    {
        foreach ([$this->ownerA, $this->managerA] as $user) {
            $response = $this->actingAs($user)
                ->postJson(route('app.settings.public-api.generate-key'))
                ->assertOk();

            $plainKey = $response->json('api_key');
            $this->assertStringStartsWith('htl_live_', $plainKey);
            $this->assertSame(49, strlen($plainKey));
            $this->assertSame(substr($plainKey, 0, 13), $response->json('api_key_prefix'));

            $hotel = $this->hotelA->fresh();
            $this->assertSame(hash('sha256', $plainKey), $hotel->public_api_key_hash);
            $this->assertSame($this->hotelA->id, $user->hotel_id);
            $this->assertNotSame($hotel->public_api_key_hash, $plainKey);
        }
    }

    public function test_generating_the_key_from_the_panel_flashes_it_once(): void
    {
        $this->actingAs($this->ownerA)
            ->from('/app/settings')
            ->post(route('app.settings.public-api.generate-key'))
            ->assertRedirect('/app/settings')
            ->assertSessionHas('public_api_key', fn (string $key): bool => hash('sha256', $key) === $this->hotelA->fresh()->public_api_key_hash)
            ->assertSessionHas('success');
    }

    public function test_rotating_the_key_makes_the_previous_one_stop_working(): void
    {
        $this->apiGet('/hotel')->assertOk();

        $newKey = $this->actingAs($this->ownerA)->postJson(route('app.settings.public-api.generate-key'))->json('api_key');
        $this->assertNotSame($this->keyA, $newKey);

        $this->apiGet('/hotel', key: $this->keyA)->assertUnauthorized();
        $this->apiGet('/hotel', key: $newKey)->assertOk()->assertJsonPath('name', 'Posada Los Arcos');
    }

    public function test_a_receptionist_and_housekeeping_cannot_manage_the_key(): void
    {
        foreach ([$this->receptionistA, $this->housekeeperA] as $user) {
            $this->actingAs($user)->postJson(route('app.settings.public-api.generate-key'))->assertForbidden();
            $this->actingAs($user)->patchJson(route('app.settings.public-api.update'), ['public_api_enabled' => false])->assertForbidden();
        }

        $this->assertSame(hash('sha256', $this->keyA), $this->hotelA->fresh()->public_api_key_hash);
        $this->assertTrue($this->hotelA->fresh()->public_api_enabled);
    }

    public function test_a_guest_of_the_panel_cannot_manage_the_key_without_signing_in(): void
    {
        $this->postJson(route('app.settings.public-api.generate-key'))->assertUnauthorized();
        $this->patchJson(route('app.settings.public-api.update'), ['public_api_enabled' => true])->assertUnauthorized();
    }

    public function test_an_owner_and_a_manager_can_turn_the_api_on_and_set_the_allowed_origins(): void
    {
        $this->hotelA->update(['public_api_enabled' => false]);

        $this->actingAs($this->managerA)
            ->patchJson(route('app.settings.public-api.update'), [
                'public_api_enabled' => true,
                'allowed_web_origins' => ['https://HotelPosada.com/', 'https://www.hotelposada.com', 'https://hotelposada.com'],
            ])
            ->assertOk()
            ->assertJsonPath('public_api_enabled', true)
            ->assertJsonPath('allowed_web_origins', ['https://hotelposada.com', 'https://www.hotelposada.com']);

        $hotel = $this->hotelA->fresh();
        $this->assertTrue($hotel->public_api_enabled);
        $this->assertSame(['https://hotelposada.com', 'https://www.hotelposada.com'], $hotel->allowed_web_origins);

        $this->actingAs($this->ownerA)
            ->patchJson(route('app.settings.public-api.update'), ['public_api_enabled' => false, 'allowed_web_origins' => []])
            ->assertOk();

        $this->assertFalse($this->hotelA->fresh()->public_api_enabled);
        $this->apiGet('/hotel')->assertUnauthorized();
    }

    public function test_the_api_cannot_be_turned_on_before_a_key_exists(): void
    {
        $hotel = Hotel::factory()->create();
        $owner = User::factory()->for($hotel)->role(UserRole::Owner)->create();

        $this->actingAs($owner)
            ->patchJson(route('app.settings.public-api.update'), ['public_api_enabled' => true])
            ->assertUnprocessable()
            ->assertJsonPath('errors.public_api_enabled.0', 'Primero genera tu llave de acceso para activar la integración.');

        $this->assertFalse($hotel->fresh()->public_api_enabled);
    }

    public function test_the_allowed_origins_must_be_plain_web_origins(): void
    {
        foreach (['https://hotelposada.com/reservar', 'hotelposada.com', 'ftp://hotelposada.com', 'javascript:alert(1)', 'https://'] as $origin) {
            $this->actingAs($this->ownerA)
                ->patchJson(route('app.settings.public-api.update'), ['allowed_web_origins' => [$origin]])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['allowed_web_origins.0']);
        }

        $this->actingAs($this->ownerA)
            ->patchJson(route('app.settings.public-api.update'), ['allowed_web_origins' => ['http://localhost:5173']])
            ->assertOk();
    }

    public function test_managing_the_key_only_affects_the_hotel_of_the_signed_in_user(): void
    {
        $keyBefore = $this->hotelB->fresh()->public_api_key_hash;

        $this->actingAs($this->ownerA)->postJson(route('app.settings.public-api.generate-key', ['hotel_id' => $this->hotelB->id]), ['hotel_id' => $this->hotelB->id])->assertOk();
        $this->actingAs($this->ownerA)->patchJson(route('app.settings.public-api.update'), ['public_api_enabled' => false, 'hotel_id' => $this->hotelB->id])->assertOk();

        $this->assertSame($keyBefore, $this->hotelB->fresh()->public_api_key_hash);
        $this->assertTrue($this->hotelB->fresh()->public_api_enabled);
        $this->apiGet('/hotel', key: $this->keyB)->assertOk()->assertJsonPath('name', 'Hotel Boutique Casa Bugambilia');
    }
}
