<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AiConversationChannel;
use App\Enums\AiConversationStatus;
use App\Enums\AiMessageRole;
use App\Enums\HotelReportType;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\SpaceBookingStatus;
use App\Enums\SpacePricingType;
use App\Enums\SupplyCategory;
use App\Enums\SupplyStatus;
use App\Enums\UserRole;
use App\Mail\HotelReportMail;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Space;
use App\Models\SpaceBooking;
use App\Models\SpaceBookingPayment;
use App\Models\Supply;
use App\Models\User;
use App\Services\Ai\AiGuidedTours;
use App\Services\Ai\AiNavigation;
use App\Services\Ai\AiReceptionistService;
use App\Services\Ai\AiToolContext;
use App\Services\Ai\AiTools;
use App\Services\Ai\PortalGuideService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AiReceptionistTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://openrouter.ai/api/v1/chat/completions';

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $owner;

    private User $manager;

    private User $receptionist;

    private User $housekeeper;

    private User $ownerB;

    private RoomType $standard;

    private RoomType $suite;

    private Room $room101;

    private Room $room102;

    private Room $room201;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00:00', 'America/Mexico_City'));

        config([
            'services.openrouter.api_key' => 'test-key',
            'services.openrouter.model' => 'google/gemini-2.5-flash',
            'services.openrouter.base_url' => 'https://openrouter.ai/api/v1',
        ]);

        $this->hotelA = Hotel::factory()->create([
            'name' => 'Posada Los Arcos',
            'city' => 'Real de Catorce',
            'state' => 'San Luis Potosí',
            'address' => 'Calle Constitución 24, Centro',
            'whatsapp' => '+52 488 123 4567',
            'check_in_time' => '15:00',
            'check_out_time' => '12:00',
            'cancellation_policy' => 'Cancelación gratuita hasta 3 días antes.',
            'house_rules' => 'No se permite fumar dentro de las habitaciones.',
            'ai_instructions' => 'Aceptamos mascotas pequeñas con costo de $200 MXN.',
        ]);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);

        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create();
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->housekeeper = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();

        $this->standard = RoomType::factory()->for($this->hotelA)->create([
            'name' => 'Habitación Estándar', 'base_price' => 950, 'max_guests' => 2, 'description' => 'Cómoda y luminosa.',
        ]);
        $this->suite = RoomType::factory()->for($this->hotelA)->create([
            'name' => 'Suite Los Arcos', 'base_price' => 1650, 'max_guests' => 4,
        ]);
        RoomType::factory()->for($this->hotelA)->create(['name' => 'Tipo Retirado', 'is_active' => false]);
        RoomType::factory()->for($this->hotelB)->create(['name' => 'Master Suite Bugambilia']);

        $this->room101 = $this->room($this->standard, '101');
        $this->room102 = $this->room($this->standard, '102');
        $this->room201 = $this->room($this->suite, '201');
    }

    private function room(RoomType $type, string $name): Room
    {
        return Room::factory()->for($type->hotel)->create(['room_type_id' => $type->id, 'name' => $name]);
    }

    private function conversation(?Hotel $hotel = null, AiConversationStatus $status = AiConversationStatus::Active, AiConversationChannel $channel = AiConversationChannel::Simulator): AiConversation
    {
        return AiConversation::factory()->for($hotel ?? $this->hotelA)->create(['status' => $status, 'channel' => $channel]);
    }

    /**
     * @return array<string, mixed>
     */
    private function textReply(string $content): array
    {
        return ['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]]];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function toolReply(string $name, array $arguments, string $id = 'call_1'): array
    {
        return ['choices' => [['message' => [
            'role' => 'assistant',
            'content' => null,
            'tool_calls' => [['id' => $id, 'type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode($arguments)]]],
        ]]]];
    }

    /**
     * @param  list<array<string, mixed>>  $responses
     */
    private function fakeReplies(array $responses): void
    {
        $sequence = Http::sequence();

        foreach ($responses as $response) {
            $sequence->push($response);
        }

        Http::fake(['openrouter.ai/*' => $sequence]);
    }

    private function sendMessage(User $user, AiConversation $conversation, string $message = 'Hola'): TestResponse
    {
        return $this->actingAs($user)->post(route('app.ai-receptionist.messages.store', $conversation), ['message' => $message]);
    }

    /**
     * @return array<string, mixed>
     */
    private function reservationArguments(Room $room, array $overrides = []): array
    {
        return [
            'room_id' => $room->id,
            'check_in_date' => '2026-12-05',
            'check_out_date' => '2026-12-07',
            'guest_first_name' => 'Lucía',
            'guest_last_name' => 'Ramírez',
            'guest_phone' => '55 1234 5678',
            'adults' => 2,
            'children' => 0,
            ...$overrides,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function runTool(AiConversation $conversation, string $tool, array $arguments): array
    {
        return app(AiTools::class)->execute($conversation, $tool, json_encode($arguments));
    }

    // Chat basics

    public function test_a_receptionist_can_start_a_test_conversation(): void
    {
        $this->actingAs($this->receptionist)
            ->post(route('app.ai-receptionist.conversations.store'))
            ->assertRedirect();

        $conversation = AiConversation::query()->firstOrFail();

        $this->assertSame($this->hotelA->id, $conversation->hotel_id);
        $this->assertSame(AiConversationChannel::Simulator, $conversation->channel);
        $this->assertSame(AiConversationStatus::Active, $conversation->status);
    }

    public function test_the_ai_reply_is_stored_and_shown_in_the_chat(): void
    {
        $this->fakeReplies([$this->textReply('¡Hola! Bienvenido a Posada Los Arcos. ¿Para qué fechas te gustaría hospedarte?')]);
        $conversation = $this->conversation();

        $this->sendMessage($this->receptionist, $conversation, 'Hola, ¿tienen lugar?')
            ->assertRedirect(route('app.ai-receptionist.index', ['conversation' => $conversation->id]))
            ->assertSessionHasNoErrors();

        $messages = AiMessage::query()->where('ai_conversation_id', $conversation->id)->orderBy('id')->get();

        $this->assertCount(2, $messages);
        $this->assertSame(AiMessageRole::User, $messages[0]->role);
        $this->assertSame('Hola, ¿tienen lugar?', $messages[0]->content);
        $this->assertSame(AiMessageRole::Assistant, $messages[1]->role);
        $this->assertSame($this->hotelA->id, $messages[1]->hotel_id);
        $this->assertNotNull($conversation->fresh()->last_message_at);

        $this->actingAs($this->receptionist)
            ->get(route('app.ai-receptionist.index', ['conversation' => $conversation->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/AiReceptionist/Index')
                ->where('selected.id', $conversation->id)
                ->where('timeline.0.role', 'user')
                ->where('timeline.1.role', 'assistant')
                ->where('timeline.1.content', '¡Hola! Bienvenido a Posada Los Arcos. ¿Para qué fechas te gustaría hospedarte?'));
    }

    public function test_the_request_to_openrouter_carries_the_internal_assistant_prompt_and_its_tools(): void
    {
        $this->fakeReplies([$this->textReply('Hola')]);

        $this->sendMessage($this->owner, $this->conversation(), 'Hola');

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();
            $system = $data['messages'][0];

            $this->assertSame(self::ENDPOINT, $request->url());
            $this->assertSame('Bearer test-key', $request->header('Authorization')[0]);
            $this->assertSame('Hotelito', $request->header('X-Title')[0]);
            $this->assertSame('google/gemini-2.5-flash', $data['model']);
            $this->assertSame('system', $system['role']);
            $this->assertSame('user', $data['messages'][1]['role']);
            $this->assertSame(
                ['check_availability', 'create_pending_reservation', 'get_rooms_status', 'search_guests', 'check_supplies', 'get_today_summary', 'navigate_to_section', 'send_report_email', 'get_portal_help', 'start_guided_tour', 'list_space_bookings', 'check_space_availability'],
                array_column(array_column($data['tools'], 'function'), 'name'),
            );

            foreach ([
                'Asistente Operativo interno de Hotelito',
                'Estás ayudando a '.$this->owner->name.' (Dueño) en «Posada Los Arcos»',
                'Real de Catorce', 'San Luis Potosí', 'Calle Constitución 24', '+52 488 123 4567',
                '28/11/2026', '2026-11-28', '15:00', '12:00', 'Cancelación gratuita hasta 3 días antes.',
                'No se permite fumar', 'Aceptamos mascotas pequeñas con costo de $200 MXN.',
                'Habitación Estándar', 'hasta 2 personas', '950.00 MXN', 'Suite Los Arcos', '1,650.00 MXN',
                'DD/MM/AAAA', 'Nunca inventes disponibilidad, estados de habitaciones, datos de huéspedes ni existencias de insumos',
                'confirma con el usuario', 'ya dio todos esos datos de forma explícita',
            ] as $expected) {
                $this->assertStringContainsString($expected, $system['content']);
            }

            // The internal assistant does not talk to tourists and cannot hand the chat to a person.
            $this->assertStringNotContainsString('recepcionista virtual', $system['content']);
            $this->assertStringNotContainsString('handoff_to_human', $system['content']);

            // Inactive room types and other hotels' catalog never reach the prompt.
            $this->assertStringNotContainsString('Tipo Retirado', $system['content']);
            $this->assertStringNotContainsString('Casa Bugambilia', $system['content']);

            return true;
        });
    }

    public function test_the_prompt_names_the_role_of_each_team_member(): void
    {
        $this->fakeReplies([$this->textReply('Hola')]);

        $this->sendMessage($this->receptionist, $this->conversation(), 'Hola');

        Http::assertSent(fn (Request $request): bool => str_contains(
            $request->data()['messages'][0]['content'],
            'Estás ayudando a '.$this->receptionist->name.' (Recepcionista) en «Posada Los Arcos»',
        ));
    }

    public function test_whatsapp_chats_keep_the_guest_receptionist_prompt_and_tools(): void
    {
        $this->fakeReplies([$this->textReply('¡Hola! ¿Para qué fechas?')]);

        app(AiReceptionistService::class)->reply($this->conversation(channel: AiConversationChannel::Whatsapp), 'Hola, ¿tienen lugar?');

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();
            $system = $data['messages'][0]['content'];

            $this->assertSame(
                ['check_availability', 'create_pending_reservation', 'check_space_availability', 'handoff_to_human'],
                array_column(array_column($data['tools'], 'function'), 'name'),
            );
            $this->assertStringContainsString('recepcionista virtual de «Posada Los Arcos»', $system);
            $this->assertStringContainsString('Habitación Estándar', $system);
            $this->assertStringNotContainsString('Asistente Operativo interno', $system);

            return true;
        });
    }

    public function test_the_message_is_required_and_has_a_maximum_length(): void
    {
        Http::fake();
        $conversation = $this->conversation();

        $this->sendMessage($this->owner, $conversation, '   ')->assertSessionHasErrors(['message' => 'Escribe un mensaje para el asistente.']);
        $this->sendMessage($this->owner, $conversation, str_repeat('a', 1001))->assertSessionHasErrors(['message' => 'El mensaje es muy largo, usa máximo 1,000 caracteres.']);

        Http::assertNothingSent();
        $this->assertSame(0, AiMessage::query()->count());
    }

    public function test_the_chat_hides_the_raw_tool_data(): void
    {
        $this->fakeReplies([
            $this->toolReply('check_availability', ['check_in_date' => '2026-12-05', 'check_out_date' => '2026-12-07', 'guests_count' => 2]),
            $this->textReply('Tengo dos opciones.'),
        ]);
        $conversation = $this->conversation();

        $this->sendMessage($this->owner, $conversation);

        $this->actingAs($this->owner)
            ->get(route('app.ai-receptionist.index', ['conversation' => $conversation->id]))
            ->assertInertia(function (Assert $page): void {
                $timeline = $page->toArray()['props']['timeline'];
                $json = json_encode($timeline, JSON_THROW_ON_ERROR);

                $this->assertSame(['message', 'action', 'message'], array_column($timeline, 'type'));

                foreach (['room_id', 'tool_call_id', 'tool_calls', 'arguments', 'check_in_date'] as $leak) {
                    $this->assertStringNotContainsString($leak, $json);
                }
            });
    }

    // Function calling

    public function test_check_availability_runs_against_the_real_rooms_of_the_hotel(): void
    {
        $guest = Guest::factory()->for($this->hotelA)->create();
        Reservation::factory()->for($this->hotelA)->state(['nightly_rate' => 950])->between('2026-12-04', '2026-12-06')
            ->create(['room_id' => $this->room101->id, 'guest_id' => $guest->id]);
        Room::factory()->for($this->hotelB)->create(['name' => 'B-901']);

        $this->fakeReplies([
            $this->toolReply('check_availability', ['check_in_date' => '2026-12-05', 'check_out_date' => '2026-12-07', 'guests_count' => 2]),
            $this->textReply('Tengo la 102 y la suite.'),
        ]);
        $conversation = $this->conversation();

        $this->sendMessage($this->receptionist, $conversation, 'Del 5 al 7 de diciembre, somos 2')->assertSessionHasNoErrors();

        $toolMessage = AiMessage::query()->where('role', AiMessageRole::Tool)->firstOrFail();
        $result = json_decode($toolMessage->content, true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('check_availability', $toolMessage->tool_name);
        $this->assertSame('call_1', $toolMessage->tool_call_id);
        $this->assertTrue($result['ok']);
        $this->assertSame('05/12/2026', $result['check_in_date']);
        $this->assertSame(2, $result['nights']);
        $this->assertSame('MXN', $result['currency']);

        // Room 101 is taken on those dates and the other hotel's room never shows up.
        $names = array_column($result['options'], 'room_name');
        $this->assertContains('102', $names);
        $this->assertContains('201', $names);
        $this->assertNotContains('101', $names);
        $this->assertNotContains('B-901', $names);

        $suite = collect($result['options'])->firstWhere('room_name', '201');
        $this->assertSame($this->room201->id, $suite['room_id']);
        $this->assertSame('Suite Los Arcos', $suite['room_type']);
        $this->assertSame(4, $suite['max_guests']);
        $this->assertEquals(3300, $suite['total']);
        $this->assertSame('$3,300.00 MXN', $suite['total_formatted']);

        // The model gets the tool result back and its answer is the final reply.
        $this->assertCount(2, Http::recorded());
        Http::assertSent(function (Request $request): bool {
            $messages = $request->data()['messages'];
            $last = end($messages);

            return $last['role'] === 'tool'
                && $last['tool_call_id'] === 'call_1'
                && $messages[count($messages) - 2]['tool_calls'][0]['function']['name'] === 'check_availability';
        });

        $final = AiMessage::query()->latest('id')->firstOrFail();
        $this->assertSame('Tengo la 102 y la suite.', $final->content);
    }

    public function test_check_availability_filters_by_capacity(): void
    {
        $conversation = $this->conversation();

        $result = $this->runTool($conversation, 'check_availability', ['check_in_date' => '2026-12-05', 'check_out_date' => '2026-12-07', 'guests_count' => 3]);

        $this->assertSame(['201'], array_column($result['options'], 'room_name'));

        $none = $this->runTool($conversation, 'check_availability', ['check_in_date' => '2026-12-05', 'check_out_date' => '2026-12-07', 'guests_count' => 9]);

        $this->assertTrue($none['ok']);
        $this->assertSame([], $none['options']);
        $this->assertStringContainsString('No hay habitaciones disponibles', $none['message']);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidAvailabilityArguments(): array
    {
        return [
            'date in the past' => [['check_in_date' => '2026-11-27', 'check_out_date' => '2026-11-29', 'guests_count' => 2], 'no puede ser anterior a hoy (28/11/2026)'],
            'check-out before check-in' => [['check_in_date' => '2026-12-07', 'check_out_date' => '2026-12-05', 'guests_count' => 2], 'La fecha de salida debe ser posterior'],
            'wrong date format' => [['check_in_date' => '05/12/2026', 'check_out_date' => '2026-12-07', 'guests_count' => 2], 'formato AAAA-MM-DD'],
            'missing guests' => [['check_in_date' => '2026-12-05', 'check_out_date' => '2026-12-07'], 'Falta el dato'],
            'very long stay' => [['check_in_date' => '2026-12-05', 'check_out_date' => '2027-03-05', 'guests_count' => 2], 'más de 60 noches'],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('invalidAvailabilityArguments')]
    public function test_check_availability_rejects_invalid_arguments_with_a_message_for_the_model(array $arguments, string $expected): void
    {
        $result = $this->runTool($this->conversation(), 'check_availability', $arguments);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString($expected, $result['error']);
    }

    public function test_today_is_the_hotels_today_not_the_servers(): void
    {
        // 21:00 on Nov 28 in Mexico City is already Nov 29 in UTC.
        $this->travelTo(CarbonImmutable::parse('2026-11-29 03:00:00', 'UTC'));

        $result = $this->runTool($this->conversation(), 'check_availability', ['check_in_date' => '2026-11-28', 'check_out_date' => '2026-11-29', 'guests_count' => 2]);

        $this->assertTrue($result['ok']);
    }

    public function test_create_pending_reservation_creates_a_real_guest_and_pending_reservation(): void
    {
        $this->fakeReplies([
            $this->toolReply('create_pending_reservation', $this->reservationArguments($this->room102, ['notes' => 'Llegamos tarde.'])),
            $this->textReply('¡Listo! Tu reserva quedó pendiente.'),
        ]);
        $conversation = $this->conversation();

        $this->sendMessage($this->receptionist, $conversation, 'Sí, confirmo')->assertSessionHasNoErrors();

        $guest = Guest::query()->where('hotel_id', $this->hotelA->id)->where('first_name', 'Lucía')->firstOrFail();
        $reservation = Reservation::query()->where('guest_id', $guest->id)->firstOrFail();

        $this->assertSame('Ramírez', $guest->last_name);
        $this->assertSame('55 1234 5678', $guest->phone);
        $this->assertSame($this->hotelA->id, $guest->hotel_id);

        $this->assertSame($this->hotelA->id, $reservation->hotel_id);
        $this->assertSame($this->room102->id, $reservation->room_id);
        $this->assertSame(ReservationStatus::Pending, $reservation->status);
        $this->assertSame(ReservationSource::Direct, $reservation->source);
        $this->assertSame('2026-12-05', $reservation->check_in_date->toDateString());
        $this->assertSame(2, $reservation->nights);
        $this->assertSame('1900.00', $reservation->total_amount);
        $this->assertSame('0.00', $reservation->paid_amount);
        $this->assertStringContainsString('Llegamos tarde.', $reservation->notes);
        $this->assertStringContainsString('Creada por el Asistente IA.', $reservation->notes);

        $result = json_decode(AiMessage::query()->where('role', AiMessageRole::Tool)->firstOrFail()->content, true, flags: JSON_THROW_ON_ERROR);

        $this->assertTrue($result['ok']);
        $this->assertSame($reservation->code, $result['reservation_code']);
        $this->assertMatchesRegularExpression('/^RES-\d{4}$/', $result['reservation_code']);
        $this->assertSame('$1,900.00 MXN', $result['total_formatted']);
        $this->assertSame('$1,900.00 MXN', $result['balance_formatted']);
        $this->assertSame('Pendiente', $result['status']);

        // The guest who booked is not the person talking to the team's assistant.
        $this->assertNull($conversation->fresh()->guest_name);

        $this->actingAs($this->receptionist)
            ->get(route('app.ai-receptionist.index', ['conversation' => $conversation->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('timeline.1.type', 'action')
                ->where('timeline.1.label', 'Creó reserva '.$reservation->code));
    }

    public function test_reservations_from_whatsapp_use_the_whatsapp_source(): void
    {
        $conversation = $this->conversation(channel: AiConversationChannel::Whatsapp);

        $this->runTool($conversation, 'create_pending_reservation', $this->reservationArguments($this->room102));

        $reservation = Reservation::query()->where('room_id', $this->room102->id)->firstOrFail();

        $this->assertSame(ReservationSource::Whatsapp, $reservation->source);
        $this->assertStringContainsString('recepcionista IA (WhatsApp)', $reservation->notes);
        $this->assertSame('Lucía Ramírez', $conversation->fresh()->guest_name);
    }

    public function test_an_existing_guest_is_reused_by_phone_number(): void
    {
        $existing = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Lucía', 'last_name' => 'Ramírez', 'phone' => '55-1234-5678']);
        $otherHotel = Guest::factory()->for($this->hotelB)->create(['phone' => '5512345678']);

        $result = $this->runTool($this->conversation(), 'create_pending_reservation', $this->reservationArguments($this->room102, [
            'guest_first_name' => 'Lucy',
            'guest_phone' => '(55) 1234 5678',
        ]));

        $this->assertTrue($result['ok']);
        $this->assertSame(1, Guest::query()->where('hotel_id', $this->hotelA->id)->where('phone', 'like', '%1234%')->count());
        $this->assertSame($existing->id, Reservation::query()->firstOrFail()->guest_id);
        $this->assertNotSame($otherHotel->id, Reservation::query()->firstOrFail()->guest_id);
    }

    // Reservations by the AI do not duplicate guests

    /**
     * @return array<string, array{string, string}>
     */
    public static function samePhoneInOtherFormats(): array
    {
        return [
            'country code with spaces' => ['444-123-4567', '+52 444 123 4567'],
            'country code and mobile 1' => ['444-123-4567', '5214441234567'],
            'parentheses' => ['444-123-4567', '(444) 123 4567'],
            'saved with country code' => ['+52 444 123 4567', '444.123.4567'],
            'saved without separators' => ['4441234567', '+52-444-123-45-67'],
        ];
    }

    #[DataProvider('samePhoneInOtherFormats')]
    public function test_a_guest_saved_with_the_same_phone_in_another_format_is_reused(string $saved, string $incoming): void
    {
        $existing = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Lucía', 'last_name' => 'Ramírez', 'phone' => $saved, 'email' => 'lucia@example.com']);
        $guestsBefore = Guest::query()->count();

        $result = $this->runTool($this->conversation(), 'create_pending_reservation', $this->reservationArguments($this->room102, ['guest_phone' => $incoming]));

        $this->assertTrue($result['ok']);
        $this->assertSame($guestsBefore, Guest::query()->count());
        $this->assertSame($existing->id, Reservation::query()->firstOrFail()->guest_id);
        $this->assertSame($saved, $existing->fresh()->phone);
    }

    public function test_a_guest_with_the_same_email_is_reused_and_the_missing_phone_is_filled(): void
    {
        $existing = Guest::factory()->for($this->hotelA)->create(['first_name' => 'María', 'last_name' => 'Soto', 'phone' => null, 'email' => 'Maria.Soto@Example.com']);
        $guestsBefore = Guest::query()->count();

        $result = $this->runTool($this->conversation(), 'create_pending_reservation', $this->reservationArguments($this->room102, [
            'guest_first_name' => 'Mary',
            'guest_last_name' => 'Soto',
            'guest_phone' => '55 9876 5432',
            'guest_email' => '  maria.soto@example.COM ',
        ]));

        $this->assertTrue($result['ok']);
        $this->assertSame($guestsBefore, Guest::query()->count());
        $this->assertSame($existing->id, Reservation::query()->firstOrFail()->guest_id);

        $existing->refresh();
        $this->assertSame('55 9876 5432', $existing->phone);
        // Nothing that was already saved is overwritten, not even the name or the way the email was written.
        $this->assertSame('Maria.Soto@Example.com', $existing->email);
        $this->assertSame('María', $existing->first_name);
    }

    public function test_the_phone_is_looked_up_before_the_email(): void
    {
        $byPhone = Guest::factory()->for($this->hotelA)->create(['phone' => '444 123 4567', 'email' => 'uno@example.com']);
        Guest::factory()->for($this->hotelA)->create(['phone' => '55 0000 1111', 'email' => 'dos@example.com']);

        $this->runTool($this->conversation(), 'create_pending_reservation', $this->reservationArguments($this->room102, [
            'guest_phone' => '+52 444 123 4567',
            'guest_email' => 'dos@example.com',
        ]));

        $this->assertSame($byPhone->id, Reservation::query()->firstOrFail()->guest_id);
        // The email of the booking was not the one saved for this guest, so it stays as it was.
        $this->assertSame('uno@example.com', $byPhone->fresh()->email);
    }

    public function test_a_guest_found_by_phone_gets_its_missing_email_without_losing_the_saved_data(): void
    {
        $existing = Guest::factory()->for($this->hotelA)->create(['phone' => '444 123 4567', 'email' => null]);

        $this->runTool($this->conversation(), 'create_pending_reservation', $this->reservationArguments($this->room102, [
            'guest_phone' => '4441234567',
            'guest_email' => 'Nueva@Example.com',
        ]));

        $this->assertSame('Nueva@Example.com', $existing->fresh()->email);
        $this->assertSame('444 123 4567', $existing->fresh()->phone);
    }

    public function test_two_people_with_the_same_name_but_other_contact_data_are_not_mixed(): void
    {
        $existing = Guest::factory()->for($this->hotelA)->create([
            'first_name' => 'Lucía', 'last_name' => 'Ramírez', 'phone' => '444 123 4567', 'email' => 'lucia.uno@example.com',
        ]);

        $this->runTool($this->conversation(), 'create_pending_reservation', $this->reservationArguments($this->room102, [
            'guest_first_name' => 'Lucía',
            'guest_last_name' => 'Ramírez',
            'guest_phone' => '55 8888 7777',
            'guest_email' => 'lucia.dos@example.com',
        ]));

        $reservation = Reservation::query()->firstOrFail();
        $this->assertNotSame($existing->id, $reservation->guest_id);
        $this->assertSame(2, Guest::query()->where('hotel_id', $this->hotelA->id)->where('last_name', 'Ramírez')->count());
        $this->assertSame('55 8888 7777', $reservation->guest->phone);
        $this->assertSame('lucia.dos@example.com', $reservation->guest->email);
        $this->assertSame('444 123 4567', $existing->fresh()->phone);
    }

    public function test_a_phone_with_fewer_than_ten_digits_never_matches_a_guest(): void
    {
        $existing = Guest::factory()->for($this->hotelA)->create(['phone' => '123-4567', 'email' => null]);

        $this->runTool($this->conversation(), 'create_pending_reservation', $this->reservationArguments($this->room102, ['guest_phone' => '123 4567']));

        $this->assertNotSame($existing->id, Reservation::query()->firstOrFail()->guest_id);
        $this->assertSame(2, Guest::query()->where('phone', 'like', '%4567%')->count());
    }

    public function test_a_guest_of_another_hotel_is_never_reused_nor_changed(): void
    {
        $hotelAGuest = Guest::factory()->for($this->hotelA)->create(['phone' => '4441234567', 'email' => null]);
        $roomB = $this->room(RoomType::factory()->for($this->hotelB)->create(['max_guests' => 4]), 'B1');
        $conversationB = $this->conversation($this->hotelB);

        $result = $this->runTool($conversationB, 'create_pending_reservation', $this->reservationArguments($roomB, [
            'guest_phone' => '+52 444 123 4567',
            'guest_email' => 'huesped@example.com',
        ]));

        $this->assertTrue($result['ok'], json_encode($result));
        $reservation = Reservation::query()->firstOrFail();
        $this->assertNotSame($hotelAGuest->id, $reservation->guest_id);
        $this->assertSame($this->hotelB->id, $reservation->hotel_id);
        $this->assertSame($this->hotelB->id, $reservation->guest->hotel_id);

        // The guest of hotel A is untouched, and the one of hotel B is new.
        $this->assertNull($hotelAGuest->fresh()->email);
        $this->assertSame('4441234567', $hotelAGuest->fresh()->phone);
        $this->assertSame(1, Guest::query()->where('hotel_id', $this->hotelA->id)->count());
        $this->assertSame(1, Guest::query()->where('hotel_id', $this->hotelB->id)->count());
    }

    public function test_the_email_is_not_matched_across_hotels_either(): void
    {
        $hotelAGuest = Guest::factory()->for($this->hotelA)->create(['phone' => null, 'email' => 'huesped@example.com']);
        $roomB = $this->room(RoomType::factory()->for($this->hotelB)->create(['max_guests' => 4]), 'B1');

        $this->runTool($this->conversation($this->hotelB), 'create_pending_reservation', $this->reservationArguments($roomB, [
            'guest_phone' => '55 1111 2222',
            'guest_email' => 'HUESPED@example.com',
        ]));

        $this->assertNotSame($hotelAGuest->id, Reservation::query()->firstOrFail()->guest_id);
        $this->assertNull($hotelAGuest->fresh()->phone);
    }

    public function test_an_invalid_email_is_rejected_without_creating_anything(): void
    {
        $result = $this->runTool($this->conversation(), 'create_pending_reservation', $this->reservationArguments($this->room102, ['guest_email' => 'no-es-un-correo']));

        $this->assertFalse($result['ok']);
        $this->assertSame(0, Reservation::query()->count());
        $this->assertSame(0, Guest::query()->count());
    }

    public function test_the_email_is_optional_and_blank_values_are_ignored(): void
    {
        $this->runTool($this->conversation(), 'create_pending_reservation', $this->reservationArguments($this->room102, ['guest_email' => '']));

        $guest = Reservation::query()->firstOrFail()->guest;
        $this->assertNull($guest->email);
        $this->assertSame('55 1234 5678', $guest->phone);
    }

    /**
     * @return array<string, array{?string, ?string}>
     */
    public static function phoneNormalization(): array
    {
        return [
            'country code' => ['+52 444 123 4567', '4441234567'],
            'mobile prefix' => ['5214441234567', '4441234567'],
            'dashes' => ['444-123-4567', '4441234567'],
            'parentheses and dots' => ['(444) 123.45.67', '4441234567'],
            'nine digits' => ['123 456 789', null],
            'empty' => ['', null],
            'null' => [null, null],
        ];
    }

    #[DataProvider('phoneNormalization')]
    public function test_phone_numbers_are_normalized_by_their_last_ten_digits(?string $phone, ?string $expected): void
    {
        $this->assertSame($expected, Guest::normalizedPhone($phone));
    }

    public function test_a_room_that_is_already_booked_cannot_be_reserved_again(): void
    {
        $conversation = $this->conversation();

        $first = $this->runTool($conversation, 'create_pending_reservation', $this->reservationArguments($this->room102));
        $second = $this->runTool($conversation, 'create_pending_reservation', $this->reservationArguments($this->room102, [
            'guest_first_name' => 'Pedro', 'guest_last_name' => 'Gómez', 'guest_phone' => '33 9999 0000',
        ]));

        $this->assertTrue($first['ok']);
        $this->assertFalse($second['ok']);
        $this->assertSame('La habitación ya está reservada en las fechas seleccionadas.', $second['error']);
        $this->assertSame(1, Reservation::query()->where('room_id', $this->room102->id)->count());
        $this->assertDatabaseMissing('guests', ['first_name' => 'Pedro']);
    }

    public function test_the_model_cannot_reserve_a_room_of_another_hotel(): void
    {
        $roomOfB = Room::factory()->for($this->hotelB)->create(['name' => '301']);
        $conversation = $this->conversation();

        // Signed in as hotel A, and also without any session user.
        $this->actingAs($this->receptionist);
        $withSession = $this->runTool($conversation, 'create_pending_reservation', $this->reservationArguments($roomOfB));

        $this->app['auth']->forgetGuards();
        $withoutSession = $this->runTool($conversation, 'create_pending_reservation', $this->reservationArguments($roomOfB));

        foreach ([$withSession, $withoutSession] as $result) {
            $this->assertFalse($result['ok']);
            $this->assertStringContainsString('No encontramos esa habitación', $result['error']);
        }

        $this->assertSame(0, Reservation::query()->withoutGlobalScopes()->where('room_id', $roomOfB->id)->count());
        $this->assertSame(0, Guest::query()->withoutGlobalScopes()->where('first_name', 'Lucía')->count());
    }

    public function test_the_tools_work_without_a_signed_in_user(): void
    {
        $conversation = $this->conversation();

        $result = $this->runTool($conversation, 'create_pending_reservation', $this->reservationArguments($this->room102));

        $this->assertTrue($result['ok']);
        $this->assertSame($this->hotelA->id, Guest::query()->withoutGlobalScopes()->where('first_name', 'Lucía')->firstOrFail()->hotel_id);
        $this->assertSame($this->hotelA->id, Reservation::query()->withoutGlobalScopes()->where('room_id', $this->room102->id)->firstOrFail()->hotel_id);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidReservationArguments(): array
    {
        return [
            'more people than the room admits' => [['adults' => 2, 'children' => 1], 'admite máximo 2 personas'],
            'missing phone' => [['guest_phone' => null], 'Falta el dato'],
            'invalid phone' => [['guest_phone' => 'llámame'], 'El teléfono solo puede llevar números'],
            'no adults' => [['adults' => 0], 'menor al permitido'],
            'date in the past' => [['check_in_date' => '2026-11-20', 'check_out_date' => '2026-11-22'], 'no puede ser anterior a hoy'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidReservationArguments')]
    public function test_create_pending_reservation_rejects_invalid_data_without_creating_anything(array $overrides, string $expected): void
    {
        $result = $this->runTool($this->conversation(), 'create_pending_reservation', $this->reservationArguments($this->room102, $overrides));

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString($expected, $result['error']);
        $this->assertSame(0, Reservation::query()->count());
        $this->assertSame(0, Guest::query()->count());
    }

    public function test_handoff_to_human_marks_the_conversation_as_handed_off(): void
    {
        $this->fakeReplies([
            $this->toolReply('handoff_to_human', ['reason' => 'Quiere cancelar una reserva existente.']),
            $this->textReply('Ya avisé a recepción, en un momento te atienden.'),
        ]);
        $conversation = $this->conversation(channel: AiConversationChannel::Whatsapp);

        app(AiReceptionistService::class)->reply($conversation, 'Quiero hablar con alguien');

        $this->assertSame(AiConversationStatus::HandedOff, $conversation->fresh()->status);

        $this->actingAs($this->receptionist)
            ->get(route('app.ai-receptionist.index', ['conversation' => $conversation->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('selected.status', 'handed_off')
                ->where('selected.status_label', 'Transferida a humano')
                ->where('selected.accepts_messages', false)
                ->where('timeline.1.label', 'Transferido a recepción'));
    }

    #[DataProvider('inactiveStatuses')]
    public function test_messages_to_a_handed_off_or_closed_conversation_are_rejected_with_a_422(AiConversationStatus $status): void
    {
        Http::fake();
        $conversation = $this->conversation(status: $status);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.messages.store', $conversation), ['message' => 'Hola'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message' => 'Esta conversación ya no está activa, así que no se pueden enviar más mensajes. Inicia una nueva consulta.']);

        Http::assertNothingSent();
        $this->assertSame(0, AiMessage::query()->count());
    }

    /**
     * @return array<string, array{AiConversationStatus}>
     */
    public static function inactiveStatuses(): array
    {
        return [
            'handed off' => [AiConversationStatus::HandedOff],
            'closed' => [AiConversationStatus::Closed],
        ];
    }

    public function test_the_tool_loop_is_limited_to_four_rounds_and_the_last_call_has_no_tools(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response($this->toolReply('check_availability', ['check_in_date' => '2026-12-05', 'check_out_date' => '2026-12-07', 'guests_count' => 2]))]);
        $conversation = $this->conversation();

        $this->sendMessage($this->owner, $conversation)->assertSessionHasNoErrors();

        $requests = Http::recorded();

        $this->assertCount(4, $requests);
        $this->assertArrayHasKey('tools', $requests[2][0]->data());
        $this->assertArrayNotHasKey('tools', $requests[3][0]->data());

        $messages = AiMessage::query()->orderBy('id')->get();

        // user, 3 x (assistant + tool), final answer.
        $this->assertCount(8, $messages);
        $this->assertSame(AiMessageRole::Assistant, $messages->last()->role);
        $this->assertNotEmpty($messages->last()->content);
    }

    // Failures

    public function test_without_an_api_key_nothing_is_sent_or_stored(): void
    {
        config(['services.openrouter.api_key' => null]);
        Http::fake();
        $conversation = $this->conversation();

        $this->sendMessage($this->owner, $conversation)
            ->assertRedirect()
            ->assertSessionHas('error', 'Falta configurar la llave de OpenRouter (OPENROUTER_API_KEY) para que la inteligencia artificial pueda responder.');

        Http::assertNothingSent();
        $this->assertSame(0, AiMessage::query()->count());
    }

    public function test_when_openrouter_fails_the_guest_message_is_dropped_so_it_can_be_sent_again(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(['error' => ['message' => 'Rate limited']], 429)]);
        $conversation = $this->conversation();

        $this->sendMessage($this->owner, $conversation)
            ->assertSessionHas('error', 'La inteligencia artificial no pudo responder en este momento (error 429). Inténtalo de nuevo en unos minutos.');

        $this->assertSame(0, AiMessage::query()->count());
        $this->assertSame(AiConversationStatus::Active, $conversation->fresh()->status);
    }

    public function test_a_network_failure_is_reported_in_spanish(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->sendMessage($this->owner, $this->conversation())
            ->assertSessionHas('error', 'No pudimos comunicarnos con la inteligencia artificial. Revisa tu conexión e inténtalo de nuevo en un momento.');

        $this->assertSame(0, AiMessage::query()->count());
    }

    public function test_a_failure_after_a_tool_ran_keeps_what_already_happened(): void
    {
        Http::fake(['openrouter.ai/*' => Http::sequence()
            ->push($this->toolReply('create_pending_reservation', $this->reservationArguments($this->room102)))
            ->push(['error' => ['message' => 'Server error']], 500)]);
        $conversation = $this->conversation();

        $this->sendMessage($this->owner, $conversation)->assertSessionHas('error');

        $this->assertSame(1, Reservation::query()->count());
        $this->assertSame([AiMessageRole::User, AiMessageRole::Assistant, AiMessageRole::Tool], AiMessage::query()->orderBy('id')->get()->pluck('role')->all());
    }

    // Instructions

    public function test_only_the_owner_can_update_the_ai_instructions(): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.ai-receptionist.instructions.update'), ['ai_instructions' => 'El desayuno es de 8:00 a 10:30.'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Guardamos las instrucciones para el Asistente IA.');

        $this->assertSame('El desayuno es de 8:00 a 10:30.', $this->hotelA->fresh()->ai_instructions);
        $this->assertNull($this->hotelB->fresh()->ai_instructions);

        foreach ([$this->manager, $this->receptionist, $this->housekeeper] as $user) {
            $this->actingAs($user)
                ->put(route('app.ai-receptionist.instructions.update'), ['ai_instructions' => 'Hackeado'])
                ->assertForbidden();
        }

        $this->assertSame('El desayuno es de 8:00 a 10:30.', $this->hotelA->fresh()->ai_instructions);
    }

    public function test_the_instructions_can_be_cleared_and_have_a_maximum_length(): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.ai-receptionist.instructions.update'), ['ai_instructions' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($this->hotelA->fresh()->ai_instructions);

        $this->actingAs($this->owner)
            ->put(route('app.ai-receptionist.instructions.update'), ['ai_instructions' => str_repeat('a', 3001)])
            ->assertSessionHasErrors(['ai_instructions' => 'Las instrucciones son muy largas, usa máximo 3,000 caracteres.']);
    }

    // The page

    public function test_the_page_shows_the_configuration_state_and_the_instructions(): void
    {
        $this->actingAs($this->manager)
            ->get(route('app.ai-receptionist.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/AiReceptionist/Index')
                ->where('isConfigured', true)
                ->where('aiInstructions', 'Aceptamos mascotas pequeñas con costo de $200 MXN.')
                ->where('selected', null)
                ->where('timeline', [])
                ->where('auth.can.manage_settings', false));

        config(['services.openrouter.api_key' => null]);

        $this->actingAs($this->owner)
            ->get(route('app.ai-receptionist.index'))
            ->assertInertia(fn (Assert $page) => $page->where('isConfigured', false)->where('auth.can.manage_settings', true));
    }

    public function test_the_latest_conversation_is_selected_by_default_and_closing_it_updates_the_status(): void
    {
        $older = $this->conversation();
        $older->forceFill(['last_message_at' => now()->subDay()])->save();
        $latest = $this->conversation();

        $this->actingAs($this->receptionist)
            ->get(route('app.ai-receptionist.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('conversations', 2)
                ->where('conversations.0.id', $latest->id)
                ->where('selected.id', $latest->id));

        $this->actingAs($this->receptionist)
            ->patch(route('app.ai-receptionist.conversations.close', $latest))
            ->assertRedirect();

        $this->assertSame(AiConversationStatus::Closed, $latest->fresh()->status);
        $this->assertSame(AiConversationStatus::Active, $older->fresh()->status);
    }

    // Access

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $conversation = $this->conversation();

        $this->get(route('app.ai-receptionist.index'))->assertRedirect(route('login'));
        $this->post(route('app.ai-receptionist.messages.store', $conversation), ['message' => 'Hola'])->assertRedirect(route('login'));
    }

    public function test_housekeeping_staff_get_a_403_in_the_whole_module(): void
    {
        Http::fake();
        $conversation = $this->conversation();

        $this->actingAs($this->housekeeper);

        $this->get(route('app.ai-receptionist.index'))->assertForbidden();
        $this->post(route('app.ai-receptionist.conversations.store'))->assertForbidden();
        $this->post(route('app.ai-receptionist.messages.store', $conversation), ['message' => 'Hola'])->assertForbidden();
        $this->patch(route('app.ai-receptionist.conversations.close', $conversation))->assertForbidden();
        $this->put(route('app.ai-receptionist.instructions.update'), ['ai_instructions' => 'x'])->assertForbidden();

        Http::assertNothingSent();
        $this->assertSame(AiConversationStatus::Active, $conversation->fresh()->status);
    }

    // Tenant isolation

    public function test_a_hotel_does_not_see_the_conversations_of_another_hotel(): void
    {
        $conversationA = $this->conversation();
        $conversationB = $this->conversation($this->hotelB);
        AiMessage::factory()->for($this->hotelB)->create(['ai_conversation_id' => $conversationB->id, 'content' => 'Mensaje secreto de B']);

        $this->actingAs($this->ownerB)
            ->get(route('app.ai-receptionist.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('conversations', 1)
                ->where('conversations.0.id', $conversationB->id)
                ->where('timeline.0.content', 'Mensaje secreto de B'));

        // Asking for the other hotel's conversation id falls back to the user's own conversation.
        $this->actingAs($this->ownerB)
            ->get(route('app.ai-receptionist.index', ['conversation' => $conversationA->id]))
            ->assertInertia(fn (Assert $page) => $page->where('selected.id', $conversationB->id));
    }

    public function test_a_hotel_cannot_message_or_close_the_conversation_of_another_hotel(): void
    {
        Http::fake();
        $conversationA = $this->conversation();

        $this->actingAs($this->ownerB)
            ->post(route('app.ai-receptionist.messages.store', $conversationA), ['message' => 'Hola'])
            ->assertNotFound();

        $this->actingAs($this->ownerB)
            ->patch(route('app.ai-receptionist.conversations.close', $conversationA))
            ->assertNotFound();

        Http::assertNothingSent();
        $this->assertSame(0, AiMessage::query()->withoutGlobalScopes()->count());
        $this->assertSame(AiConversationStatus::Active, $conversationA->fresh()->status);
    }

    // Internal assistant: dashboard

    /**
     * @return array<string, array{UserRole}>
     */
    public static function frontDeskRoles(): array
    {
        return [
            'owner' => [UserRole::Owner],
            'manager' => [UserRole::Manager],
            'receptionist' => [UserRole::Receptionist],
        ];
    }

    #[DataProvider('frontDeskRoles')]
    public function test_the_widget_delivers_the_configuration_and_the_active_conversation(UserRole $role): void
    {
        $user = User::factory()->for($this->hotelA)->role($role)->create();
        $conversation = $this->conversation();
        $conversation->addMessage(AiMessageRole::User, ['content' => '¿Qué habitaciones están libres hoy?']);
        $conversation->addMessage(AiMessageRole::Assistant, [
            'content' => null,
            'tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'get_rooms_status', 'arguments' => '{"filter":"all"}']]],
        ]);
        $conversation->addMessage(AiMessageRole::Tool, [
            'content' => json_encode(['ok' => true, 'rooms' => [['room_id' => 77]]]),
            'tool_call_id' => 'call_1',
            'tool_name' => 'get_rooms_status',
        ]);
        $conversation->addMessage(AiMessageRole::Assistant, ['content' => 'Hoy están libres la 102 y la 201.']);

        $response = $this->actingAs($user)
            ->getJson(route('app.ai-receptionist.widget.show'))
            ->assertOk()
            ->assertJsonPath('is_configured', true)
            ->assertJsonPath('error', null)
            ->assertJsonPath('conversation.id', $conversation->id)
            ->assertJsonPath('conversation.panel_can_send', true)
            ->assertJsonPath('conversation.timeline.0.role', 'user')
            ->assertJsonPath('conversation.timeline.0.content', '¿Qué habitaciones están libres hoy?')
            ->assertJsonPath('conversation.timeline.1.type', 'action')
            ->assertJsonPath('conversation.timeline.1.label', 'Consultó habitaciones')
            ->assertJsonPath('conversation.timeline.2.content', 'Hoy están libres la 102 y la 201.')
            ->assertJsonCount(3, 'conversation.timeline');

        // The chat shows a chip for the action, never the raw data of the tool.
        foreach (['room_id', 'tool_call_id', 'tool_calls', 'arguments'] as $leak) {
            $this->assertStringNotContainsString($leak, $response->getContent());
        }
    }

    public function test_the_widget_has_no_conversation_until_the_first_question(): void
    {
        $this->actingAs($this->receptionist)
            ->getJson(route('app.ai-receptionist.widget.show'))
            ->assertOk()
            ->assertExactJson(['is_configured' => true, 'conversation' => null, 'error' => null]);

        config(['services.openrouter.api_key' => null]);

        $this->actingAs($this->receptionist)
            ->getJson(route('app.ai-receptionist.widget.show'))
            ->assertJsonPath('is_configured', false)
            ->assertJsonPath('conversation', null);
    }

    public function test_the_widget_shows_the_latest_active_assistant_conversation_of_the_hotel_only(): void
    {
        $older = $this->conversation();
        $older->forceFill(['last_message_at' => now()->subDay()])->save();
        $this->conversation(status: AiConversationStatus::Closed);
        $this->conversation(channel: AiConversationChannel::Whatsapp)->forceFill(['last_message_at' => now()->addHour()])->save();
        $conversationB = $this->conversation($this->hotelB);
        $conversationB->addMessage(AiMessageRole::User, ['content' => 'Mensaje secreto de B']);
        $latest = $this->conversation();

        $this->actingAs($this->receptionist)
            ->getJson(route('app.ai-receptionist.widget.show'))
            ->assertJsonPath('conversation.id', $latest->id);

        $this->actingAs($this->ownerB)
            ->getJson(route('app.ai-receptionist.widget.show'))
            ->assertJsonPath('conversation.id', $conversationB->id)
            ->assertJsonPath('conversation.timeline.0.content', 'Mensaje secreto de B');
    }

    public function test_the_dashboard_no_longer_carries_the_assistant(): void
    {
        $this->actingAs($this->receptionist)
            ->get(route('app.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('App/Dashboard')->missing('ai_assistant'));
    }

    // Internal assistant: the floating widget

    public function test_the_first_message_from_the_widget_starts_the_conversation_and_answers_in_json(): void
    {
        $this->fakeReplies([$this->textReply('Hoy están libres la 102 y la 201.'), $this->textReply('Con gusto.')]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => '¿Qué habitaciones están libres hoy?'])
            ->assertOk()
            ->assertJsonPath('error', null)
            ->assertJsonPath('is_configured', true)
            ->assertJsonPath('conversation.timeline.0.role', 'user')
            ->assertJsonPath('conversation.timeline.0.content', '¿Qué habitaciones están libres hoy?')
            ->assertJsonPath('conversation.timeline.1.role', 'assistant')
            ->assertJsonPath('conversation.timeline.1.content', 'Hoy están libres la 102 y la 201.')
            ->assertJsonCount(2, 'conversation.timeline');

        $conversation = AiConversation::query()->firstOrFail();

        $this->assertSame($this->hotelA->id, $conversation->hotel_id);
        $this->assertSame(AiConversationChannel::Simulator, $conversation->channel);
        $this->assertSame(AiConversationStatus::Active, $conversation->status);
        $this->assertSame(['user', 'assistant'], AiMessage::query()->orderBy('id')->get()->map(fn (AiMessage $message): string => $message->role->value)->all());

        // The next message continues the same conversation, with or without its id.
        $this->actingAs($this->manager)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Gracias'])
            ->assertOk()
            ->assertJsonPath('conversation.id', $conversation->id);

        $this->assertSame(1, AiConversation::query()->count());
        $this->assertSame(4, AiMessage::query()->where('ai_conversation_id', $conversation->id)->count());
    }

    public function test_a_message_can_name_the_conversation_it_continues(): void
    {
        $this->fakeReplies([$this->textReply('Aquí sigo.')]);
        $conversation = $this->conversation();
        $this->conversation()->forceFill(['last_message_at' => now()->addMinute()])->save();

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Hola', 'conversation_id' => $conversation->id])
            ->assertOk()
            ->assertJsonPath('conversation.id', $conversation->id);

        $this->assertSame(2, $conversation->messages()->count());
    }

    public function test_the_widget_message_tells_the_model_who_is_asking(): void
    {
        $this->fakeReplies([$this->textReply('Hola')]);

        $this->actingAs($this->manager)->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Hola']);

        Http::assertSent(fn (Request $request): bool => str_contains(
            $request->data()['messages'][0]['content'],
            'Estás ayudando a '.$this->manager->name.' (Encargado) en «Posada Los Arcos»',
        ));
    }

    public function test_a_widget_message_without_the_api_key_creates_nothing_and_returns_the_error(): void
    {
        Http::fake();
        config(['services.openrouter.api_key' => null]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Hola'])
            ->assertOk()
            ->assertJsonPath('error', 'Falta configurar la llave de OpenRouter (OPENROUTER_API_KEY) para que la inteligencia artificial pueda responder.')
            ->assertJsonPath('is_configured', false)
            ->assertJsonPath('conversation', null);

        Http::assertNothingSent();
        $this->assertSame(0, AiConversation::query()->count());
        $this->assertSame(0, AiMessage::query()->count());
    }

    public function test_when_openrouter_fails_the_new_conversation_and_the_message_are_dropped(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(['error' => 'boom'], 500)]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Hola'])
            ->assertOk()
            ->assertJsonPath('error', 'La inteligencia artificial no pudo responder en este momento (error 500). Inténtalo de nuevo en unos minutos.')
            ->assertJsonPath('conversation', null);

        $this->assertSame(0, AiConversation::query()->count());
        $this->assertSame(0, AiMessage::query()->count());
    }

    public function test_when_openrouter_fails_an_existing_conversation_is_kept_with_the_error(): void
    {
        $conversation = $this->conversation();
        $conversation->addMessage(AiMessageRole::User, ['content' => 'Antes']);
        $conversation->addMessage(AiMessageRole::Assistant, ['content' => 'Respuesta de antes']);
        Http::fake(['openrouter.ai/*' => Http::response(['error' => 'boom'], 500)]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Hola'])
            ->assertOk()
            ->assertJsonPath('error', 'La inteligencia artificial no pudo responder en este momento (error 500). Inténtalo de nuevo en unos minutos.')
            ->assertJsonPath('conversation.id', $conversation->id)
            ->assertJsonCount(2, 'conversation.timeline');

        $this->assertSame(2, $conversation->messages()->count());
    }

    public function test_the_widget_message_is_validated(): void
    {
        Http::fake();

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Escribe un mensaje para el asistente.']);

        $this->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => str_repeat('a', 1001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'El mensaje es muy largo, usa máximo 1,000 caracteres.']);

        $this->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Hola', 'conversation_id' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('conversation_id');

        Http::assertNothingSent();
        $this->assertSame(0, AiConversation::query()->count());
    }

    /**
     * @return array<string, array{AiConversationStatus, AiConversationChannel}>
     */
    public static function conversationsTheWidgetCannotWriteTo(): array
    {
        return [
            'closed' => [AiConversationStatus::Closed, AiConversationChannel::Simulator],
            'handed off' => [AiConversationStatus::HandedOff, AiConversationChannel::Simulator],
            'a guest on WhatsApp' => [AiConversationStatus::Active, AiConversationChannel::Whatsapp],
        ];
    }

    #[DataProvider('conversationsTheWidgetCannotWriteTo')]
    public function test_the_widget_cannot_write_to_a_conversation_that_is_not_an_open_assistant_chat(AiConversationStatus $status, AiConversationChannel $channel): void
    {
        Http::fake();
        $conversation = $this->conversation(status: $status, channel: $channel);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Hola', 'conversation_id' => $conversation->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Esta conversación ya no está activa, así que no se pueden enviar más mensajes. Inicia una nueva consulta.']);

        Http::assertNothingSent();
        $this->assertSame(0, AiMessage::query()->count());
    }

    public function test_a_new_consultation_from_the_widget_closes_the_active_ones_of_the_hotel_only(): void
    {
        $active = $this->conversation();
        $whatsapp = $this->conversation(channel: AiConversationChannel::Whatsapp);
        $ofOtherHotel = $this->conversation($this->hotelB);

        $response = $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.conversations.store'))
            ->assertCreated()
            ->assertJsonPath('is_configured', true)
            ->assertJsonPath('conversation.status', 'active')
            ->assertJsonPath('conversation.panel_can_send', true)
            ->assertJsonPath('conversation.timeline', []);

        $this->assertNotSame($active->id, $response->json('conversation.id'));
        $this->assertSame(AiConversationStatus::Closed, $active->fresh()->status);
        $this->assertSame(AiConversationStatus::Active, $whatsapp->fresh()->status);
        $this->assertSame(AiConversationStatus::Active, $ofOtherHotel->fresh()->status);
        $this->assertSame($this->hotelA->id, AiConversation::query()->findOrFail($response->json('conversation.id'))->hotel_id);

        // The new one is what the widget loads next.
        $this->getJson(route('app.ai-receptionist.widget.show'))
            ->assertJsonPath('conversation.id', $response->json('conversation.id'));
    }

    public function test_the_widget_routes_need_a_front_desk_user(): void
    {
        Http::fake();

        $this->getJson(route('app.ai-receptionist.widget.show'))->assertUnauthorized();
        $this->postJson(route('app.ai-receptionist.widget.conversations.store'))->assertUnauthorized();
        $this->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Hola'])->assertUnauthorized();

        $this->actingAs($this->housekeeper);

        $this->getJson(route('app.dashboard'))->assertForbidden();
        $this->getJson(route('app.ai-receptionist.widget.show'))->assertForbidden();
        $this->postJson(route('app.ai-receptionist.widget.conversations.store'))->assertForbidden();
        $this->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Hola'])->assertForbidden();

        Http::assertNothingSent();
        $this->assertSame(0, AiConversation::query()->count());
    }

    public function test_the_widget_of_one_hotel_cannot_reach_a_conversation_of_another_hotel(): void
    {
        Http::fake();
        $conversationA = $this->conversation();
        $conversationA->addMessage(AiMessageRole::User, ['content' => 'Mensaje secreto de A']);

        $this->actingAs($this->ownerB)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Hola', 'conversation_id' => $conversationA->id])
            ->assertNotFound();

        $this->getJson(route('app.ai-receptionist.widget.show'))
            ->assertOk()
            ->assertJsonPath('conversation', null);
        $this->assertStringNotContainsString('secreto', (string) $this->getJson(route('app.ai-receptionist.widget.show'))->getContent());

        Http::assertNothingSent();
        $this->assertSame(1, AiMessage::query()->withoutGlobalScopes()->count());
        $this->assertSame(AiConversationStatus::Active, $conversationA->fresh()->status);
    }

    // Internal assistant: tools

    /**
     * Today is 28/11/2026 at Posada Los Arcos:
     * 101 has Marta Solís checked in until 30/11, 102 is reserved for Luis Pérez arriving today, 103 is clean and free,
     * 201 is being cleaned after Ana Torres left today and 202 is under maintenance.
     */
    private function operatingDay(): void
    {
        $this->room($this->standard, '103');
        $this->room($this->suite, '202')->update(['status' => RoomStatus::Maintenance]);
        $this->room201->update(['status' => RoomStatus::Cleaning]);

        $marta = Guest::factory()->for($this->hotelA)->vip()->create([
            'first_name' => 'Marta', 'last_name' => 'Solís', 'document_number' => null, 'phone' => '55 4000 1111', 'email' => 'marta.solis@example.com', 'notes' => 'Prefiere almohada firme.',
        ]);
        $luis = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Luis', 'last_name' => 'Pérez', 'document_number' => null, 'phone' => '55 4000 2222']);
        $ana = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Ana', 'last_name' => 'Torres', 'document_number' => null, 'phone' => '55 4000 3333']);

        $stay = fn (Room $room, Guest $guest, string $code, string $from, string $to, ReservationStatus $status, float $paid = 0) => Reservation::factory()
            ->for($this->hotelA)
            ->state(['nightly_rate' => 950])
            ->between($from, $to)
            ->withStatus($status)
            ->create(['room_id' => $room->id, 'guest_id' => $guest->id, 'code' => $code, 'paid_amount' => $paid]);

        $stay($this->room101, $marta, 'RES-1001', '2026-11-26', '2026-11-30', ReservationStatus::CheckedIn, 1000);
        $stay($this->room102, $luis, 'RES-1002', '2026-11-28', '2026-11-30', ReservationStatus::Confirmed);
        $stay($this->room201, $ana, 'RES-1003', '2026-11-26', '2026-11-28', ReservationStatus::CheckedOut, 1900);

        $supply = fn (string $name, SupplyStatus $status, SupplyCategory $category = SupplyCategory::Bathroom, ?string $notes = null, bool $active = true) => Supply::factory()
            ->for($this->hotelA)
            ->create(['name' => $name, 'status' => $status, 'category' => $category, 'notes' => $notes, 'is_active' => $active]);

        $supply('Shampoo', SupplyStatus::Low, notes: 'Quedan 3 cajas.')
            ->forceFill(['status_updated_at' => CarbonImmutable::parse('2026-11-27 18:30:00', 'America/Mexico_City')->setTimezone(config('app.timezone'))])->save();
        $supply('Papel higiénico', SupplyStatus::OutOfStock);
        $supply('Cloro', SupplyStatus::OutOfStock, SupplyCategory::Cleaning);
        $supply('Toallas', SupplyStatus::Sufficient, SupplyCategory::Linens);
        $supply('Jabón retirado', SupplyStatus::OutOfStock, active: false);

        $this->otherHotelOperatingDay();
    }

    /**
     * Everything of Hotel B carries the word "SECRETO", so any leak is easy to spot.
     */
    private function otherHotelOperatingDay(): void
    {
        $roomB = Room::factory()->for($this->hotelB)->create(['name' => 'SECRETO-B1', 'status' => RoomStatus::Cleaning]);
        $guestB = Guest::factory()->for($this->hotelB)->create([
            'first_name' => 'Marta', 'last_name' => 'SECRETO', 'document_number' => null, 'phone' => '55 4000 1111', 'email' => 'secreto@hotelb.test', 'notes' => 'Nota SECRETO',
        ]);

        foreach ([ReservationStatus::CheckedIn, ReservationStatus::Confirmed] as $index => $status) {
            Reservation::factory()->for($this->hotelB)->between($index === 0 ? '2026-11-26' : '2026-11-28', '2026-11-30')->withStatus($status)
                ->create(['room_id' => $roomB->id, 'guest_id' => $guestB->id, 'code' => 'RES-SECRETO'.$index]);
        }

        Reservation::factory()->for($this->hotelB)->between('2026-11-26', '2026-11-28')->withStatus(ReservationStatus::CheckedOut)
            ->create(['room_id' => $roomB->id, 'guest_id' => $guestB->id, 'code' => 'RES-SECRETO2']);

        Supply::factory()->for($this->hotelB)->withStatus(SupplyStatus::OutOfStock)->create(['name' => 'Insumo SECRETO']);
        Supply::factory()->for($this->hotelB)->withStatus(SupplyStatus::Low)->create(['name' => 'Otro insumo SECRETO']);
    }

    /**
     * Asks the assistant from the widget and returns the result the tool gave to the model.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function askAssistantToUse(string $tool, array $arguments = [], ?User $user = null): array
    {
        $this->fakeReplies([$this->toolReply($tool, $arguments), $this->textReply('Listo.')]);

        $this->actingAs($user ?? $this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Consulta'])
            ->assertOk()
            ->assertJsonPath('error', null);

        $message = AiMessage::query()->withoutGlobalScopes()->where('role', AiMessageRole::Tool)->latest('id')->firstOrFail();
        $this->assertSame($tool, $message->tool_name);

        return json_decode($message->content, true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_get_rooms_status_lists_occupied_rooms_with_guest_and_departure_and_free_rooms_with_their_cleaning_state(): void
    {
        $this->operatingDay();

        $result = $this->askAssistantToUse('get_rooms_status');

        $this->assertTrue($result['ok']);
        $this->assertSame('28/11/2026', $result['date']);
        $this->assertSame(5, $result['active_rooms']);
        $this->assertSame(['occupied' => 1, 'reserved_today' => 1, 'free' => 3], $result['counts']);

        $rooms = collect($result['rooms'])->keyBy('room_name');
        $this->assertEqualsCanonicalizing(['101', '102', '103', '201', '202'], $rooms->keys()->all());

        $occupied = $rooms['101'];
        $this->assertSame('occupied', $occupied['occupancy']);
        $this->assertSame('Marta Solís', $occupied['guest_name']);
        $this->assertSame('30/11/2026', $occupied['check_out_date']);
        $this->assertSame('RES-1001', $occupied['reservation_code']);
        $this->assertSame('Habitación Estándar', $occupied['room_type']);

        $this->assertSame('reserved', $rooms['102']['occupancy']);
        $this->assertSame('Luis Pérez', $rooms['102']['guest_name']);

        $this->assertSame('free', $rooms['103']['occupancy']);
        $this->assertSame('Limpia / Lista', $rooms['103']['physical_status_label']);
        $this->assertArrayNotHasKey('guest_name', $rooms['103']);

        $this->assertSame('free', $rooms['201']['occupancy']);
        $this->assertSame('cleaning', $rooms['201']['physical_status']);
        $this->assertSame('En limpieza', $rooms['201']['physical_status_label']);

        $this->assertSame('Mantenimiento', $rooms['202']['physical_status_label']);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function roomFilters(): array
    {
        return [
            'occupied' => ['occupied', ['101']],
            'available today' => ['available_today', ['103', '201', '202']],
            'cleaning' => ['cleaning', ['201']],
            'maintenance' => ['maintenance', ['202']],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('roomFilters')]
    public function test_get_rooms_status_filters_the_rooms(string $filter, array $expected): void
    {
        $this->operatingDay();
        // A room that is out of service can never be sold, so it is never "available today".
        $this->room($this->standard, '301')->update(['status' => RoomStatus::OutOfService]);

        $result = $this->askAssistantToUse('get_rooms_status', ['filter' => $filter]);

        $this->assertSame($filter, $result['filter']);
        $this->assertEqualsCanonicalizing($expected, array_column($result['rooms'], 'room_name'));
    }

    public function test_get_rooms_status_rejects_an_unknown_filter_and_never_lists_inactive_rooms(): void
    {
        $this->operatingDay();
        $this->room($this->standard, '999')->update(['is_active' => false]);

        $invalid = $this->runTool($this->conversation(), 'get_rooms_status', ['filter' => 'everything']);

        $this->assertFalse($invalid['ok']);
        $this->assertStringContainsString('available_today', $invalid['error']);

        $result = $this->runTool($this->conversation(), 'get_rooms_status', []);

        $this->assertNotContains('999', array_column($result['rooms'], 'room_name'));
    }

    public function test_search_guests_finds_guests_of_the_hotel_with_their_data_and_latest_reservations(): void
    {
        $this->operatingDay();
        $marta = Guest::query()->where('first_name', 'Marta')->firstOrFail();

        // Three more stays: only the three most recent come back, newest first.
        foreach (['2026-01-10' => 'RES-2001', '2026-03-10' => 'RES-2002', '2026-05-10' => 'RES-2003'] as $from => $code) {
            Reservation::factory()->for($this->hotelA)->state(['nightly_rate' => 950])
                ->between($from, CarbonImmutable::parse($from)->addDays(2)->toDateString())->withStatus(ReservationStatus::CheckedOut)
                ->create(['room_id' => $this->room102->id, 'guest_id' => $marta->id, 'code' => $code, 'paid_amount' => 1900]);
        }

        $result = $this->askAssistantToUse('search_guests', ['query' => 'solis marta']);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['count']);

        $guest = $result['guests'][0];
        $this->assertSame('Marta Solís', $guest['name']);
        $this->assertSame('55 4000 1111', $guest['phone']);
        $this->assertSame('marta.solis@example.com', $guest['email']);
        $this->assertTrue($guest['is_vip']);
        $this->assertSame('Prefiere almohada firme.', $guest['notes']);
        $this->assertSame(['RES-1001', 'RES-2003', 'RES-2002'], array_column($guest['recent_reservations'], 'reservation_code'));

        $current = $guest['recent_reservations'][0];
        $this->assertSame('101', $current['room_name']);
        $this->assertSame('26/11/2026', $current['check_in_date']);
        $this->assertSame('30/11/2026', $current['check_out_date']);
        $this->assertSame('Hospedado', $current['status']);
        $this->assertSame('$2,800.00 MXN', $current['balance_due_formatted']);
        $this->assertEquals(2800, $current['balance_due']);
        $this->assertSame('$0.00 MXN', $guest['recent_reservations'][1]['balance_due_formatted']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function guestQueries(): array
    {
        return [
            'first name' => ['Marta'],
            'last name' => ['Solís'],
            'phone' => ['4000 1111'],
            'email' => ['marta.solis@'],
        ];
    }

    #[DataProvider('guestQueries')]
    public function test_search_guests_matches_name_last_name_phone_and_email(string $query): void
    {
        $this->operatingDay();

        $result = $this->runTool($this->conversation(), 'search_guests', ['query' => $query]);

        $this->assertSame(['Marta Solís'], array_column($result['guests'], 'name'));
    }

    public function test_search_guests_returns_at_most_ten_matches_and_handles_no_results_and_short_queries(): void
    {
        Guest::factory()->for($this->hotelA)->count(12)->sequence(fn ($sequence) => ['first_name' => 'Persona'.$sequence->index])->create(['last_name' => 'Duplicada']);
        $conversation = $this->conversation();

        $many = $this->runTool($conversation, 'search_guests', ['query' => 'Duplicada']);

        $this->assertSame(10, $many['count']);
        $this->assertCount(10, $many['guests']);
        $this->assertStringContainsString('Hay más de 10 coincidencias', $many['message']);

        $none = $this->runTool($conversation, 'search_guests', ['query' => 'Inexistente']);

        $this->assertTrue($none['ok']);
        $this->assertSame([], $none['guests']);
        $this->assertSame('No encontramos huéspedes con esa búsqueda en este hotel.', $none['message']);

        $short = $this->runTool($conversation, 'search_guests', ['query' => ' a ']);

        $this->assertFalse($short['ok']);
        $this->assertSame('Escribe al menos 2 caracteres para buscar un huésped.', $short['error']);
        $this->assertFalse($this->runTool($conversation, 'search_guests', [])['ok']);
    }

    public function test_check_supplies_returns_the_real_state_of_the_active_supplies_of_the_hotel(): void
    {
        $this->operatingDay();

        $result = $this->askAssistantToUse('check_supplies');

        $this->assertTrue($result['ok']);
        $this->assertSame(4, $result['count']);
        // What needs restocking comes first, and retired supplies never show up.
        $this->assertSame(['Cloro', 'Papel higiénico', 'Shampoo', 'Toallas'], array_column($result['supplies'], 'name'));

        $shampoo = collect($result['supplies'])->firstWhere('name', 'Shampoo');
        $this->assertSame('Baño (papel, jabón, shampoo)', $shampoo['category']);
        $this->assertSame('low', $shampoo['status']);
        $this->assertSame('Quedan 3 cajas.', $shampoo['notes']);
        $this->assertSame('27/11/2026 18:30', $shampoo['last_updated']);
    }

    public function test_check_supplies_filters_by_status_and_category(): void
    {
        $this->operatingDay();
        $conversation = $this->conversation();
        $names = fn (array $arguments): array => array_column($this->runTool($conversation, 'check_supplies', $arguments)['supplies'], 'name');

        $this->assertEqualsCanonicalizing(['Cloro', 'Papel higiénico', 'Shampoo'], $names(['status' => 'low_or_out']));
        $this->assertSame(['Shampoo'], $names(['status' => 'low']));
        $this->assertEqualsCanonicalizing(['Cloro', 'Papel higiénico'], $names(['status' => 'out_of_stock']));
        $this->assertSame(['Toallas'], $names(['status' => 'sufficient']));
        $this->assertSame(['Cloro'], $names(['status' => 'low_or_out', 'category' => 'cleaning']));
        $this->assertSame(['Toallas'], $names(['category' => 'linens']));

        $empty = $this->runTool($conversation, 'check_supplies', ['category' => 'minibar']);

        $this->assertTrue($empty['ok']);
        $this->assertSame([], $empty['supplies']);
        $this->assertSame('No hay insumos que cumplan con esa consulta.', $empty['message']);
    }

    public function test_check_supplies_through_the_assistant_lists_only_what_runs_low_or_out(): void
    {
        $this->operatingDay();

        $result = $this->askAssistantToUse('check_supplies', ['status' => 'low_or_out']);

        $this->assertSame(['Cloro', 'Papel higiénico', 'Shampoo'], array_column($result['supplies'], 'name'));
        $this->assertSame(['out_of_stock', 'out_of_stock', 'low'], array_column($result['supplies'], 'status'));
    }

    public function test_check_supplies_rejects_unknown_values(): void
    {
        $conversation = $this->conversation();

        $status = $this->runTool($conversation, 'check_supplies', ['status' => 'almost']);
        $category = $this->runTool($conversation, 'check_supplies', ['category' => 'food']);

        $this->assertFalse($status['ok']);
        $this->assertStringContainsString('low_or_out', $status['error']);
        $this->assertFalse($category['ok']);
        $this->assertStringContainsString('minibar', $category['error']);
    }

    public function test_get_today_summary_returns_arrivals_departures_rooms_and_supply_alerts_of_the_hotels_today(): void
    {
        $this->operatingDay();
        // Another day's movements and cancelled reservations do not count.
        $guest = Guest::factory()->for($this->hotelA)->create();
        Reservation::factory()->for($this->hotelA)->between('2026-11-29', '2026-12-01')
            ->create(['room_id' => $this->room201->id, 'guest_id' => $guest->id, 'code' => 'RES-9001']);
        Reservation::factory()->for($this->hotelA)->between('2026-11-28', '2026-11-29')->withStatus(ReservationStatus::Cancelled)
            ->create(['room_id' => $this->room201->id, 'guest_id' => $guest->id, 'code' => 'RES-9002']);

        $result = $this->askAssistantToUse('get_today_summary');

        $this->assertTrue($result['ok']);
        $this->assertSame('28/11/2026', $result['date']);
        $this->assertSame(1, $result['arrivals']['count']);
        $this->assertSame([
            ['reservation_code' => 'RES-1002', 'guest_name' => 'Luis Pérez', 'room_name' => '102', 'status' => 'Confirmada'],
        ], $result['arrivals']['reservations']);
        $this->assertSame(1, $result['departures']['count']);
        $this->assertSame([
            ['reservation_code' => 'RES-1003', 'guest_name' => 'Ana Torres', 'room_name' => '201', 'status' => 'Finalizada'],
        ], $result['departures']['reservations']);
        $this->assertSame(['active' => 5, 'occupied' => 1, 'cleaning' => 1, 'maintenance' => 1], $result['rooms']);
        $this->assertSame(['out_of_stock' => 2, 'low' => 1, 'needing_restock' => 3], $result['supplies']);
    }

    public function test_the_chat_shows_a_friendly_chip_for_each_tool_and_never_raw_data(): void
    {
        $this->operatingDay();
        $this->fakeReplies([
            $this->toolReply('get_rooms_status', [], 'call_1'),
            $this->toolReply('check_supplies', ['status' => 'low_or_out'], 'call_2'),
            $this->toolReply('search_guests', ['query' => 'Marta'], 'call_3'),
            $this->textReply('Listo.'),
        ]);

        $response = $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Todo'])
            ->assertOk();

        $timeline = $response->json('conversation.timeline');

        $this->assertSame(
            ['Consultó habitaciones', 'Revisó insumos', 'Buscó huésped'],
            array_values(array_column(array_filter($timeline, fn (array $item): bool => $item['type'] === 'action'), 'label')),
        );
        $this->assertStringNotContainsString('SECRETO', json_encode($timeline, JSON_THROW_ON_ERROR));
    }

    public function test_a_failed_lookup_shows_a_warning_chip(): void
    {
        $this->fakeReplies([$this->toolReply('search_guests', ['query' => 'x']), $this->textReply('Necesito más datos.')]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Busca'])
            ->assertJsonPath('conversation.timeline.1.label', 'No pudo buscar al huésped')
            ->assertJsonPath('conversation.timeline.1.tone', 'warning');
    }

    // Internal assistant: tenant isolation and channel permissions

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function internalReadTools(): array
    {
        return [
            'get_rooms_status' => ['get_rooms_status', []],
            'get_rooms_status occupied' => ['get_rooms_status', ['filter' => 'occupied']],
            'search_guests by name' => ['search_guests', ['query' => 'Marta']],
            'search_guests by last name' => ['search_guests', ['query' => 'SECRETO']],
            'search_guests by phone' => ['search_guests', ['query' => '4000 1111']],
            'search_guests by email' => ['search_guests', ['query' => 'secreto@hotelb.test']],
            'check_supplies' => ['check_supplies', []],
            'check_supplies low or out' => ['check_supplies', ['status' => 'low_or_out']],
            'get_today_summary' => ['get_today_summary', []],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('internalReadTools')]
    public function test_the_read_tools_never_expose_data_of_another_hotel(string $tool, array $arguments): void
    {
        $this->operatingDay();

        $result = $this->askAssistantToUse($tool, $arguments);

        $this->assertTrue($result['ok']);
        $this->assertStringNotContainsString('SECRETO', json_encode($result, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('hotelb.test', json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function test_the_counts_of_the_tools_only_include_the_hotel_of_the_conversation(): void
    {
        $this->operatingDay();

        $summary = $this->runTool($this->conversation(), 'get_today_summary', []);
        $rooms = $this->runTool($this->conversation(), 'get_rooms_status', []);
        $guests = $this->runTool($this->conversation(), 'search_guests', ['query' => 'Marta']);
        $supplies = $this->runTool($this->conversation(), 'check_supplies', []);

        // Hotel B has one checked-in stay, one arrival today, one departure today, a room in cleaning and two supplies to restock.
        $this->assertSame(1, $summary['arrivals']['count']);
        $this->assertSame(1, $summary['departures']['count']);
        $this->assertSame(1, $summary['rooms']['occupied']);
        $this->assertSame(1, $summary['rooms']['cleaning']);
        $this->assertSame(3, $summary['supplies']['needing_restock']);
        $this->assertSame(5, $rooms['active_rooms']);
        $this->assertSame(1, $guests['count']);
        $this->assertSame(4, $supplies['count']);
    }

    public function test_the_conversation_of_the_other_hotel_sees_its_own_data_only(): void
    {
        $this->operatingDay();
        $conversationB = $this->conversation($this->hotelB);

        $rooms = $this->runTool($conversationB, 'get_rooms_status', []);
        $guests = $this->runTool($conversationB, 'search_guests', ['query' => 'Marta']);
        $supplies = $this->runTool($conversationB, 'check_supplies', ['status' => 'low_or_out']);

        $this->assertSame(['SECRETO-B1'], array_column($rooms['rooms'], 'room_name'));
        $this->assertSame(['Marta SECRETO'], array_column($guests['guests'], 'name'));
        $this->assertEqualsCanonicalizing(['Insumo SECRETO', 'Otro insumo SECRETO'], array_column($supplies['supplies'], 'name'));
    }

    public function test_the_read_tools_work_without_a_signed_in_user(): void
    {
        $this->operatingDay();
        $conversation = $this->conversation();

        $this->assertGuest();
        $result = $this->runTool($conversation, 'get_rooms_status', []);

        $this->assertSame(5, $result['active_rooms']);
        $this->assertStringNotContainsString('SECRETO', json_encode($result, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('SECRETO', json_encode($this->runTool($conversation, 'search_guests', ['query' => 'Marta']), JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function internalOnlyTools(): array
    {
        return [
            'get_rooms_status' => ['get_rooms_status', []],
            'search_guests' => ['search_guests', ['query' => 'Marta']],
            'check_supplies' => ['check_supplies', []],
            'get_today_summary' => ['get_today_summary', []],
            'navigate_to_section' => ['navigate_to_section', ['section' => 'dashboard']],
            'send_report_email' => ['send_report_email', ['recipient_email' => 'marta@example.com', 'report_type' => 'low_supplies']],
            'get_portal_help' => ['get_portal_help', ['topic' => 'reservations']],
            'start_guided_tour' => ['start_guided_tour', ['tour_id' => 'add_guest']],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('internalOnlyTools')]
    public function test_a_guest_on_whatsapp_cannot_use_the_internal_tools(string $tool, array $arguments): void
    {
        $this->operatingDay();

        $result = $this->runTool($this->conversation(channel: AiConversationChannel::Whatsapp), $tool, $arguments);

        $this->assertFalse($result['ok']);
        $this->assertSame("La herramienta «{$tool}» no existe.", $result['error']);
        $this->assertStringNotContainsString('Marta', json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function test_the_internal_assistant_has_no_handoff_to_a_person(): void
    {
        $conversation = $this->conversation();

        $result = $this->runTool($conversation, 'handoff_to_human', ['reason' => 'Prueba']);

        $this->assertFalse($result['ok']);
        $this->assertSame(AiConversationStatus::Active, $conversation->fresh()->status);
    }

    // Internal assistant: opening sections and emailing reports

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function runToolAs(?User $user, AiConversation $conversation, string $tool, array $arguments, bool $canNavigate = true): array
    {
        return app(AiTools::class)->execute($conversation, $tool, json_encode($arguments), new AiToolContext($user, $canNavigate));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function sections(): array
    {
        return [
            'dashboard' => ['dashboard', '/app/dashboard', 'Inicio'],
            'reservations' => ['reservations', '/app/reservations', 'Reservas'],
            'rooms' => ['rooms', '/app/rooms', 'Habitaciones'],
            'room_types' => ['room_types', '/app/room-types', 'Tipos de habitación'],
            'spaces' => ['spaces', '/app/spaces', 'Espacios'],
            'space_types' => ['space_types', '/app/space-types', 'Tipos de espacio'],
            'space_bookings' => ['space_bookings', '/app/space-bookings', 'Eventos'],
            'seasonal_rates' => ['seasonal_rates', '/app/seasonal-rates', 'Temporadas'],
            'guests' => ['guests', '/app/guests', 'Huéspedes'],
            'payments' => ['payments', '/app/payments', 'Caja / Finanzas'],
            'cash_shifts' => ['cash_shifts', '/app/cash-shifts', 'Corte de caja por turno'],
            'invoices' => ['invoices', '/app/invoices', 'Facturas'],
            'invoice_converter' => ['invoice_converter', '/app/invoices?tab=converter', 'Convertidor de factura (XML a PDF)'],
            'expenses' => ['expenses', '/app/expenses', 'Gastos'],
            'balance' => ['balance', '/app/balance', 'Balance'],
            'staff' => ['staff', '/app/staff', 'Personal'],
            'housekeeping' => ['housekeeping', '/app/housekeeping', 'Limpieza'],
            'supplies' => ['supplies', '/app/housekeeping?tab=supplies', 'Insumos'],
            'team' => ['team', '/app/team', 'Equipo'],
            'settings' => ['settings', '/app/settings', 'Configuración'],
        ];
    }

    #[DataProvider('sections')]
    public function test_the_owner_can_open_every_section_of_the_allowlist(string $section, string $url, string $label): void
    {
        $result = $this->runToolAs($this->owner, $this->conversation(), 'navigate_to_section', ['section' => $section]);

        $this->assertTrue($result['ok']);
        $this->assertSame($url, $result['url']);
        $this->assertSame($label, $result['label']);
    }

    /**
     * The sections each role may open: the same ones the routes allow.
     *
     * @return array<string, array{UserRole, list<string>}>
     */
    public static function sectionsByRole(): array
    {
        $everyone = ['housekeeping', 'supplies'];
        $frontDesk = ['dashboard', 'reservations', 'rooms', 'room_types', 'seasonal_rates', 'guests', 'payments', 'cash_shifts', 'invoices', 'invoice_converter', ...$everyone];
        $spacesAdmin = ['spaces', 'space_types'];
        $spaces = ['space_bookings'];

        return [
            'owner' => [UserRole::Owner, [...$frontDesk, 'expenses', 'balance', 'staff', ...$spacesAdmin, ...$spaces, 'team', 'settings']],
            'manager' => [UserRole::Manager, [...$frontDesk, 'expenses', 'balance', 'staff', ...$spacesAdmin, ...$spaces]],
            'receptionist' => [UserRole::Receptionist, [...$frontDesk, ...$spaces]],
            'housekeeping' => [UserRole::Housekeeping, $everyone],
        ];
    }

    /**
     * @param  list<string>  $allowed
     */
    #[DataProvider('sectionsByRole')]
    public function test_each_role_can_only_open_the_sections_it_has_permission_for(UserRole $role, array $allowed): void
    {
        $user = User::factory()->for($this->hotelA)->role($role)->create();
        $conversation = $this->conversation();

        foreach (array_column(self::sections(), 0) as $section) {
            $result = $this->runToolAs($user, $conversation, 'navigate_to_section', ['section' => $section]);

            $this->assertSame(in_array($section, $allowed, true), $result['ok'], "{$role->value} opening {$section}");

            if (! $result['ok']) {
                $this->assertSame('No tienes permiso para acceder a esa sección.', $result['error']);
            }
        }
    }

    public function test_navigating_returns_the_client_action_to_the_widget_and_shows_a_chip(): void
    {
        $this->fakeReplies([
            $this->toolReply('navigate_to_section', ['section' => 'reservations']),
            $this->textReply('Listo, abrí Reservas.'),
            $this->textReply('Con gusto.'),
        ]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Llévame a reservas'])
            ->assertOk()
            ->assertJsonPath('error', null)
            ->assertJsonPath('client_actions', [['type' => 'navigate', 'url' => '/app/reservations', 'label' => 'Reservas']])
            ->assertJsonPath('conversation.timeline.1.type', 'action')
            ->assertJsonPath('conversation.timeline.1.label', 'Abrió Reservas')
            ->assertJsonPath('conversation.timeline.1.tone', 'success')
            ->assertJsonPath('conversation.timeline.2.content', 'Listo, abrí Reservas.');

        // A later message that opens nothing carries no action, so reloading the chat never navigates again.
        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Gracias'])
            ->assertOk()
            ->assertJsonPath('client_actions', []);

        $this->actingAs($this->receptionist)
            ->getJson(route('app.ai-receptionist.widget.show'))
            ->assertJsonMissingPath('client_actions');
    }

    #[DataProvider('forbiddenSectionsForReceptionist')]
    public function test_a_receptionist_asking_for_a_restricted_section_gets_no_navigation(string $section): void
    {
        $this->fakeReplies([
            $this->toolReply('navigate_to_section', ['section' => $section]),
            $this->textReply('No tienes permiso para esa sección.'),
        ]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Llévame ahí'])
            ->assertOk()
            ->assertJsonPath('client_actions', [])
            ->assertJsonPath('conversation.timeline.1.label', 'No pudo abrir la sección')
            ->assertJsonPath('conversation.timeline.1.tone', 'warning');

        $tool = AiMessage::query()->where('role', AiMessageRole::Tool)->firstOrFail();
        $this->assertSame(
            ['ok' => false, 'error' => 'No tienes permiso para acceder a esa sección.'],
            json_decode((string) $tool->content, true),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function forbiddenSectionsForReceptionist(): array
    {
        return [
            'settings' => ['settings'],
            'balance' => ['balance'],
            'expenses' => ['expenses'],
            'staff' => ['staff'],
            'team' => ['team'],
        ];
    }

    public function test_navigation_only_accepts_keys_of_the_allowlist(): void
    {
        $conversation = $this->conversation();

        foreach (['/app/settings', 'https://example.com', 'ai_receptionist', '', 'SETTINGS'] as $section) {
            $result = $this->runToolAs($this->owner, $conversation, 'navigate_to_section', ['section' => $section]);

            $this->assertFalse($result['ok'], "section {$section}");
        }

        $this->assertFalse($this->runToolAs($this->owner, $conversation, 'navigate_to_section', [])['ok']);
    }

    public function test_navigation_needs_a_signed_in_member_of_the_conversations_hotel(): void
    {
        $conversation = $this->conversation();

        $withoutUser = $this->runToolAs(null, $conversation, 'navigate_to_section', ['section' => 'dashboard']);
        $otherHotel = $this->runToolAs($this->ownerB, $conversation, 'navigate_to_section', ['section' => 'dashboard']);

        $this->assertSame('No tienes permiso para acceder a esa sección.', $withoutUser['error']);
        $this->assertSame('No tienes permiso para acceder a esa sección.', $otherHotel['error']);
    }

    public function test_the_assistant_page_cannot_follow_navigation_so_it_does_not_pretend_to(): void
    {
        $result = $this->runToolAs($this->owner, $this->conversation(), 'navigate_to_section', ['section' => 'rooms'], canNavigate: false);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('menú lateral', $result['error']);
    }

    /**
     * @param  list<array<string, mixed>>  $toolCalls
     * @return array<string, mixed>
     */
    private function toolCallsReply(array $toolCalls): array
    {
        return ['choices' => [['message' => [
            'role' => 'assistant',
            'content' => null,
            'tool_calls' => array_map(
                fn (array $call, int $index): array => ['id' => 'call_'.($index + 1), 'type' => 'function', 'function' => ['name' => $call['name'], 'arguments' => json_encode($call['arguments'])]],
                $toolCalls,
                array_keys($toolCalls),
            ),
        ]]]];
    }

    private function suppliesOfBothHotels(): void
    {
        Supply::factory()->for($this->hotelA)->withStatus(SupplyStatus::OutOfStock)->create(['name' => 'Shampoo', 'category' => SupplyCategory::Bathroom, 'notes' => 'Pedir a Dalinde']);
        Supply::factory()->for($this->hotelA)->withStatus(SupplyStatus::Low)->create(['name' => 'Toallas blancas', 'category' => SupplyCategory::Linens]);
        Supply::factory()->for($this->hotelA)->withStatus(SupplyStatus::Sufficient)->create(['name' => 'Jabón de manos']);
        Supply::factory()->for($this->hotelA)->inactive()->withStatus(SupplyStatus::OutOfStock)->create(['name' => 'Insumo retirado']);
        Supply::factory()->for($this->hotelB)->withStatus(SupplyStatus::OutOfStock)->create(['name' => 'Insumo SECRETO de B']);
    }

    public function test_the_low_supplies_report_is_emailed_with_only_the_missing_supplies_of_the_hotel(): void
    {
        Mail::fake();
        $this->suppliesOfBothHotels();
        $this->fakeReplies([
            $this->toolReply('send_report_email', ['recipient_email' => 'gerencia@example.com', 'report_type' => 'low_supplies']),
            $this->textReply('Listo, te lo envié.'),
        ]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Mándame los insumos a gerencia@example.com'])
            ->assertOk()
            ->assertJsonPath('error', null)
            ->assertJsonPath('client_actions', [])
            ->assertJsonPath('conversation.timeline.1.label', 'Envió reporte por correo')
            ->assertJsonPath('conversation.timeline.1.tone', 'success');

        Mail::assertSentCount(1);
        Mail::assertSent(HotelReportMail::class, function (HotelReportMail $mail): bool {
            $html = $mail->render();

            $this->assertTrue($mail->hasTo('gerencia@example.com'));
            $this->assertSame(HotelReportType::LowSupplies, $mail->type);
            $this->assertSame('Insumos agotados y por terminarse de Posada Los Arcos (28/11/2026)', $mail->envelope()->subject);

            foreach (['Posada Los Arcos', '28/11/2026', $this->receptionist->name, 'Recepcionista', 'Agotados', 'Shampoo', 'Pedir a Dalinde', 'Por terminarse', 'Toallas blancas'] as $expected) {
                $this->assertStringContainsString($expected, $html);
            }

            foreach (['Jabón de manos', 'Insumo retirado', 'SECRETO'] as $unexpected) {
                $this->assertStringNotContainsString($unexpected, $html);
            }

            return true;
        });
    }

    public function test_the_low_supplies_report_says_so_when_everything_is_sufficient(): void
    {
        Mail::fake();
        Supply::factory()->for($this->hotelA)->withStatus(SupplyStatus::Sufficient)->create(['name' => 'Jabón de manos']);
        Supply::factory()->for($this->hotelB)->withStatus(SupplyStatus::OutOfStock)->create(['name' => 'Insumo SECRETO de B']);

        $result = $this->runToolAs($this->receptionist, $this->conversation(), 'send_report_email', ['recipient_email' => 'gerencia@example.com', 'report_type' => 'low_supplies']);

        $this->assertTrue($result['ok']);
        Mail::assertSent(HotelReportMail::class, function (HotelReportMail $mail): bool {
            $html = $mail->render();

            $this->assertStringContainsString('Todos los insumos están suficientes', $html);
            $this->assertStringNotContainsString('Jabón de manos', $html);
            $this->assertStringNotContainsString('SECRETO', $html);

            return true;
        });
    }

    public function test_a_receptionist_cannot_email_the_monthly_balance(): void
    {
        Mail::fake();
        $this->fakeReplies([
            $this->toolReply('send_report_email', ['recipient_email' => 'gerencia@example.com', 'report_type' => 'monthly_balance']),
            $this->textReply('No tienes permiso para ese reporte.'),
        ]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Mándame el balance del mes'])
            ->assertOk()
            ->assertJsonPath('conversation.timeline.1.label', 'No pudo enviar el reporte')
            ->assertJsonPath('conversation.timeline.1.tone', 'warning');

        Mail::assertNothingSent();
        $tool = AiMessage::query()->where('role', AiMessageRole::Tool)->firstOrFail();
        $this->assertFalse(json_decode((string) $tool->content, true)['ok']);
        $this->assertStringContainsString('No tienes permiso para enviar el reporte «Balance del mes»', json_decode((string) $tool->content, true)['error']);
    }

    public function test_the_owner_and_the_manager_can_email_the_monthly_balance(): void
    {
        Mail::fake();

        foreach ([$this->owner, $this->manager] as $user) {
            $result = $this->runToolAs($user, $this->conversation(), 'send_report_email', ['recipient_email' => 'contador@example.com', 'report_type' => 'monthly_balance']);

            $this->assertTrue($result['ok'], $user->role->value);
        }

        Mail::assertSentCount(2);
        Mail::assertSent(HotelReportMail::class, function (HotelReportMail $mail): bool {
            $html = $mail->render();

            foreach (['Balance del mes', 'Del 01/11/2026 al 28/11/2026', 'Ingresos cobrados', 'Pagos al personal', 'Gastos operativos', 'Utilidad estimada'] as $expected) {
                $this->assertStringContainsString($expected, $html);
            }

            return true;
        });
    }

    #[DataProvider('frontDeskReports')]
    public function test_the_front_desk_reports_render_with_the_hotels_data(string $reportType, string $expectedText): void
    {
        Mail::fake();
        $this->operatingDay();
        $this->suppliesOfBothHotels();

        $result = $this->runToolAs($this->receptionist, $this->conversation(), 'send_report_email', ['recipient_email' => 'gerencia@example.com', 'report_type' => $reportType]);

        $this->assertTrue($result['ok']);
        Mail::assertSent(HotelReportMail::class, function (HotelReportMail $mail) use ($expectedText): bool {
            $html = $mail->render();

            $this->assertStringContainsString($expectedText, $html);
            $this->assertStringContainsString('Posada Los Arcos', $html);
            $this->assertStringNotContainsString('SECRETO', $html);

            // Every translated placeholder was filled in.
            foreach ([':guest', ':date', ':count', ':user'] as $placeholder) {
                $this->assertStringNotContainsString($placeholder, $html);
            }

            return true;
        });
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function frontDeskReports(): array
    {
        return [
            'today_summary' => ['today_summary', 'Llegadas de hoy'],
            'rooms_status' => ['rooms_status', 'Ocupadas'],
        ];
    }

    public function test_only_one_report_email_goes_out_per_message(): void
    {
        Mail::fake();
        Http::fake(['openrouter.ai/*' => Http::sequence()
            ->push($this->toolCallsReply([
                ['name' => 'send_report_email', 'arguments' => ['recipient_email' => 'uno@example.com', 'report_type' => 'low_supplies']],
                ['name' => 'send_report_email', 'arguments' => ['recipient_email' => 'dos@example.com', 'report_type' => 'today_summary']],
            ]))
            ->push($this->toolReply('send_report_email', ['recipient_email' => 'tres@example.com', 'report_type' => 'rooms_status'], 'call_3'))
            ->push($this->textReply('Solo envié el primero.'))
            ->push($this->toolReply('send_report_email', ['recipient_email' => 'cuatro@example.com', 'report_type' => 'rooms_status']))
            ->push($this->textReply('Enviado.')),
        ]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Mándame todo'])
            ->assertOk();

        Mail::assertSentCount(1);
        Mail::assertSent(HotelReportMail::class, fn (HotelReportMail $mail): bool => $mail->hasTo('uno@example.com'));

        $results = AiMessage::query()->where('role', AiMessageRole::Tool)->orderBy('id')->get()
            ->map(fn (AiMessage $message): array => json_decode((string) $message->content, true));
        $this->assertSame([true, false, false], $results->pluck('ok')->all());
        $this->assertStringContainsString('Ya se envió un reporte', $results[1]['error']);

        // A new message of the user is a new allowance.
        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Y ahora las habitaciones'])
            ->assertOk();

        Mail::assertSentCount(2);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidReportArguments(): array
    {
        return [
            'not an email' => [['recipient_email' => 'no-es-un-correo', 'report_type' => 'low_supplies']],
            'missing domain' => [['recipient_email' => 'gerencia@', 'report_type' => 'low_supplies']],
            'several addresses' => [['recipient_email' => 'a@example.com, b@example.com', 'report_type' => 'low_supplies']],
            'header injection' => [['recipient_email' => "a@example.com\nBcc: b@example.com", 'report_type' => 'low_supplies']],
            'missing email' => [['report_type' => 'low_supplies']],
            'free text report' => [['recipient_email' => 'gerencia@example.com', 'report_type' => 'Hola, haz clic aquí']],
            'unknown report' => [['recipient_email' => 'gerencia@example.com', 'report_type' => 'guests_list']],
            'missing report' => [['recipient_email' => 'gerencia@example.com']],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('invalidReportArguments')]
    public function test_invalid_report_requests_send_nothing(array $arguments): void
    {
        Mail::fake();

        $result = $this->runToolAs($this->owner, $this->conversation(), 'send_report_email', $arguments);

        $this->assertFalse($result['ok']);
        Mail::assertNothingSent();
    }

    public function test_reports_cannot_be_sent_without_a_member_of_the_conversations_hotel(): void
    {
        Mail::fake();
        $conversation = $this->conversation();
        $arguments = ['recipient_email' => 'gerencia@example.com', 'report_type' => 'low_supplies'];

        $this->assertFalse($this->runToolAs(null, $conversation, 'send_report_email', $arguments)['ok']);
        $this->assertFalse($this->runToolAs($this->ownerB, $conversation, 'send_report_email', $arguments)['ok']);
        $this->assertFalse($this->runToolAs($this->housekeeper, $conversation, 'send_report_email', $arguments)['ok']);

        Mail::assertNothingSent();
    }

    public function test_a_mail_server_failure_is_logged_and_reported_to_the_model_without_breaking_the_chat(): void
    {
        Log::spy();
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('Connection could not be established with host smtp.example.com'));
        $this->fakeReplies([
            $this->toolReply('send_report_email', ['recipient_email' => 'gerencia@example.com', 'report_type' => 'low_supplies']),
            $this->textReply('No pude enviar el correo, inténtalo más tarde.'),
        ]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Mándame los insumos'])
            ->assertOk()
            ->assertJsonPath('error', null)
            ->assertJsonPath('conversation.timeline.1.label', 'No pudo enviar el reporte')
            ->assertJsonPath('conversation.timeline.2.content', 'No pude enviar el correo, inténtalo más tarde.');

        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $context['hotel_id'] === $this->hotelA->id
            && $context['report_type'] === 'low_supplies'
            && $context['exception'] instanceof RuntimeException
            && ! in_array('gerencia@example.com', $context, true));

        $tool = AiMessage::query()->where('role', AiMessageRole::Tool)->firstOrFail();
        $this->assertStringContainsString('No se pudo enviar el correo', json_decode((string) $tool->content, true)['error']);
    }

    public function test_the_prompt_gives_the_email_of_the_member_and_explains_the_new_tools(): void
    {
        $this->fakeReplies([$this->textReply('Hola')]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Hola'])
            ->assertOk();

        Http::assertSent(function (Request $request): bool {
            $system = $request->data()['messages'][0]['content'];

            $this->assertStringContainsString('Su correo es '.$this->receptionist->email, $system);
            $this->assertStringContainsString('navigate_to_section', $system);
            $this->assertStringContainsString('send_report_email', $system);

            return true;
        });
    }

    public function test_the_new_tools_have_enums_with_every_section_and_report(): void
    {
        $this->fakeReplies([$this->textReply('Hola')]);
        $this->sendMessage($this->owner, $this->conversation(), 'Hola');

        Http::assertSent(function (Request $request): bool {
            $tools = collect($request->data()['tools'])->keyBy('function.name');

            $this->assertSame(array_column(self::sections(), 0), $tools['navigate_to_section']['function']['parameters']['properties']['section']['enum']);
            $this->assertSame(
                ['low_supplies', 'today_summary', 'rooms_status', 'monthly_balance'],
                $tools['send_report_email']['function']['parameters']['properties']['report_type']['enum'],
            );

            return true;
        });
    }

    // Internal assistant: the portal guide

    /**
     * @return list<string>
     */
    private function guideTopics(): array
    {
        return [
            'reservations', 'rooms', 'spaces', 'space_bookings', 'seasonal_rates', 'guests', 'payments', 'cash_shifts', 'invoices', 'expenses_and_balance',
            'staff', 'housekeeping_and_supplies', 'team_and_roles', 'settings',
        ];
    }

    public function test_the_portal_guide_service_loads_every_topic_of_the_guide_file(): void
    {
        $guide = app(PortalGuideService::class);

        $this->assertSame($this->guideTopics(), $guide->availableTopics());

        foreach ($this->guideTopics() as $topic) {
            $section = $guide->getSection($topic);

            $this->assertNotNull($section, $topic);
            $this->assertStringNotContainsString("## {$topic}", $section);
            $this->assertStringContainsString('Roles:', $section, $topic);
            $this->assertStringContainsString("\n1. ", $section, $topic);
            $this->assertStringNotContainsString("\n## ", $section, $topic);
        }
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function guideContents(): array
    {
        return [
            'reservations' => ['reservations', ['Nueva reserva', 'Hacer check-in', 'Hacer check-out', 'Agregar cargo', 'Ver cuenta / Imprimir', 'Enviar confirmación por WhatsApp', 'Sí, cancelar', 'Reservas que llegan del sitio web o de Telegram', 'Ver']],
            'rooms' => ['rooms', ['Nueva habitación', 'Estado de limpieza', 'Fuera de servicio', 'Tipos de habitación']],
            'spaces' => ['spaces', ['Nuevo espacio', 'Capacidad máxima', 'Por evento', 'Espacio activo']],
            'space_bookings' => ['space_bookings', ['Nuevo evento', 'Nombre del evento', 'Inicio', 'Fin', 'Cerrar evento', 'Cancelar evento']],
            'seasonal_rates' => ['seasonal_rates', ['Nueva temporada', 'Porcentaje sobre tarifa base', 'Precio fijo por noche (MXN)', 'Todo el hotel']],
            'guests' => ['guests', ['Nuevo huésped', 'Huésped VIP', 'Solo VIP', 'WhatsApp']],
            'payments' => ['payments', ['Registrar pago / devolución', 'Devolución', 'Neto en caja', 'Cobros de reservas']],
            'invoices' => ['invoices', ['Facturas', 'Ingresos', 'Egresos', 'Convertidor rápido', 'Subir XML de ingreso', 'Subir XML de egreso', 'Cargar XML', 'Quitar XML', 'Contabilidad', 'Elegir archivo XML', 'Generar y descargar PDF']],
            'expenses_and_balance' => ['expenses_and_balance', ['Registrar gasto', 'Gastos operativos', 'Utilidad estimada', 'Balance']],
            'staff' => ['staff', ['Nuevo empleado', 'Registrar pago', 'Propina', 'Adelanto']],
            'housekeeping_and_supplies' => ['housekeeping_and_supplies', ['Marcar como limpia', 'Reportar falla', 'Por terminarse', 'Enviar lista de compras por WhatsApp', 'Frigobar', 'Cantidad a comprar']],
            'team_and_roles' => ['team_and_roles', ['Agregar miembro', 'Dueño', 'Encargado', 'Recepcionista', 'Limpieza / Camarista', 'Desactivar']],
            'settings' => ['settings', ['Hora de check-in', 'Zona horaria', 'Política de cancelación', 'Instrucciones para la IA', 'Logo del hotel', 'Guardar logo', 'Quitar logo', 'Integración web', 'Generar API Key', 'Dominios permitidos', 'Modo oscuro']],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('guideContents')]
    public function test_each_guide_topic_names_the_real_buttons_and_fields_of_the_screen(string $topic, array $expected): void
    {
        $section = app(PortalGuideService::class)->getSection($topic);

        foreach ($expected as $text) {
            $this->assertStringContainsString($text, $section, "{$topic} should mention «{$text}»");
        }
    }

    public function test_the_guide_only_offers_sections_the_assistant_can_open(): void
    {
        $guide = (string) file_get_contents(resource_path('ai/portal-guide.md'));
        $sections = app(AiNavigation::class);

        preg_match_all('/para abrir con `navigate_to_section`: (.+)$/m', $guide, $lines);
        $this->assertCount(count($this->guideTopics()), $lines[1]);

        foreach ($lines[1] as $line) {
            preg_match_all('/`([a-z_]+)`/', $line, $keys);
            $this->assertNotEmpty($keys[1]);

            foreach ($keys[1] as $key) {
                $this->assertTrue($sections->exists($key), "«{$key}» is not a section of the allowlist");
            }
        }
    }

    public function test_an_unknown_topic_returns_the_index_of_the_guide(): void
    {
        $index = app(PortalGuideService::class)->getSection('no_existe');

        $this->assertStringStartsWith('Temas disponibles de la guía del portal:', $index);

        foreach ($this->guideTopics() as $topic) {
            $this->assertStringContainsString("- {$topic}: ", $index);
        }

        $this->assertStringContainsString('- seasonal_rates: Cambiar el precio en puentes', $index);
    }

    public function test_the_guide_is_read_once_per_request_and_a_missing_file_is_harmless(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'guide');
        file_put_contents($path, "# Guía\n\r\n## uno\r\nResumen uno.\r\n\r\n1. Paso.\r\n\r\n## dos\r\nResumen dos.\r\n");

        $guide = new PortalGuideService($path);
        $this->assertSame(['uno', 'dos'], $guide->availableTopics());
        $this->assertSame("Resumen uno.\n\n1. Paso.", $guide->getSection('uno'));

        // The file is gone but the sections are already in memory.
        unlink($path);
        $this->assertSame('Resumen dos.', $guide->getSection('dos'));

        $missing = new PortalGuideService($path);
        $this->assertSame([], $missing->availableTopics());
        $this->assertNull($missing->getSection('uno'));

        // The container hands the same instance during one request.
        $this->assertSame(app(PortalGuideService::class), app(PortalGuideService::class));
    }

    public function test_get_portal_help_hands_the_real_section_of_the_guide_to_the_model_and_stores_the_final_answer(): void
    {
        $this->fakeReplies([
            $this->toolReply('get_portal_help', ['topic' => 'seasonal_rates']),
            $this->textReply('1. Ve a Habitaciones, pestaña Temporadas. 2. Pulsa Nueva temporada.'),
        ]);
        $conversation = $this->conversation();

        $reply = app(AiReceptionistService::class)->reply($conversation, '¿Cómo agrego una temporada?', user: $this->owner);

        $this->assertSame('1. Ve a Habitaciones, pestaña Temporadas. 2. Pulsa Nueva temporada.', $reply->message->content);
        $this->assertSame([], $reply->clientActions);

        // The second request to the model carries the tool result with the text of the .md section.
        $section = app(PortalGuideService::class)->getSection('seasonal_rates');
        $requests = Http::recorded();
        $this->assertCount(2, $requests);
        $tool = collect($requests[1][0]->data()['messages'])->firstWhere('role', 'tool');
        $this->assertSame('get_portal_help', $tool['name']);
        $result = json_decode($tool['content'], true);
        $this->assertTrue($result['ok']);
        $this->assertSame('seasonal_rates', $result['topic']);
        $this->assertSame($section, $result['guide']);
        $this->assertStringContainsString('Porcentaje sobre tarifa base', $result['guide']);

        $this->assertSame(
            ['user', 'assistant', 'tool', 'assistant'],
            $conversation->messages()->orderBy('id')->get()->map(fn (AiMessage $message): string => $message->role->value)->all(),
        );
    }

    public function test_the_chat_shows_a_chip_when_the_assistant_consults_the_guide(): void
    {
        $this->fakeReplies([
            $this->toolReply('get_portal_help', ['topic' => 'expenses_and_balance']),
            $this->textReply('1. Menú Caja / Finanzas. 2. Gastos operativos. 3. Registrar gasto.'),
        ]);

        $response = $this->actingAs($this->manager)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => '¿Cómo registro un gasto?'])
            ->assertOk()
            ->assertJsonPath('conversation.timeline.1.type', 'action')
            ->assertJsonPath('conversation.timeline.1.label', 'Consultó la guía del portal')
            ->assertJsonPath('conversation.timeline.1.tone', 'success')
            ->assertJsonPath('conversation.timeline.2.content', '1. Menú Caja / Finanzas. 2. Gastos operativos. 3. Registrar gasto.');

        // The chat shows the chip, never the text of the guide.
        $this->assertStringNotContainsString('Utilidad estimada', $response->getContent());
    }

    public function test_get_portal_help_with_an_unknown_topic_gives_the_index_instead_of_inventing_steps(): void
    {
        $result = $this->runToolAs($this->owner, $this->conversation(), 'get_portal_help', ['topic' => 'facturacion']);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('facturacion', $result['error']);
        $this->assertStringContainsString('- reservations: ', $result['index']);
        $this->assertArrayNotHasKey('guide', $result);

        $this->assertFalse($this->runToolAs($this->owner, $this->conversation(), 'get_portal_help', [])['ok']);
    }

    public function test_the_prompt_and_tools_tell_the_model_to_use_the_guide(): void
    {
        $this->fakeReplies([$this->textReply('Hola')]);
        $this->sendMessage($this->receptionist, $this->conversation(), 'Hola');

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();
            $system = $data['messages'][0]['content'];
            $tools = collect($data['tools'])->keyBy('function.name');

            $this->assertStringContainsString('get_portal_help', $system);
            $this->assertStringContainsString('SIEMPRE get_portal_help', $system);
            $this->assertStringContainsString('que no tiene ese permiso', $system);
            $this->assertStringContainsString('ofrece abrir la sección con navigate_to_section', $system);
            $this->assertSame(
                $this->guideTopics(),
                $tools['get_portal_help']['function']['parameters']['properties']['topic']['enum'],
            );

            return true;
        });
    }

    // Internal assistant: guided tours in the panel

    /**
     * @return array<string, array{string, string}>
     */
    public static function guidedTours(): array
    {
        return [
            'create_reservation' => ['create_reservation', '/app/reservations'],
            'add_guest' => ['add_guest', '/app/guests'],
            'manage_supplies' => ['manage_supplies', '/app/housekeeping?tab=supplies'],
            'add_room' => ['add_room', '/app/rooms'],
            'record_expense' => ['record_expense', '/app/expenses'],
            'cash_shift' => ['cash_shift', '/app/cash-shifts'],
            'cfdi_pdf' => ['cfdi_pdf', '/app/invoices?tab=converter'],
            'public_api' => ['public_api', '/app/settings'],
        ];
    }

    #[DataProvider('guidedTours')]
    public function test_the_owner_can_start_every_guided_tour(string $tour, string $url): void
    {
        $context = new AiToolContext($this->owner);

        $result = app(AiTools::class)->execute($this->conversation(), 'start_guided_tour', json_encode(['tour_id' => $tour]), $context);

        $this->assertTrue($result['ok']);
        $this->assertSame($tour, $result['tour_id']);
        $this->assertSame($url, $result['url']);
        $this->assertSame([['type' => 'start_tour', 'tour_id' => $tour, 'url' => $url]], $context->clientActions);
    }

    public function test_the_widget_receives_the_start_tour_action_and_shows_a_chip(): void
    {
        $this->fakeReplies([
            $this->toolReply('start_guided_tour', ['tour_id' => 'manage_supplies']),
            $this->textReply('Te muestro cómo usar el semáforo de insumos.'),
        ]);

        $this->actingAs($this->manager)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => '¿Cómo cambio el estado de un insumo?'])
            ->assertOk()
            ->assertJsonStructure(['client_actions'])
            ->assertJsonPath('client_actions', [['type' => 'start_tour', 'tour_id' => 'manage_supplies', 'url' => '/app/housekeeping?tab=supplies']])
            ->assertJsonPath('conversation.timeline.1.label', 'Inició una guía paso a paso')
            ->assertJsonPath('conversation.timeline.1.tone', 'success');
    }

    /**
     * @return array<string, array{UserRole, string}>
     */
    public static function toursWithoutAccess(): array
    {
        return [
            'receptionist records an expense' => [UserRole::Receptionist, 'record_expense'],
            'receptionist adds a room' => [UserRole::Receptionist, 'add_room'],
            'housekeeping creates a reservation' => [UserRole::Housekeeping, 'create_reservation'],
            'housekeeping adds a guest' => [UserRole::Housekeeping, 'add_guest'],
            'housekeeping adds a room' => [UserRole::Housekeeping, 'add_room'],
            'housekeeping records an expense' => [UserRole::Housekeeping, 'record_expense'],
            // Only the owner opens the settings screen where the website connection lives.
            'manager connects the website' => [UserRole::Manager, 'public_api'],
            'receptionist connects the website' => [UserRole::Receptionist, 'public_api'],
            'housekeeping connects the website' => [UserRole::Housekeeping, 'public_api'],
            'housekeeping prints an invoice' => [UserRole::Housekeeping, 'cfdi_pdf'],
        ];
    }

    #[DataProvider('toursWithoutAccess')]
    public function test_a_role_without_access_to_the_section_gets_a_clear_message_and_no_tour(UserRole $role, string $tour): void
    {
        $user = User::factory()->for($this->hotelA)->role($role)->create();
        $context = new AiToolContext($user);

        $result = app(AiTools::class)->execute($this->conversation(), 'start_guided_tour', json_encode(['tour_id' => $tour]), $context);

        $this->assertFalse($result['ok']);
        $this->assertSame('Tu rol no tiene acceso a esa sección, así que no se puede iniciar la guía.', $result['error']);
        $this->assertSame([], $context->clientActions);
    }

    public function test_a_receptionist_asking_for_the_expense_tour_gets_no_client_action_in_the_chat(): void
    {
        $this->fakeReplies([
            $this->toolReply('start_guided_tour', ['tour_id' => 'record_expense']),
            $this->textReply('Tu rol no tiene acceso a Gastos.'),
        ]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => '¿Cómo registro un gasto?'])
            ->assertOk()
            ->assertJsonPath('client_actions', [])
            ->assertJsonPath('conversation.timeline.1.label', 'No pudo iniciar la guía')
            ->assertJsonPath('conversation.timeline.1.tone', 'warning');
    }

    public function test_the_roles_that_can_do_the_task_can_start_its_tour(): void
    {
        $tools = app(AiTools::class);
        $conversation = $this->conversation();
        $expectations = [
            [$this->manager, 'record_expense', true],
            [$this->manager, 'add_room', true],
            [$this->receptionist, 'create_reservation', true],
            [$this->receptionist, 'add_guest', true],
            [$this->receptionist, 'manage_supplies', true],
            // The cleaning board and its supplies are open to every role.
            [$this->housekeeper, 'manage_supplies', true],
        ];

        foreach ($expectations as [$user, $tour, $allowed]) {
            $result = $tools->execute($conversation, 'start_guided_tour', json_encode(['tour_id' => $tour]), new AiToolContext($user));

            $this->assertSame($allowed, $result['ok'], "{$user->role->value} / {$tour}");
        }
    }

    public function test_tours_only_accept_ids_of_the_list_and_a_member_of_the_conversations_hotel(): void
    {
        $tools = app(AiTools::class);
        $conversation = $this->conversation();

        foreach (['/app/settings', 'settings', '', 'RECORD_EXPENSE', 'https://example.com'] as $tour) {
            $context = new AiToolContext($this->owner);
            $this->assertFalse($tools->execute($conversation, 'start_guided_tour', json_encode(['tour_id' => $tour]), $context)['ok'], "tour {$tour}");
            $this->assertSame([], $context->clientActions);
        }

        $this->assertFalse($tools->execute($conversation, 'start_guided_tour', '{}', new AiToolContext($this->owner))['ok']);
        $this->assertFalse($tools->execute($conversation, 'start_guided_tour', json_encode(['tour_id' => 'add_guest']), new AiToolContext(null))['ok']);
        $this->assertFalse($tools->execute($conversation, 'start_guided_tour', json_encode(['tour_id' => 'add_guest']), new AiToolContext($this->ownerB))['ok']);
    }

    public function test_a_screen_that_cannot_run_tours_does_not_pretend_to(): void
    {
        $context = new AiToolContext($this->owner, canNavigate: false);

        $result = app(AiTools::class)->execute($this->conversation(), 'start_guided_tour', json_encode(['tour_id' => 'add_guest']), $context);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('guías interactivas', $result['error']);
        $this->assertSame([], $context->clientActions);
    }

    public function test_the_tour_tool_is_offered_with_its_strict_enum_and_the_prompt_explains_it(): void
    {
        $this->fakeReplies([$this->textReply('Hola')]);
        $this->sendMessage($this->owner, $this->conversation(), 'Hola');

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();
            $tools = collect($data['tools'])->keyBy('function.name');

            $this->assertSame(
                ['create_reservation', 'add_guest', 'manage_supplies', 'add_room', 'record_expense', 'cash_shift', 'public_api', 'cfdi_pdf'],
                $tools['start_guided_tour']['function']['parameters']['properties']['tour_id']['enum'],
            );
            $this->assertStringContainsString('start_guided_tour', $data['messages'][0]['content']);

            return true;
        });
    }

    public function test_the_chats_with_guests_never_get_the_tour_tool(): void
    {
        $tools = app(AiTools::class);

        foreach ([AiConversationChannel::Whatsapp, AiConversationChannel::Telegram] as $channel) {
            $conversation = $this->conversation(channel: $channel);
            $this->assertNotContains('start_guided_tour', $tools->availableTools($conversation), $channel->value);

            $result = $tools->execute($conversation, 'start_guided_tour', json_encode(['tour_id' => 'add_guest']), new AiToolContext($this->owner));
            $this->assertFalse($result['ok']);
            $this->assertSame('La herramienta «start_guided_tour» no existe.', $result['error']);
        }

        $internalTelegram = $this->conversation(channel: AiConversationChannel::Telegram);
        $internalTelegram->forceFill(['external_id' => AiConversation::TELEGRAM_STAFF_PREFIX.'12345'])->save();
        $this->assertTrue($internalTelegram->isInternal());
        $this->assertNotContains('start_guided_tour', $tools->availableTools($internalTelegram));
        $this->assertNotContains('navigate_to_section', $tools->availableTools($internalTelegram));
        $this->assertContains('start_guided_tour', $tools->availableTools($this->conversation()));
    }

    public function test_every_tour_of_the_browser_matches_the_server_and_points_at_real_elements(): void
    {
        $registry = (string) file_get_contents(resource_path('js/tours/guidedTours.js'));
        $tours = app(AiGuidedTours::class);

        // Same tour ids in the browser and in the server.
        preg_match_all('/^    ([a-z_]+): \{\n        url: \'([^\']+)\'/m', $registry, $matches, PREG_SET_ORDER);
        $this->assertSame($tours->ids(), array_column($matches, 1));

        // Each tour runs on the page the server opens for it.
        foreach ($matches as [, $id, $url]) {
            $this->assertSame($url, $tours->url($id), $id);
        }

        // Every element a step points at is marked in a page of the panel.
        preg_match_all('/selector: \'\[data-tour="([a-z-]+)"\]\'/', $registry, $selectors);
        $this->assertCount(18, $selectors[1]);
        // The pages of the panel and the components they are made of (a tour can point inside a card or a dialog).
        $pages = collect([...glob(resource_path('js/Pages/App/*/*.vue')), ...glob(resource_path('js/Components/*.vue'))])
            ->map(fn (string $path): string => (string) file_get_contents($path))
            ->implode("\n");

        foreach ($selectors[1] as $name) {
            // Either a plain attribute or a bound one (`:data-tour="index === 0 ? 'name' : undefined"`).
            $this->assertMatchesRegularExpression('/data-tour="'.$name.'"|:data-tour="[^"]*\''.$name.'\'/', $pages, $name);
        }
    }

    public function test_the_portal_guide_tells_the_model_to_start_the_tour_that_matches_the_topic(): void
    {
        $result = $this->runToolAs($this->receptionist, $this->conversation(), 'get_portal_help', ['topic' => 'guests']);

        $this->assertTrue($result['ok']);
        $this->assertSame('add_guest', $result['guided_tour']);
        $this->assertStringContainsString('dar de alta un huésped', $result['message']);
        $this->assertStringContainsString('start_guided_tour con tour_id=add_guest', $result['message']);
    }

    public function test_the_guide_does_not_offer_a_tour_the_role_cannot_use_or_the_topic_does_not_have(): void
    {
        $conversation = $this->conversation();

        // A receptionist cannot create rooms or open the settings; housekeeping staff cannot open the guests section.
        foreach ([[$this->receptionist, 'rooms'], [$this->receptionist, 'settings'], [$this->receptionist, 'expenses_and_balance'], [$this->housekeeper, 'guests']] as [$user, $topic]) {
            $result = $this->runToolAs($user, $conversation, 'get_portal_help', ['topic' => $topic]);

            $this->assertTrue($result['ok'], $topic);
            $this->assertArrayNotHasKey('guided_tour', $result, "{$user->role->value} / {$topic}");
            $this->assertStringNotContainsString('start_guided_tour', $result['message']);
        }

        // Only the owner opens the settings, so only the owner is offered the website tour.
        $this->assertSame('public_api', $this->runToolAs($this->owner, $conversation, 'get_portal_help', ['topic' => 'settings'])['guided_tour']);
        $this->assertArrayNotHasKey('guided_tour', $this->runToolAs($this->manager, $conversation, 'get_portal_help', ['topic' => 'settings']));
        // Owners and managers do get the tours of their sections.
        $this->assertSame('record_expense', $this->runToolAs($this->manager, $conversation, 'get_portal_help', ['topic' => 'expenses_and_balance'])['guided_tour']);
        $this->assertSame('manage_supplies', $this->runToolAs($this->housekeeper, $conversation, 'get_portal_help', ['topic' => 'housekeeping_and_supplies'])['guided_tour']);
    }

    public function test_a_chat_that_cannot_run_tours_never_hears_about_them_in_the_guide(): void
    {
        $telegram = $this->conversation(channel: AiConversationChannel::Telegram);
        $telegram->forceFill(['external_id' => AiConversation::TELEGRAM_STAFF_PREFIX.'12345'])->save();

        $inChat = $this->runToolAs($this->owner, $telegram, 'get_portal_help', ['topic' => 'guests']);
        $withoutScreen = $this->runToolAs($this->owner, $this->conversation(), 'get_portal_help', ['topic' => 'guests'], canNavigate: false);

        foreach ([$inChat, $withoutScreen] as $result) {
            $this->assertTrue($result['ok']);
            $this->assertArrayNotHasKey('guided_tour', $result);
            $this->assertStringNotContainsString('start_guided_tour', $result['message']);
        }
    }

    public function test_asking_how_to_add_a_guest_reads_the_guide_and_then_starts_the_tour(): void
    {
        $this->fakeReplies([
            $this->toolReply('get_portal_help', ['topic' => 'guests']),
            $this->toolReply('start_guided_tour', ['tour_id' => 'add_guest'], 'call_2'),
            $this->textReply('1. Ve a Huéspedes. 2. Pulsa Nuevo huésped. Te lo muestro en pantalla.'),
        ]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => '¿Cómo agrego un huésped?'])
            ->assertOk()
            ->assertJsonPath('client_actions', [['type' => 'start_tour', 'tour_id' => 'add_guest', 'url' => '/app/guests']])
            ->assertJsonPath('conversation.timeline.1.label', 'Consultó la guía del portal')
            ->assertJsonPath('conversation.timeline.2.label', 'Inició una guía paso a paso');

        // The model was told, with the text of the guide, which tour to start.
        $requests = Http::recorded();
        $tool = collect($requests[1][0]->data()['messages'])->firstWhere('role', 'tool');
        $this->assertStringContainsString('start_guided_tour con tour_id=add_guest', json_decode($tool['content'], true)['message']);
        $this->assertStringContainsString('DEBES iniciar también la guía en pantalla', $requests[0][0]->data()['messages'][0]['content']);
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function howToMessages(): array
    {
        return [
            'add guest' => ['¿Cómo agrego un huésped?', 'add_guest'],
            'add guest, other words' => ['como doy de alta a un huesped nuevo', 'add_guest'],
            'guide for a guest' => ['guía para agregar un huésped', 'add_guest'],
            'step by step reservation' => ['Paso a paso para crear una reserva', 'create_reservation'],
            'make a reservation' => ['¿Cómo hago una reserva?', 'create_reservation'],
            'record an expense' => ['¿Cómo registro un gasto?', 'record_expense'],
            'where to add a room' => ['¿Dónde agrego una habitación nueva?', 'add_room'],
            'change a supply' => ['¿Cómo cambio el estado de un insumo?', 'manage_supplies'],
            'traffic light' => ['Enséñame a usar el semáforo de insumos', 'manage_supplies'],
            'connect the website' => ['¿Cómo conecto mi sitio web con Hotelito?', 'public_api'],
            'generate the api key' => ['¿Cómo genero la API key?', 'public_api'],
            'website connection guide' => ['Guía para integrar mi página web', 'public_api'],
            'invoice pdf from xml' => ['¿Cómo genero el PDF de una factura desde su XML?', 'cfdi_pdf'],
            'convert xml to pdf' => ['Enséñame a convertir mi XML en PDF', 'cfdi_pdf'],
            // Orders and other tasks never start a tour.
            'an order, not a question' => ['Crea una reserva para Ana del 5 al 7 de diciembre', null],
            'check-in of a reservation' => ['¿Cómo hago el check-in de una reserva?', null],
            'cancel a reservation' => ['¿Cómo cancelo una reserva?', null],
            'mark a room clean' => ['¿Cómo marco una habitación como limpia?', null],
            'status of the rooms' => ['¿Cómo están las habitaciones hoy?', null],
            'supplies report by email' => ['¿Cómo envío el reporte de insumos por correo?', null],
            'a plain question' => ['¿Cuántos huéspedes hay hoy?', null],
            'a payment' => ['¿Cómo registro un pago?', null],
            'a season' => ['¿Cómo agrego una temporada?', null],
            'check-in time' => ['¿Cómo cambio la hora de check-in?', null],
            'stamping an invoice is not the pdf' => ['¿Cómo genero una factura?', null],
            'a report' => ['¿Cómo genero un reporte?', null],
            'cancellation policy' => ['¿Cómo configuro la política de cancelación?', null],
            'the website of another hotel' => ['¿Cuál es el sitio web del hotel?', null],
        ];
    }

    #[DataProvider('howToMessages')]
    public function test_only_how_to_questions_about_the_five_tasks_match_a_tour(string $message, ?string $expected): void
    {
        $this->assertSame($expected, app(AiGuidedTours::class)->forMessage($message), $message);
    }

    public function test_when_the_model_only_writes_the_steps_the_tour_starts_anyway(): void
    {
        $this->fakeReplies([$this->textReply('1. Ve a Huéspedes. 2. Pulsa Nuevo huésped.'), $this->textReply('Con gusto.')]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => '¿Cómo agrego un huésped?'])
            ->assertOk()
            ->assertJsonPath('client_actions', [['type' => 'start_tour', 'tour_id' => 'add_guest', 'url' => '/app/guests']])
            // The steps first, then the chip of the tour.
            ->assertJsonPath('conversation.timeline.1.content', '1. Ve a Huéspedes. 2. Pulsa Nuevo huésped.')
            ->assertJsonPath('conversation.timeline.2.type', 'action')
            ->assertJsonPath('conversation.timeline.2.label', 'Inició una guía paso a paso')
            ->assertJsonCount(3, 'conversation.timeline');

        // The next message of the conversation still builds a valid history for the model.
        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Gracias'])
            ->assertOk()
            ->assertJsonPath('client_actions', []);
    }

    public function test_the_tour_is_not_started_twice_when_the_model_already_started_it(): void
    {
        $this->fakeReplies([
            $this->toolReply('start_guided_tour', ['tour_id' => 'add_guest']),
            $this->textReply('Te muestro cómo.'),
        ]);

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => '¿Cómo agrego un huésped?'])
            ->assertOk()
            ->assertJsonCount(1, 'client_actions');

        $this->assertSame(1, AiMessage::query()->where('tool_name', 'start_guided_tour')->count());
    }

    public function test_the_safety_net_respects_the_role_and_does_not_start_for_other_messages(): void
    {
        $this->fakeReplies([
            $this->textReply('Tu rol no tiene acceso a Gastos.'),
            $this->textReply('Aquí tienes la reserva.'),
        ]);

        // A receptionist has no access to expenses: only the text, no tour and no error chip.
        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => '¿Cómo registro un gasto?'])
            ->assertOk()
            ->assertJsonPath('client_actions', [])
            ->assertJsonCount(2, 'conversation.timeline');

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Crea una reserva para Ana del 5 al 7 de diciembre'])
            ->assertOk()
            ->assertJsonPath('client_actions', []);

        $this->assertSame(0, AiMessage::query()->where('tool_name', 'start_guided_tour')->count());
    }

    public function test_the_safety_net_never_runs_in_chats_without_a_screen(): void
    {
        $this->fakeReplies([$this->textReply('1. Ve a Huéspedes.'), $this->textReply('1. Ve a Huéspedes.')]);
        $service = app(AiReceptionistService::class);

        $withoutScreen = $service->reply($this->conversation(), '¿Cómo agrego un huésped?', user: $this->owner, canNavigate: false);
        $telegram = $this->conversation(channel: AiConversationChannel::Telegram);
        $telegram->forceFill(['external_id' => AiConversation::TELEGRAM_STAFF_PREFIX.'12345'])->save();
        $inTelegram = $service->reply($telegram, '¿Cómo agrego un huésped?', user: $this->owner, canNavigate: false);

        $this->assertSame([], $withoutScreen->clientActions);
        $this->assertSame([], $inTelegram->clientActions);
        $this->assertSame(0, AiMessage::query()->where('role', AiMessageRole::Tool)->count());
    }

    // list_space_bookings tool

    public function test_list_space_bookings_is_available_in_internal_panel_chat(): void
    {
        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertArrayHasKey('bookings', $result);
    }

    public function test_list_space_bookings_is_not_available_in_guest_whatsapp(): void
    {
        $result = $this->runTool($this->conversation(channel: AiConversationChannel::Whatsapp), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertFalse($result['ok']);
        $this->assertArrayHasKey('error', $result);
    }

    public function test_list_space_bookings_is_not_available_in_guest_telegram(): void
    {
        $result = $this->runTool($this->conversation(channel: AiConversationChannel::Telegram), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertFalse($result['ok']);
        $this->assertArrayHasKey('error', $result);
    }

    public function test_list_space_bookings_returns_empty_when_no_bookings(): void
    {
        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertSame([], $result['bookings']);
        $this->assertSame(0, $result['total_count']);
        $this->assertArrayHasKey('message', $result);
    }

    public function test_list_space_bookings_returns_bookings_filtered_by_hotel(): void
    {
        $space = Space::factory()->for($this->hotelA)->create(['name' => 'Salón Los Arcos']);
        $booking = SpaceBooking::factory()->for($space)->for($this->hotelA)->create([
            'event_name' => 'Boda de Ana y Carlos',
            'event_date' => '2026-12-15',
            'start_time' => '18:00:00',
            'end_time' => '23:00:00',
            'client_name' => 'Ana García',
            'client_phone' => '+52 55 1234 5678',
            'guests_count' => 50,
            'total_amount' => 5000.00,
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        // Create payment directly using factory to handle hotel_id properly
        $payment = SpaceBookingPayment::factory()
            ->for($booking, 'spaceBooking')
            ->for($this->hotelA, 'hotel')
            ->create(['amount' => 2000.00]);

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertCount(1, $result['bookings']);
        $this->assertSame(1, $result['total_count']);

        $event = $result['bookings'][0];
        $this->assertSame($booking->id, $event['id']);
        $this->assertSame('Boda de Ana y Carlos', $event['event_name']);
        $this->assertSame('Salón Los Arcos', $event['space_name']);
        $this->assertSame('15/12/2026', $event['event_date']);
        $this->assertSame('18:00', $event['start_time']);
        $this->assertSame('23:00', $event['end_time']);
        $this->assertSame('Ana García', $event['client_name']);
        $this->assertSame('+52 55 1234 5678', $event['client_phone']);
        $this->assertSame(50, $event['guests_count']);
        $this->assertSame('Confirmado', $event['status']);
        $this->assertSame(5000.0, $event['total_amount']);
        $this->assertSame(2000.0, $event['paid_amount']);
        $this->assertSame(3000.0, $event['balance_due']);
    }

    public function test_list_space_bookings_respects_hotel_isolation(): void
    {
        $spaceA = Space::factory()->for($this->hotelA)->create();
        $spaceB = Space::factory()->for($this->hotelB)->create();
        SpaceBooking::factory()->for($spaceA)->for($this->hotelA)->create();
        SpaceBooking::factory()->for($spaceB)->for($this->hotelB)->create();

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['total_count']);
        $this->assertCount(1, $result['bookings']);
    }

    public function test_list_space_bookings_filters_by_date_range(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => '2026-11-20']);
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => '2026-12-15']);
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => '2027-01-10']);

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
        ]);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['total_count']);
        $this->assertCount(1, $result['bookings']);
        $this->assertSame('15/12/2026', $result['bookings'][0]['event_date']);
    }

    public function test_list_space_bookings_filters_by_status(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['status' => SpaceBookingStatus::Pending]);
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['status' => SpaceBookingStatus::Confirmed]);
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['status' => SpaceBookingStatus::Completed]);

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, ['status' => 'confirmed']);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['total_count']);
        $this->assertCount(1, $result['bookings']);
        $this->assertSame('Confirmado', $result['bookings'][0]['status']);
    }

    public function test_list_space_bookings_filters_by_space_id(): void
    {
        $space1 = Space::factory()->for($this->hotelA)->create();
        $space2 = Space::factory()->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space1)->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space2)->for($this->hotelA)->create();

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, ['space_id' => $space1->id]);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['total_count']);
        $this->assertCount(1, $result['bookings']);
        $this->assertSame($space1->name, $result['bookings'][0]['space_name']);
    }

    public function test_list_space_bookings_respects_maximum_results(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        for ($i = 0; $i < 25; $i++) {
            SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => now()->addDays($i)]);
        }

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertSame(25, $result['total_count']);
        $this->assertCount(20, $result['bookings']);
    }

    public function test_list_space_bookings_orders_by_date_and_time(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => '2026-12-15', 'start_time' => '20:00:00']);
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => '2026-12-15', 'start_time' => '18:00:00']);
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => '2026-12-14', 'start_time' => '19:00:00']);

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertCount(3, $result['bookings']);
        $this->assertSame('14/12/2026', $result['bookings'][0]['event_date']);
        $this->assertSame('15/12/2026', $result['bookings'][1]['event_date']);
        $this->assertSame('18:00', $result['bookings'][1]['start_time']);
        $this->assertSame('15/12/2026', $result['bookings'][2]['event_date']);
        $this->assertSame('20:00', $result['bookings'][2]['start_time']);
    }

    public function test_list_space_bookings_requires_valid_date_format(): void
    {
        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, ['date_from' => '15/12/2026']);

        $this->assertFalse($result['ok']);
        $this->assertArrayHasKey('error', $result);
    }

    public function test_list_space_bookings_requires_valid_status(): void
    {
        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, ['status' => 'invalid_status']);

        $this->assertFalse($result['ok']);
        $this->assertArrayHasKey('error', $result);
    }

    public function test_list_space_bookings_requires_date_from_before_date_to(): void
    {
        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, [
            'date_from' => '2026-12-31',
            'date_to' => '2026-12-01',
        ]);

        $this->assertFalse($result['ok']);
        $this->assertArrayHasKey('error', $result);
    }

    // Role-based access tests

    public function test_list_space_bookings_is_available_for_owner(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create();

        $result = $this->runToolAs($this->owner, $this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertCount(1, $result['bookings']);
    }

    public function test_list_space_bookings_is_available_for_manager(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create();

        $result = $this->runToolAs($this->manager, $this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertCount(1, $result['bookings']);
    }

    public function test_list_space_bookings_is_available_for_receptionist(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create();

        $result = $this->runToolAs($this->receptionist, $this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertCount(1, $result['bookings']);
    }

    public function test_list_space_bookings_is_not_available_for_housekeeping(): void
    {
        // Housekeeping cannot access the AI receptionist module at all (HTTP 403)
        // So we don't test tool access, we test module access
        Http::fake();
        $conversation = $this->conversation();
        $this->actingAs($this->housekeeper)
            ->get(route('app.ai-receptionist.index'))
            ->assertForbidden();
    }

    // Telegram internal staff mode tests

    public function test_list_space_bookings_is_available_in_telegram_internal_staff_mode(): void
    {
        $conversation = $this->conversation(channel: AiConversationChannel::Telegram);
        $conversation->forceFill(['external_id' => AiConversation::TELEGRAM_STAFF_PREFIX.'12345'])->save();

        $this->assertTrue($conversation->isInternal());

        $space = Space::factory()->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create();

        $result = $this->runTool($conversation, AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertCount(1, $result['bookings']);
    }

    // Response format validation tests

    public function test_list_space_bookings_response_includes_all_required_fields(): void
    {
        $space = Space::factory()->for($this->hotelA)->create(['name' => 'Salón Especial']);
        $booking = SpaceBooking::factory()->for($space)->for($this->hotelA)->create([
            'event_name' => 'Fiesta de Graduación',
            'event_date' => '2026-12-20',
            'start_time' => '19:00:00',
            'end_time' => '22:30:00',
            'client_name' => 'Juan Pérez',
            'client_phone' => '55 1111 2222',
            'guests_count' => 100,
            'total_amount' => 8000.00,
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        SpaceBookingPayment::factory()
            ->for($booking, 'spaceBooking')
            ->for($this->hotelA, 'hotel')
            ->create(['amount' => 4000.00]);

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertCount(1, $result['bookings']);

        $event = $result['bookings'][0];

        // All required fields must be present
        $this->assertArrayHasKey('id', $event);
        $this->assertArrayHasKey('event_name', $event);
        $this->assertArrayHasKey('space_name', $event);
        $this->assertArrayHasKey('event_date', $event);
        $this->assertArrayHasKey('start_time', $event);
        $this->assertArrayHasKey('end_time', $event);
        $this->assertArrayHasKey('client_name', $event);
        $this->assertArrayHasKey('client_phone', $event);
        $this->assertArrayHasKey('guests_count', $event);
        $this->assertArrayHasKey('status', $event);
        $this->assertArrayHasKey('total_amount', $event);
        $this->assertArrayHasKey('paid_amount', $event);
        $this->assertArrayHasKey('balance_due', $event);

        // Verify field values and formatting
        $this->assertSame($booking->id, $event['id']);
        $this->assertSame('Fiesta de Graduación', $event['event_name']);
        $this->assertSame('Salón Especial', $event['space_name']);
        $this->assertSame('20/12/2026', $event['event_date']);
        $this->assertSame('19:00', $event['start_time']);
        $this->assertSame('22:30', $event['end_time']);
        $this->assertSame('Juan Pérez', $event['client_name']);
        $this->assertSame('55 1111 2222', $event['client_phone']);
        $this->assertSame(100, $event['guests_count']);
        $this->assertSame('Confirmado', $event['status']);
        $this->assertSame(8000.0, $event['total_amount']);
        $this->assertSame(4000.0, $event['paid_amount']);
        $this->assertSame(4000.0, $event['balance_due']);
    }

    public function test_list_space_bookings_response_includes_currency(): void
    {
        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertArrayHasKey('currency', $result);
        $this->assertSame('MXN', $result['currency']);
    }

    public function test_list_space_bookings_calculates_balance_due_correctly(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        $booking1 = SpaceBooking::factory()->for($space)->for($this->hotelA)->create([
            'total_amount' => 1000.00,
        ]);
        // No payments, full balance due
        $booking2 = SpaceBooking::factory()->for($space)->for($this->hotelA)->create([
            'total_amount' => 2000.00,
        ]);
        SpaceBookingPayment::factory()
            ->for($booking2, 'spaceBooking')
            ->for($this->hotelA, 'hotel')
            ->create(['amount' => 1500.00]);
        // Partial payment, some balance due
        $booking3 = SpaceBooking::factory()->for($space)->for($this->hotelA)->create([
            'total_amount' => 3000.00,
        ]);
        SpaceBookingPayment::factory()
            ->for($booking3, 'spaceBooking')
            ->for($this->hotelA, 'hotel')
            ->create(['amount' => 3000.00]);
        // Fully paid, zero balance due

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertCount(3, $result['bookings']);

        $this->assertSame(1000.0, $result['bookings'][0]['balance_due']);
        $this->assertSame(500.0, $result['bookings'][1]['balance_due']);
        $this->assertSame(0.0, $result['bookings'][2]['balance_due']);
    }

    // Edge cases

    public function test_list_space_bookings_with_all_cancelled_bookings_shows_them(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['status' => SpaceBookingStatus::Cancelled]);
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['status' => SpaceBookingStatus::Cancelled]);

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        // All bookings are returned by default (no status filter)
        $this->assertTrue($result['ok']);
        $this->assertSame(2, $result['total_count']);
        $this->assertCount(2, $result['bookings']);
        $this->assertSame('Cancelado', $result['bookings'][0]['status']);
        $this->assertSame('Cancelado', $result['bookings'][1]['status']);
    }

    public function test_list_space_bookings_returns_empty_message_when_no_bookings_exist(): void
    {
        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertSame([], $result['bookings']);
        $this->assertSame(0, $result['total_count']);
        $this->assertStringContainsString('eventos', strtolower($result['message']));
    }

    public function test_list_space_bookings_with_invalid_space_id_returns_empty(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create();

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, ['space_id' => 99999]);

        $this->assertTrue($result['ok']);
        $this->assertSame([], $result['bookings']);
        $this->assertSame(0, $result['total_count']);
    }

    // Combined filters

    public function test_list_space_bookings_combines_date_range_and_status_filters(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create([
            'event_date' => '2026-12-05',
            'status' => SpaceBookingStatus::Pending,
        ]);
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create([
            'event_date' => '2026-12-15',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create([
            'event_date' => '2026-12-25',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, [
            'date_from' => '2026-12-10',
            'date_to' => '2026-12-20',
            'status' => 'confirmed',
        ]);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['total_count']);
        $this->assertCount(1, $result['bookings']);
        $this->assertSame('15/12/2026', $result['bookings'][0]['event_date']);
        $this->assertSame('Confirmado', $result['bookings'][0]['status']);
    }

    public function test_list_space_bookings_combines_all_filters(): void
    {
        $space1 = Space::factory()->for($this->hotelA)->create();
        $space2 = Space::factory()->for($this->hotelA)->create();

        SpaceBooking::factory()->for($space1)->for($this->hotelA)->create([
            'event_date' => '2026-12-15',
            'status' => SpaceBookingStatus::Confirmed,
        ]);
        SpaceBooking::factory()->for($space2)->for($this->hotelA)->create([
            'event_date' => '2026-12-15',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
            'status' => 'confirmed',
            'space_id' => $space1->id,
        ]);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['total_count']);
        $this->assertCount(1, $result['bookings']);
        $this->assertSame($space1->name, $result['bookings'][0]['space_name']);
    }

    // Default date range tests

    public function test_list_space_bookings_uses_default_date_range_today_to_plus_30_days(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();

        // Before today - should not be included
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => '2026-11-20']);

        // Today - should be included
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => '2026-11-28']);

        // 30 days from now - should be included
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => '2026-12-28']);

        // Beyond 30 days - should not be included
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => '2026-12-29']);

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertSame(2, $result['total_count']);
        $this->assertCount(2, $result['bookings']);
    }

    // Multiple payments test

    public function test_list_space_bookings_sums_all_payments_for_balance(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        $booking = SpaceBooking::factory()->for($space)->for($this->hotelA)->create([
            'total_amount' => 5000.00,
        ]);

        // Multiple payments
        SpaceBookingPayment::factory()
            ->for($booking, 'spaceBooking')
            ->for($this->hotelA, 'hotel')
            ->create(['amount' => 1500.00]);
        SpaceBookingPayment::factory()
            ->for($booking, 'spaceBooking')
            ->for($this->hotelA, 'hotel')
            ->create(['amount' => 2000.00]);
        SpaceBookingPayment::factory()
            ->for($booking, 'spaceBooking')
            ->for($this->hotelA, 'hotel')
            ->create(['amount' => 500.00]);

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, []);

        $this->assertTrue($result['ok']);
        $this->assertCount(1, $result['bookings']);

        $event = $result['bookings'][0];
        $this->assertSame(4000.0, $event['paid_amount']);
        $this->assertSame(1000.0, $event['balance_due']);
    }

    // Null date parameters test

    public function test_list_space_bookings_accepts_only_date_from(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => '2026-12-05']);
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => '2026-12-20']);

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, ['date_from' => '2026-12-10']);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['total_count']);
        $this->assertSame('20/12/2026', $result['bookings'][0]['event_date']);
    }

    public function test_list_space_bookings_accepts_only_date_to(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => '2026-12-05']);
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create(['event_date' => '2026-12-20']);

        $result = $this->runTool($this->conversation(), AiTools::LIST_SPACE_BOOKINGS, ['date_to' => '2026-12-10']);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['total_count']);
        $this->assertSame('05/12/2026', $result['bookings'][0]['event_date']);
    }

    // check_space_availability tests

    public function test_check_space_availability_returns_catalog_without_dates(): void
    {
        $space1 = Space::factory()->for($this->hotelA)->create(['name' => 'Salón Los Arcos', 'capacity' => 50, 'base_price' => 2500]);
        $space2 = Space::factory()->for($this->hotelA)->create(['name' => 'Jardín Bugambilia', 'capacity' => 100, 'base_price' => 3500]);
        Space::factory()->for($this->hotelA)->create(['is_active' => false]);

        $result = $this->runTool($this->conversation(), AiTools::CHECK_SPACE_AVAILABILITY, []);

        $this->assertTrue($result['ok']);
        $this->assertSame('catalog', $result['mode']);
        $this->assertCount(2, $result['spaces']);

        // Find spaces by name since they're sorted alphabetically
        $names = array_column($result['spaces'], 'name');
        $this->assertContains('Salón Los Arcos', $names);
        $this->assertContains('Jardín Bugambilia', $names);

        $salon = collect($result['spaces'])->firstWhere('name', 'Salón Los Arcos');
        $this->assertSame(50, $salon['capacity']);
        $this->assertSame(2500.0, $salon['base_price']);
    }

    public function test_check_space_availability_with_dates_marks_available_unavailable(): void
    {
        $space = Space::factory()->for($this->hotelA)->create(['name' => 'Salón Eventos', 'capacity' => 100, 'base_price' => 5000]);
        // Booking 14:00-20:00 on 2026-12-15, confirmed
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create([
            'event_date' => '2026-12-15',
            'start_time' => '14:00:00',
            'end_time' => '20:00:00',
            'status' => SpaceBookingStatus::Confirmed,
        ]);

        // Check 09:00-13:00 (before) - should be available
        $result = $this->runTool($this->conversation(), AiTools::CHECK_SPACE_AVAILABILITY, [
            'event_date' => '2026-12-15',
            'start_time' => '09:00',
            'end_time' => '13:00',
        ]);

        $this->assertTrue($result['ok']);
        $this->assertSame('availability', $result['mode']);
        $this->assertCount(1, $result['spaces']);
        $this->assertTrue($result['spaces'][0]['available']);

        // Check 16:00-22:00 (overlaps) - should be unavailable
        $result = $this->runTool($this->conversation(), AiTools::CHECK_SPACE_AVAILABILITY, [
            'event_date' => '2026-12-15',
            'start_time' => '16:00',
            'end_time' => '22:00',
        ]);

        $this->assertTrue($result['ok']);
        $this->assertFalse($result['spaces'][0]['available']);
    }

    public function test_check_space_availability_ignores_cancelled_bookings(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();
        SpaceBooking::factory()->for($space)->for($this->hotelA)->create([
            'event_date' => '2026-12-15',
            'start_time' => '14:00:00',
            'end_time' => '20:00:00',
            'status' => SpaceBookingStatus::Cancelled,
        ]);

        $result = $this->runTool($this->conversation(), AiTools::CHECK_SPACE_AVAILABILITY, [
            'event_date' => '2026-12-15',
            'start_time' => '16:00',
            'end_time' => '22:00',
        ]);

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['spaces'][0]['available']);
    }

    public function test_check_space_availability_filters_by_guest_count(): void
    {
        Space::factory()->for($this->hotelA)->create(['name' => 'Sala Pequeña', 'capacity' => 30]);
        Space::factory()->for($this->hotelA)->create(['name' => 'Salón Grande', 'capacity' => 150]);

        $result = $this->runTool($this->conversation(), AiTools::CHECK_SPACE_AVAILABILITY, ['guests_count' => 100]);

        $this->assertTrue($result['ok']);
        $this->assertCount(1, $result['spaces']);
        $this->assertSame('Salón Grande', $result['spaces'][0]['name']);
    }

    public function test_check_space_availability_calculates_per_hour_pricing(): void
    {
        $space = Space::factory()->for($this->hotelA)->create([
            'pricing_type' => SpacePricingType::PerHour,
            'base_price' => 100,
        ]);

        $result = $this->runTool($this->conversation(), AiTools::CHECK_SPACE_AVAILABILITY, [
            'event_date' => '2026-12-15',
            'start_time' => '10:00',
            'end_time' => '14:00',
        ]);

        $this->assertTrue($result['ok']);
        $this->assertSame(400.0, $result['spaces'][0]['estimated_price']); // 100 * 4 hours
    }

    public function test_check_space_availability_calculates_per_event_pricing(): void
    {
        $space = Space::factory()->for($this->hotelA)->create([
            'pricing_type' => SpacePricingType::PerEvent,
            'base_price' => 2500,
        ]);

        $result = $this->runTool($this->conversation(), AiTools::CHECK_SPACE_AVAILABILITY, [
            'event_date' => '2026-12-15',
            'start_time' => '10:00',
            'end_time' => '14:00',
        ]);

        $this->assertTrue($result['ok']);
        $this->assertSame(2500.0, $result['spaces'][0]['estimated_price']);
    }

    public function test_check_space_availability_respects_hotel_isolation(): void
    {
        $spaceA = Space::factory()->for($this->hotelA)->create(['name' => 'Salón A']);
        $spaceB = Space::factory()->for($this->hotelB)->create(['name' => 'Salón B']);

        $result = $this->runTool($this->conversation(), AiTools::CHECK_SPACE_AVAILABILITY, []);

        $this->assertTrue($result['ok']);
        $this->assertCount(1, $result['spaces']);
        $this->assertSame('Salón A', $result['spaces'][0]['name']);
    }

    public function test_check_space_availability_validates_end_time_greater_than_start_time(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();

        $result = $this->runTool($this->conversation(), AiTools::CHECK_SPACE_AVAILABILITY, [
            'event_date' => '2026-12-15',
            'start_time' => '20:00',
            'end_time' => '14:00',
        ]);

        $this->assertFalse($result['ok']);
        $this->assertArrayHasKey('error', $result);
    }

    public function test_check_space_availability_requires_times_with_event_date(): void
    {
        $space = Space::factory()->for($this->hotelA)->create();

        $result = $this->runTool($this->conversation(), AiTools::CHECK_SPACE_AVAILABILITY, [
            'event_date' => '2026-12-15',
        ]);

        $this->assertFalse($result['ok']);
        $this->assertArrayHasKey('error', $result);
    }

    public function test_check_space_availability_in_guest_mode_works(): void
    {
        $space = Space::factory()->for($this->hotelA)->create(['name' => 'Salón Eventos']);

        $result = app(AiTools::class)->execute(
            $this->conversation(channel: AiConversationChannel::Telegram),
            AiTools::CHECK_SPACE_AVAILABILITY,
            json_encode([])
        );

        $this->assertTrue($result['ok']);
        $this->assertCount(1, $result['spaces']);
        $this->assertSame('Salón Eventos', $result['spaces'][0]['name']);
    }

    public function test_check_space_availability_respects_max_results(): void
    {
        for ($i = 0; $i < 25; $i++) {
            Space::factory()->for($this->hotelA)->create();
        }

        $result = $this->runTool($this->conversation(), AiTools::CHECK_SPACE_AVAILABILITY, []);

        $this->assertTrue($result['ok']);
        $this->assertCount(20, $result['spaces']);
    }
}
