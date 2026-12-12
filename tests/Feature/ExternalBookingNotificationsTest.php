<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AiConversationChannel;
use App\Enums\BookingSource;
use App\Enums\ReservationSource;
use App\Enums\UserRole;
use App\Models\AiConversation;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Space;
use App\Models\SpaceBooking;
use App\Models\User;
use App\Services\Ai\AiToolContext;
use App\Services\Ai\AiTools;
use App\Services\PublicApi\HotelPublicApiKeyService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Bookings that arrive from the hotel's website (public API) or Telegram are saved with their origin and the panel
 * can ask for the new ones: only the hotel's own, only the ones that arrive by themselves, never the past.
 */
class ExternalBookingNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private const FEED = '/app/notifications/external-bookings';

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $owner;

    private User $manager;

    private User $receptionist;

    private User $housekeeper;

    private User $ownerB;

    private string $keyA;

    private string $keyB;

    private RoomType $roomTypeA;

    private RoomType $roomTypeB;

    private Room $roomA;

    private Room $roomB;

    private Space $hallA;

    private Space $hallB;

    protected function setUp(): void
    {
        parent::setUp();

        // Saturday 12/12/2026, 10:00 in Mexico City.
        $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);

        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create();
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->housekeeper = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();

        $this->keyA = $this->enableApi($this->hotelA);
        $this->keyB = $this->enableApi($this->hotelB);

        $this->roomTypeA = RoomType::factory()->for($this->hotelA)->create(['base_price' => 1000, 'max_guests' => 3]);
        $this->roomA = Room::factory()->for($this->hotelA)->create(['room_type_id' => $this->roomTypeA->id, 'name' => '101']);
        $this->roomTypeB = RoomType::factory()->for($this->hotelB)->create(['base_price' => 2000, 'max_guests' => 3]);
        $this->roomB = Room::factory()->for($this->hotelB)->create(['room_type_id' => $this->roomTypeB->id, 'name' => '201']);

        $this->hallA = Space::factory()->for($this->hotelA)->create(['name' => 'Salón Bugambilia', 'capacity' => 80, 'base_price' => 8000]);
        $this->hallB = Space::factory()->for($this->hotelB)->create(['name' => 'Jardín del Otro Hotel', 'capacity' => 80, 'base_price' => 9000]);
    }

    private function enableApi(Hotel $hotel): string
    {
        $key = app(HotelPublicApiKeyService::class)->rotate($hotel);
        $hotel->update(['public_api_enabled' => true]);

        return $key;
    }

    private function feed(User $user, ?string $since = null): TestResponse
    {
        return $this->actingAs($user->fresh())->getJson(self::FEED.($since === null ? '' : '?'.http_build_query(['since' => $since])));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function websiteReservation(string $key, RoomType $type, array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/public/reservations', [
            'room_type_id' => $type->id,
            'check_in' => '2026-12-20',
            'check_out' => '2026-12-22',
            'guests_count' => 2,
            'guest_name' => 'Ana Ramírez',
            'guest_phone' => '+52 444 123 4567',
            ...$overrides,
        ], ['X-Hotel-Api-Key' => $key]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function websiteEvent(string $key, Space $space, array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/public/space-bookings', [
            'space_id' => $space->id,
            'event_name' => 'Boda Familia López',
            'event_date' => '2026-12-28',
            'start_time' => '14:00',
            'end_time' => '22:00',
            'client_name' => 'Familia López',
            'client_phone' => '55 1234 5678',
            'guests_count' => 60,
            ...$overrides,
        ], ['X-Hotel-Api-Key' => $key]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function assistantReservation(AiConversation $conversation, Room $room, array $overrides = []): array
    {
        return app(AiTools::class)->execute($conversation, 'create_pending_reservation', json_encode([
            'room_id' => $room->id,
            'check_in_date' => '2026-12-18',
            'check_out_date' => '2026-12-20',
            'guest_first_name' => 'Lucía',
            'guest_last_name' => 'Mendoza',
            'guest_phone' => '55 9876 5432',
            'adults' => 2,
            'children' => 0,
            ...$overrides,
        ]), new AiToolContext);
    }

    private function conversation(Hotel $hotel, AiConversationChannel $channel): AiConversation
    {
        return AiConversation::factory()->for($hotel)->create(['channel' => $channel]);
    }

    /**
     * The point the browser starts listening from, as the panel gets it on load.
     */
    private function startingPoint(User $user): string
    {
        return (string) $this->feed($user)->assertOk()->json('server_time');
    }

    // ----------------------------------------------------------------------------------------------------
    // Origin of each booking
    // ----------------------------------------------------------------------------------------------------

    public function test_a_booking_saved_by_the_panel_has_the_panel_origin_by_default(): void
    {
        $this->assertSame(BookingSource::Panel, Reservation::factory()->for($this->hotelA)->create()->fresh()->origin);
        $this->assertSame(BookingSource::Panel, SpaceBooking::factory()->for($this->hotelA)->create()->fresh()->origin);
    }

    public function test_the_website_requests_are_saved_with_the_public_api_origin_and_show_in_the_feed(): void
    {
        $cursor = $this->startingPoint($this->receptionist);

        $this->travel(5)->seconds();
        $reservationId = $this->websiteReservation($this->keyA, $this->roomTypeA)->assertCreated()->json('code');
        $this->travel(1)->seconds();
        $this->websiteEvent($this->keyA, $this->hallA)->assertCreated();

        $reservation = Reservation::query()->firstOrFail();
        $event = SpaceBooking::query()->firstOrFail();

        $this->assertSame(BookingSource::PublicApi, $reservation->origin);
        $this->assertSame(BookingSource::PublicApi, $event->origin);
        // The commercial channel of the reservation keeps its own meaning.
        $this->assertSame(ReservationSource::Direct, $reservation->source);

        $this->travel(5)->seconds();
        $response = $this->feed($this->receptionist, $cursor)->assertOk()->assertJsonCount(2, 'items');

        $this->assertSame($reservationId, 'RES-0001');
        $response->assertJsonPath('items.0', [
            'type' => 'reservation',
            'id' => $reservation->id,
            'source' => 'public_api',
            'source_label' => 'sitio web',
            'title' => 'RES-0001 · Ana Ramírez',
            'date_summary' => '20/12/2026 al 22/12/2026',
            'url' => '/app/reservations',
        ]);
        $response->assertJsonPath('items.1', [
            'type' => 'space_booking',
            'id' => $event->id,
            'source' => 'public_api',
            'source_label' => 'sitio web',
            'title' => 'Boda Familia López · Salón Bugambilia',
            'date_summary' => '28/12/2026, 14:00–22:00',
            'url' => '/app/space-bookings',
        ]);
    }

    public function test_a_reservation_made_by_the_assistant_on_telegram_has_the_telegram_origin_and_shows_in_the_feed(): void
    {
        $cursor = $this->startingPoint($this->owner);

        $this->travel(5)->seconds();
        $result = $this->assistantReservation($this->conversation($this->hotelA, AiConversationChannel::Telegram), $this->roomA);

        $this->assertTrue($result['ok']);
        $this->assertSame(BookingSource::Telegram, Reservation::query()->firstOrFail()->origin);

        $this->travel(5)->seconds();
        $this->feed($this->owner, $cursor)
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.source', 'telegram')
            ->assertJsonPath('items.0.source_label', 'Telegram')
            ->assertJsonPath('items.0.type', 'reservation')
            ->assertJsonPath('items.0.title', 'RES-0001 · Lucía Mendoza')
            ->assertJsonPath('items.0.date_summary', '18/12/2026 al 20/12/2026');
    }

    public function test_reservations_made_by_the_team_with_the_assistant_in_the_panel_are_not_external(): void
    {
        $cursor = $this->startingPoint($this->owner);

        $this->travel(5)->seconds();
        $result = $this->assistantReservation($this->conversation($this->hotelA, AiConversationChannel::Simulator), $this->roomA);

        $this->assertTrue($result['ok']);
        $this->assertSame(BookingSource::Panel, Reservation::query()->firstOrFail()->origin);

        $this->travel(5)->seconds();
        $this->feed($this->owner, $cursor)->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_a_reservation_made_manually_in_the_panel_is_not_in_the_feed(): void
    {
        $guest = Guest::factory()->for($this->hotelA)->create();
        $cursor = $this->startingPoint($this->owner);

        $this->travel(5)->seconds();
        $this->actingAs($this->owner->fresh())->post(route('app.reservations.store'), [
            'room_id' => $this->roomA->id,
            'guest_id' => $guest->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'adults' => 2,
            'children' => 0,
            'nightly_rate' => null,
            'paid_amount' => null,
            'source' => ReservationSource::Phone->value,
            'notes' => null,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->owner->fresh())->post(route('app.space-bookings.store'), [
            'space_id' => $this->hallA->id,
            'client_name' => 'Familia López',
            'client_phone' => '55 1234 5678',
            'event_name' => 'Boda Familia López',
            'event_date' => '2026-12-28',
            'start_time' => '14:00',
            'end_time' => '22:00',
            'guests_count' => 60,
            'total_amount' => 8000,
        ])->assertSessionHasNoErrors();

        $this->assertSame(BookingSource::Panel, Reservation::query()->firstOrFail()->origin);
        $this->assertSame(BookingSource::Panel, SpaceBooking::query()->firstOrFail()->origin);

        $this->travel(5)->seconds();
        $this->feed($this->owner, $cursor)->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_an_origin_sent_by_the_client_is_never_used(): void
    {
        $this->websiteReservation($this->keyA, $this->roomTypeA, ['origin' => 'panel'])->assertCreated();
        $this->websiteEvent($this->keyA, $this->hallA, ['origin' => 'panel'])->assertCreated();

        $this->assertSame(BookingSource::PublicApi, Reservation::query()->firstOrFail()->origin);
        $this->assertSame(BookingSource::PublicApi, SpaceBooking::query()->firstOrFail()->origin);

        $guest = Guest::factory()->for($this->hotelA)->create();
        $this->actingAs($this->owner->fresh())->post(route('app.reservations.store'), [
            'room_id' => $this->roomA->id, 'guest_id' => $guest->id, 'check_in_date' => '2026-12-25', 'check_out_date' => '2026-12-27',
            'adults' => 1, 'children' => 0, 'source' => ReservationSource::Direct->value, 'origin' => 'telegram',
        ])->assertSessionHasNoErrors();

        $this->assertSame(BookingSource::Panel, Reservation::query()->latest('id')->firstOrFail()->origin);
    }

    // ----------------------------------------------------------------------------------------------------
    // The feed
    // ----------------------------------------------------------------------------------------------------

    public function test_without_since_the_feed_only_sets_the_starting_point_and_never_returns_the_past(): void
    {
        $this->websiteReservation($this->keyA, $this->roomTypeA)->assertCreated();
        $this->websiteEvent($this->keyA, $this->hallA)->assertCreated();

        $response = $this->feed($this->receptionist)->assertOk()->assertExactJson([
            'server_time' => CarbonImmutable::now()->startOfSecond()->subSecond()->utc()->format('Y-m-d\TH:i:s\Z'),
            'items' => [],
        ]);

        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $response->json('server_time'));
    }

    public function test_the_starting_point_is_the_server_clock_not_the_one_of_the_browser(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-12 15:30:45.600000', 'UTC'));

        $this->feed($this->owner)->assertJsonPath('server_time', '2026-12-12T15:30:44Z');
    }

    public function test_a_booking_made_in_the_same_second_as_the_starting_point_is_not_lost(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-12 15:30:45.200000', 'UTC'));
        $cursor = $this->startingPoint($this->owner);

        // Saved as 15:30:45 (times have no fractions), a moment after the starting point was taken.
        $this->travelTo(CarbonImmutable::parse('2026-12-12 15:30:45.700000', 'UTC'));
        $this->websiteReservation($this->keyA, $this->roomTypeA)->assertCreated();

        $this->travel(4)->seconds();
        $this->feed($this->owner, $cursor)->assertOk()->assertJsonCount(1, 'items');
    }

    public function test_only_bookings_created_after_since_are_returned_and_the_next_start_moves_forward(): void
    {
        $first = Reservation::factory()->for($this->hotelA)->create(['origin' => BookingSource::PublicApi, 'created_at' => '2026-12-12 15:00:00']);
        $second = Reservation::factory()->for($this->hotelA)->create(['origin' => BookingSource::PublicApi, 'created_at' => '2026-12-12 15:00:30']);

        $this->travelTo(CarbonImmutable::parse('2026-12-12 15:01:00', 'UTC'));

        $this->feed($this->owner, '2026-12-12T15:00:00Z')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $second->id)
            ->assertJsonPath('server_time', '2026-12-12T15:00:59Z');

        $this->feed($this->owner, '2026-12-12T14:59:59Z')->assertJsonCount(2, 'items');
        $this->feed($this->owner, '2026-12-12T15:00:30Z')->assertJsonCount(0, 'items');
        $this->assertNotSame($first->id, $second->id);
    }

    public function test_since_is_understood_with_any_iso_8601_offset(): void
    {
        Reservation::factory()->for($this->hotelA)->create(['origin' => BookingSource::Telegram, 'created_at' => '2026-12-12 15:00:30']);
        $this->travelTo(CarbonImmutable::parse('2026-12-12 15:05:00', 'UTC'));

        // 08:59:59 in Mexico City (UTC-6) is 14:59:59 UTC.
        $this->feed($this->owner, '2026-12-12T08:59:59-06:00')->assertJsonCount(1, 'items');
        $this->feed($this->owner, '2026-12-12T09:01:00-06:00')->assertJsonCount(0, 'items');
    }

    public function test_the_feed_answers_with_at_most_ten_and_continues_after_the_last_one(): void
    {
        foreach (range(0, 11) as $second) {
            Reservation::factory()->for($this->hotelA)->create([
                'origin' => BookingSource::PublicApi,
                'created_at' => CarbonImmutable::parse('2026-12-12 15:00:00', 'UTC')->addSeconds($second * 2),
            ]);
        }
        $this->travelTo(CarbonImmutable::parse('2026-12-12 15:10:00', 'UTC'));

        $first = $this->feed($this->owner, '2026-12-12T14:59:00Z')->assertOk()->assertJsonCount(10, 'items');
        // Oldest first; the next start is the last one delivered, so the rest comes in the next check.
        $this->assertSame('2026-12-12T15:00:18Z', $first->json('server_time'));

        $second = $this->feed($this->owner, $first->json('server_time'))->assertOk()->assertJsonCount(2, 'items');
        $this->assertSame('2026-12-12T15:09:59Z', $second->json('server_time'));
        $this->assertEmpty(array_intersect(array_column($first->json('items'), 'id'), array_column($second->json('items'), 'id')));
    }

    public function test_reservations_and_events_come_together_oldest_first(): void
    {
        $event = SpaceBooking::factory()->for($this->hotelA)->create(['space_id' => $this->hallA->id, 'origin' => BookingSource::PublicApi, 'created_at' => '2026-12-12 15:00:10']);
        $reservation = Reservation::factory()->for($this->hotelA)->create(['origin' => BookingSource::Telegram, 'created_at' => '2026-12-12 15:00:20']);
        $this->travelTo(CarbonImmutable::parse('2026-12-12 15:05:00', 'UTC'));

        $items = $this->feed($this->owner, '2026-12-12T15:00:00Z')->assertOk()->json('items');

        $this->assertSame(['space_booking', 'reservation'], array_column($items, 'type'));
        $this->assertSame([$event->id, $reservation->id], array_column($items, 'id'));
    }

    public function test_the_feed_only_gives_what_a_notice_needs(): void
    {
        $guest = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Ana', 'last_name' => 'Ramírez', 'phone' => '55 5555 0000', 'email' => 'ana.privada@correo.mx']);
        Reservation::factory()->for($this->hotelA)->create(['guest_id' => $guest->id, 'room_id' => $this->roomA->id, 'origin' => BookingSource::PublicApi, 'notes' => 'nota privada', 'created_at' => '2026-12-12 15:00:10']);
        SpaceBooking::factory()->for($this->hotelA)->create(['space_id' => $this->hallA->id, 'origin' => BookingSource::PublicApi, 'client_phone' => '55 7777 1111', 'client_email' => 'cliente.privado@correo.mx', 'created_at' => '2026-12-12 15:00:11']);
        $this->travelTo(CarbonImmutable::parse('2026-12-12 15:05:00', 'UTC'));

        $response = $this->feed($this->owner, '2026-12-12T15:00:00Z')->assertOk();

        foreach ($response->json('items') as $item) {
            $this->assertSame(['date_summary', 'id', 'source', 'source_label', 'title', 'type', 'url'], collect($item)->keys()->sort()->values()->all());
        }

        foreach (['5555', 'ana.privada', 'nota privada', '7777', 'cliente.privado', 'created_at', 'hotel_id'] as $secret) {
            $this->assertStringNotContainsString($secret, $response->getContent());
        }
    }

    public function test_the_since_parameter_must_be_a_date(): void
    {
        $this->feed($this->owner, 'ayer por la tarde')->assertUnprocessable()->assertJsonValidationErrors('since');
    }

    // ----------------------------------------------------------------------------------------------------
    // Hotels and roles
    // ----------------------------------------------------------------------------------------------------

    public function test_the_external_bookings_of_another_hotel_never_show_up(): void
    {
        $cursorA = $this->startingPoint($this->owner);
        $cursorB = $this->startingPoint($this->ownerB);

        $this->travel(5)->seconds();
        $this->websiteReservation($this->keyB, $this->roomTypeB, ['guest_name' => 'Cliente del Hotel B'])->assertCreated();
        $this->websiteEvent($this->keyB, $this->hallB, ['event_name' => 'Evento del Hotel B'])->assertCreated();
        $this->assistantReservation($this->conversation($this->hotelB, AiConversationChannel::Telegram), $this->roomB);

        $this->travel(5)->seconds();
        $forA = $this->feed($this->owner, $cursorA)->assertOk()->assertJsonCount(0, 'items');
        $this->assertStringNotContainsString('Hotel B', $forA->getContent());

        $forB = $this->feed($this->ownerB, $cursorB)->assertOk()->assertJsonCount(3, 'items');
        $this->assertStringNotContainsString('Posada Los Arcos', $forB->getContent());

        // A hotel id in the question changes nothing.
        $this->actingAs($this->owner->fresh())->getJson(self::FEED.'?'.http_build_query(['since' => $cursorA, 'hotel_id' => $this->hotelB->id]))
            ->assertOk()
            ->assertJsonCount(0, 'items');
    }

    public function test_each_hotel_gets_only_its_own_bookings_at_the_same_time(): void
    {
        $cursorA = $this->startingPoint($this->owner);
        $cursorB = $this->startingPoint($this->ownerB);

        $this->travel(5)->seconds();
        $this->websiteReservation($this->keyA, $this->roomTypeA, ['guest_name' => 'Clienta Uno'])->assertCreated();
        $this->websiteReservation($this->keyB, $this->roomTypeB, ['guest_name' => 'Cliente Dos'])->assertCreated();

        $this->travel(5)->seconds();
        $this->assertSame('RES-0001 · Clienta Uno', $this->feed($this->owner, $cursorA)->json('items.0.title'));
        $this->assertSame('RES-0001 · Cliente Dos', $this->feed($this->ownerB, $cursorB)->json('items.0.title'));
    }

    public function test_owners_managers_and_receptionists_can_ask_and_housekeeping_cannot(): void
    {
        foreach ([$this->owner, $this->manager, $this->receptionist] as $user) {
            $this->feed($user)->assertOk();
            $this->feed($user, '2026-12-12T09:00:00Z')->assertOk();
        }

        $this->feed($this->housekeeper)->assertForbidden();
        $this->feed($this->housekeeper, '2026-12-12T09:00:00Z')->assertForbidden();
    }

    public function test_a_visitor_who_is_not_signed_in_cannot_ask(): void
    {
        $this->getJson(self::FEED)->assertUnauthorized();
        $this->get(self::FEED)->assertRedirect(route('login'));
    }

    public function test_the_origin_has_names_for_people(): void
    {
        $this->assertSame('Panel interno', BookingSource::Panel->label());
        $this->assertSame('Sitio web', BookingSource::PublicApi->label());
        $this->assertSame('Telegram', BookingSource::Telegram->label());
        $this->assertSame('sitio web', BookingSource::PublicApi->inlineLabel());
        $this->assertSame([BookingSource::PublicApi, BookingSource::Telegram], BookingSource::external());
    }
}
