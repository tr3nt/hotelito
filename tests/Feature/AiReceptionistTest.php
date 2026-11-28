<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AiConversationChannel;
use App\Enums\AiConversationStatus;
use App\Enums\AiMessageRole;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Ai\AiTools;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_the_request_to_openrouter_carries_the_hotel_prompt_and_the_tools(): void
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
                ['check_availability', 'create_pending_reservation', 'handoff_to_human'],
                array_column(array_column($data['tools'], 'function'), 'name'),
            );

            foreach ([
                'Posada Los Arcos', 'Real de Catorce', 'San Luis Potosí', 'Calle Constitución 24', '+52 488 123 4567',
                '28/11/2026', '2026-11-28', '15:00', '12:00', 'Cancelación gratuita hasta 3 días antes.',
                'No se permite fumar', 'Aceptamos mascotas pequeñas con costo de $200 MXN.',
                'Habitación Estándar', 'hasta 2 personas', '950.00 MXN', 'Suite Los Arcos', '1,650.00 MXN',
            ] as $expected) {
                $this->assertStringContainsString($expected, $system['content']);
            }

            // Inactive room types and other hotels' catalog never reach the prompt.
            $this->assertStringNotContainsString('Tipo Retirado', $system['content']);
            $this->assertStringNotContainsString('Casa Bugambilia', $system['content']);

            return true;
        });
    }

    public function test_the_message_is_required_and_has_a_maximum_length(): void
    {
        Http::fake();
        $conversation = $this->conversation();

        $this->sendMessage($this->owner, $conversation, '   ')->assertSessionHasErrors(['message' => 'Escribe un mensaje para la recepcionista.']);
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
        $this->assertStringContainsString('recepcionista IA', $reservation->notes);

        $result = json_decode(AiMessage::query()->where('role', AiMessageRole::Tool)->firstOrFail()->content, true, flags: JSON_THROW_ON_ERROR);

        $this->assertTrue($result['ok']);
        $this->assertSame($reservation->code, $result['reservation_code']);
        $this->assertMatchesRegularExpression('/^RES-\d{4}$/', $result['reservation_code']);
        $this->assertSame('$1,900.00 MXN', $result['total_formatted']);
        $this->assertSame('$1,900.00 MXN', $result['balance_formatted']);
        $this->assertSame('Pendiente', $result['status']);

        $this->assertSame('Lucía Ramírez', $conversation->fresh()->guest_name);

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

        $this->assertSame(ReservationSource::Whatsapp, Reservation::query()->where('room_id', $this->room102->id)->firstOrFail()->source);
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
        $conversation = $this->conversation();

        $this->sendMessage($this->receptionist, $conversation, 'Quiero hablar con alguien')->assertSessionHasNoErrors();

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
            ->assertJsonValidationErrors(['message' => 'Esta conversación ya no está activa, así que no se pueden enviar más mensajes. Inicia una nueva conversación de prueba.']);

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
            ->assertSessionHas('error', 'Falta configurar la llave de OpenRouter (OPENROUTER_API_KEY) para que la recepcionista IA pueda responder.');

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
            ->assertSessionHas('success', 'Guardamos las instrucciones para la recepcionista IA.');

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
}
