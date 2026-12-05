<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AiConversationChannel;
use App\Enums\AiConversationStatus;
use App\Enums\AiMessageRole;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\SupplyStatus;
use App\Enums\UserRole;
use App\Exceptions\OpenRouterException;
use App\Exceptions\TelegramException;
use App\Jobs\ProcessIncomingTelegramUpdateJob;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Supply;
use App\Models\User;
use App\Services\Ai\AiReceptionistService;
use App\Services\Telegram\TelegramBotClient;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TelegramBotTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN_A = '111111111:AAF-token_of_hotel_a_abcdefghijklmnop';

    private const TOKEN_B = '222222222:AAF-token_of_hotel_b_abcdefghijklmnop';

    private const SECRET_A = 'secret-of-hotel-a-0123456789abcdef';

    private const SECRET_B = 'secret-of-hotel-b-0123456789abcdef';

    private const GUEST_CHAT = 555000111;

    private const OWNER_CHAT = '1001';

    private const MANAGER_CHAT = '1002';

    private const RECEPTIONIST_CHAT = '1003';

    private const HOUSEKEEPER_CHAT = '1004';

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $owner;

    private User $manager;

    private User $receptionist;

    private User $housekeeper;

    private User $ownerB;

    private RoomType $standard;

    private Room $room101;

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
            'whatsapp' => '+52 488 123 4567',
            'telegram_enabled' => true,
            'telegram_bot_token' => self::TOKEN_A,
            'telegram_webhook_secret' => self::SECRET_A,
        ]);
        $this->hotelB = Hotel::factory()->create([
            'name' => 'Hotel Boutique Casa Bugambilia',
            'telegram_enabled' => true,
            'telegram_bot_token' => self::TOKEN_B,
            'telegram_webhook_secret' => self::SECRET_B,
        ]);

        $this->owner = $this->member($this->hotelA, UserRole::Owner, self::OWNER_CHAT);
        $this->manager = $this->member($this->hotelA, UserRole::Manager, self::MANAGER_CHAT);
        $this->receptionist = $this->member($this->hotelA, UserRole::Receptionist, self::RECEPTIONIST_CHAT);
        $this->housekeeper = $this->member($this->hotelA, UserRole::Housekeeping, self::HOUSEKEEPER_CHAT);
        $this->ownerB = $this->member($this->hotelB, UserRole::Owner);

        $this->standard = RoomType::factory()->for($this->hotelA)->create(['name' => 'Habitación Estándar', 'base_price' => 950, 'max_guests' => 2]);
        $this->room101 = Room::factory()->for($this->hotelA)->create(['room_type_id' => $this->standard->id, 'name' => '101']);
    }

    private function member(Hotel $hotel, UserRole $role, ?string $chatId = null): User
    {
        return User::factory()->for($hotel)->role($role)->create(['telegram_chat_id' => $chatId]);
    }

    // Helpers

    /**
     * @return array<string, mixed>
     */
    private function update(int $updateId = 9001, int|string $chatId = self::GUEST_CHAT, ?string $text = 'Hola, ¿tienen habitación?', string $chatType = 'private'): array
    {
        $message = [
            'message_id' => 77,
            'from' => ['id' => (int) $chatId, 'is_bot' => false, 'first_name' => 'Lucía', 'last_name' => 'Ramírez', 'username' => 'lucia_r'],
            'chat' => ['id' => (int) $chatId, 'type' => $chatType, 'first_name' => 'Lucía'],
            'date' => 1790000000,
        ];

        if ($text !== null) {
            $message['text'] = $text;
        } else {
            $message['sticker'] = ['file_id' => 'abc'];
        }

        return ['update_id' => $updateId, 'message' => $message];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function receive(Hotel $hotel, array $payload, ?string $secret = null): TestResponse
    {
        $secret ??= $hotel->is($this->hotelB) ? self::SECRET_B : self::SECRET_A;

        return $this->postJson(route('webhooks.telegram.receive', $hotel), $payload, ['X-Telegram-Bot-Api-Secret-Token' => $secret]);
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
    private function toolReply(string $name, array $arguments = [], string $id = 'call_1'): array
    {
        return ['choices' => [['message' => [
            'role' => 'assistant',
            'content' => null,
            'tool_calls' => [['id' => $id, 'type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode($arguments)]]],
        ]]]];
    }

    /**
     * Fake OpenRouter with the given replies in order and Telegram with a successful answer for everything.
     *
     * @param  list<array<string, mixed>>  $openRouterReplies
     */
    private function fakeApis(array $openRouterReplies = []): void
    {
        $sequence = Http::sequence();

        foreach ($openRouterReplies as $reply) {
            $sequence->push($reply);
        }

        Http::fake([
            'openrouter.ai/*' => $sequence,
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);
    }

    /**
     * @return list<array{token: string, chat_id: string, text: string}>
     */
    private function telegramMessages(): array
    {
        return collect(Http::recorded())
            ->map(fn (array $pair): Request => $pair[0])
            ->filter(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.telegram.org/bot') && str_ends_with($request->url(), '/sendMessage'))
            ->map(fn (Request $request): array => [
                'token' => substr(explode('/', $request->url())[3], 3),
                'chat_id' => (string) $request['chat_id'],
                'text' => (string) $request['text'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<Request>
     */
    private function openRouterRequests(): array
    {
        return collect(Http::recorded())
            ->map(fn (array $pair): Request => $pair[0])
            ->filter(fn (Request $request): bool => str_contains($request->url(), 'openrouter.ai'))
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function toolNamesOf(Request $request): array
    {
        return array_column(array_column($request->data()['tools'] ?? [], 'function'), 'name');
    }

    /**
     * The result a tool gave to the model, read from the last request sent to OpenRouter.
     *
     * @return array<string, mixed>
     */
    private function lastToolResult(): array
    {
        $messages = collect($this->openRouterRequests())->last()->data()['messages'];
        $tool = collect($messages)->last(fn (array $message): bool => $message['role'] === 'tool');

        return json_decode($tool['content'], true, flags: JSON_THROW_ON_ERROR);
    }

    // The webhook

    /**
     * @return array<string, array{?string}>
     */
    public static function invalidSecrets(): array
    {
        return [
            'without the header' => [null],
            'empty header' => [''],
            'wrong secret' => ['not-the-secret'],
            'the secret of another hotel' => [self::SECRET_B],
        ];
    }

    #[DataProvider('invalidSecrets')]
    public function test_the_webhook_rejects_a_missing_or_wrong_secret(?string $secret): void
    {
        Http::fake();
        Queue::fake();

        $headers = $secret === null ? [] : ['X-Telegram-Bot-Api-Secret-Token' => $secret];

        $this->postJson(route('webhooks.telegram.receive', $this->hotelA), $this->update(), $headers)->assertForbidden();

        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_the_webhook_rejects_hotels_that_cannot_receive_updates_with_the_same_403(): void
    {
        Http::fake();
        Queue::fake();

        $this->hotelA->update(['telegram_enabled' => false]);
        $this->receive($this->hotelA, $this->update())->assertForbidden();

        $this->hotelA->update(['telegram_enabled' => true, 'is_active' => false]);
        $this->receive($this->hotelA, $this->update())->assertForbidden();

        $this->hotelA->update(['is_active' => true]);
        $this->hotelA->forceFill(['telegram_webhook_secret' => null])->save();
        $this->receive($this->hotelA, $this->update(), '')->assertForbidden();

        $this->postJson('/webhooks/telegram/99999', $this->update(), ['X-Telegram-Bot-Api-Secret-Token' => self::SECRET_A])->assertForbidden();

        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_a_valid_message_is_queued_and_answered_with_200_right_away(): void
    {
        Queue::fake();

        $this->receive($this->hotelA, $this->update(updateId: 9002, chatId: 4242, text: 'Hola'))->assertOk();

        Queue::assertPushed(ProcessIncomingTelegramUpdateJob::class, fn (ProcessIncomingTelegramUpdateJob $job): bool => $job->hotelId === $this->hotelA->id
            && $job->chatId === '4242'
            && $job->updateId === '9002'
            && $job->text === 'Hola'
            && $job->contactName === 'Lucía Ramírez');
    }

    public function test_updates_without_a_private_text_chat_message_are_acknowledged_and_ignored(): void
    {
        Queue::fake();

        $this->receive($this->hotelA, ['update_id' => 1, 'edited_message' => $this->update()['message']])->assertOk();
        $this->receive($this->hotelA, ['update_id' => 2, 'callback_query' => ['id' => 'x']])->assertOk();
        $this->receive($this->hotelA, $this->update(updateId: 3, chatId: -100123, chatType: 'supergroup'))->assertOk();
        $this->receive($this->hotelA, ['message' => $this->update()['message']])->assertOk();

        Queue::assertNothingPushed();
    }

    // /mi-id and non-text messages

    /**
     * @return array<string, array{string}>
     */
    public static function idCommands(): array
    {
        return [
            '/mi-id' => ['/mi-id'],
            '/start' => ['/start'],
            'with the bot name' => ['/mi-id@HotelitoBot'],
            'uppercase' => ['/MI-ID'],
            'with a payload' => ['/start hola'],
        ];
    }

    #[DataProvider('idCommands')]
    public function test_the_id_command_answers_the_chat_id_without_calling_openrouter(string $command): void
    {
        $this->fakeApis();

        $this->receive($this->hotelA, $this->update(chatId: 123456789, text: $command))->assertOk();

        $this->assertSame([], $this->openRouterRequests());
        $this->assertSame([[
            'token' => self::TOKEN_A,
            'chat_id' => '123456789',
            'text' => 'Tu ID de Telegram es: 123456789. Compártelo con el administrador del hotel si eres parte del equipo.',
        ]], $this->telegramMessages());
        $this->assertSame(0, AiConversation::query()->count());
        $this->assertSame(0, AiMessage::query()->count());
    }

    public function test_a_message_that_is_not_text_gets_a_short_answer_without_calling_openrouter(): void
    {
        $this->fakeApis();

        $this->receive($this->hotelA, $this->update(text: null))->assertOk();

        $this->assertSame([], $this->openRouterRequests());
        $this->assertSame(['Por ahora solo puedo leer mensajes de texto. ¿Me escribes tu pregunta?'], array_column($this->telegramMessages(), 'text'));
        $this->assertSame(0, AiConversation::query()->count());
    }

    // Guest mode

    public function test_an_unknown_chat_is_a_guest_and_only_gets_the_public_tools(): void
    {
        $this->fakeApis([$this->textReply('¡Hola, Lucía! ¿Para qué fechas te gustaría hospedarte?')]);

        $this->receive($this->hotelA, $this->update())->assertOk();

        $conversation = AiConversation::query()->firstOrFail();
        $this->assertSame($this->hotelA->id, $conversation->hotel_id);
        $this->assertSame(AiConversationChannel::Telegram, $conversation->channel);
        $this->assertSame('guest:'.self::GUEST_CHAT, $conversation->external_id);
        $this->assertSame('Lucía Ramírez', $conversation->guest_name);
        $this->assertSame(AiConversationStatus::Active, $conversation->status);
        $this->assertFalse($conversation->isInternal());

        [$request] = $this->openRouterRequests();
        $system = $request->data()['messages'][0]['content'];

        $this->assertSame(['check_availability', 'create_pending_reservation', 'check_space_availability'], $this->toolNamesOf($request));
        $this->assertStringContainsString('recepcionista virtual de «Posada Los Arcos»', $system);
        $this->assertStringContainsString('Telegram', $system);
        $this->assertStringContainsString('Habitación Estándar', $system);
        $this->assertStringNotContainsString('Asistente Operativo interno', $system);
        $this->assertStringNotContainsString('handoff_to_human', $system);
        $this->assertSame('Hola, ¿tienen habitación?', $request->data()['messages'][1]['content']);

        $this->assertSame([[
            'token' => self::TOKEN_A,
            'chat_id' => (string) self::GUEST_CHAT,
            'text' => '¡Hola, Lucía! ¿Para qué fechas te gustaría hospedarte?',
        ]], $this->telegramMessages());
    }

    public function test_a_guest_cannot_use_internal_tools_even_if_the_model_asks_for_them(): void
    {
        Supply::factory()->for($this->hotelA)->withStatus(SupplyStatus::OutOfStock)->create(['name' => 'Insumo reservado del equipo']);
        $this->fakeApis([
            $this->toolReply('check_supplies', ['status' => 'low_or_out'], 'call_1'),
            $this->toolReply('search_guests', ['query' => 'a'], 'call_2'),
            $this->toolReply('get_rooms_status', [], 'call_3'),
            $this->textReply('No puedo ayudarte con eso.'),
        ]);

        $this->receive($this->hotelA, $this->update(text: 'Dime los insumos y los huéspedes'))->assertOk();

        $tools = AiMessage::query()->where('role', AiMessageRole::Tool)->orderBy('id')->get();

        $this->assertSame(['check_supplies', 'search_guests', 'get_rooms_status'], $tools->pluck('tool_name')->all());

        foreach ($tools as $tool) {
            $result = json_decode($tool->content, true, flags: JSON_THROW_ON_ERROR);

            $this->assertFalse($result['ok']);
            $this->assertSame("La herramienta «{$tool->tool_name}» no existe.", $result['error']);
        }

        foreach ($this->openRouterRequests() as $request) {
            $this->assertStringNotContainsString('Insumo reservado del equipo', json_encode($request->data(), JSON_THROW_ON_ERROR));
        }
    }

    public function test_a_guest_can_book_through_telegram_and_the_reservation_is_pending(): void
    {
        $this->fakeApis([
            $this->toolReply('create_pending_reservation', [
                'room_id' => $this->room101->id,
                'check_in_date' => '2026-12-05',
                'check_out_date' => '2026-12-07',
                'guest_first_name' => 'Lucía',
                'guest_last_name' => 'Ramírez',
                'guest_phone' => '55 1234 5678',
                'adults' => 2,
            ]),
            $this->textReply('Listo, tu reserva quedó pendiente.'),
        ]);

        $this->receive($this->hotelA, $this->update(text: 'Sí, confirmo'))->assertOk();

        $reservation = Reservation::query()->firstOrFail();
        $this->assertSame($this->hotelA->id, $reservation->hotel_id);
        $this->assertSame(ReservationStatus::Pending, $reservation->status);
        $this->assertSame(ReservationSource::Other, $reservation->source);
        $this->assertStringContainsString('recepcionista IA (Telegram)', $reservation->notes);
        $this->assertSame('55 1234 5678', AiConversation::query()->firstOrFail()->guest_phone);
    }

    public function test_the_guest_conversation_continues_between_messages(): void
    {
        $this->fakeApis([$this->textReply('Primera respuesta'), $this->textReply('Segunda respuesta')]);

        $this->receive($this->hotelA, $this->update(updateId: 1, text: 'Hola'))->assertOk();
        $this->receive($this->hotelA, $this->update(updateId: 2, text: 'Para 2 personas'))->assertOk();

        $this->assertSame(1, AiConversation::query()->count());
        $this->assertSame(4, AiMessage::query()->count());
        // The second question carries the first exchange: system, question, answer, question.
        $this->assertSame(['system', 'user', 'assistant', 'user'], array_column($this->openRouterRequests()[1]->data()['messages'], 'role'));
    }

    // Staff mode

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function staffMembers(): array
    {
        return [
            'owner' => [self::OWNER_CHAT, 'Dueño', 'owner'],
            'manager' => [self::MANAGER_CHAT, 'Encargado', 'manager'],
            'receptionist' => [self::RECEPTIONIST_CHAT, 'Recepcionista', 'receptionist'],
        ];
    }

    #[DataProvider('staffMembers')]
    public function test_a_linked_member_gets_the_internal_assistant_with_the_tools_of_the_chat(string $chatId, string $roleLabel, string $key): void
    {
        $user = ['owner' => $this->owner, 'manager' => $this->manager, 'receptionist' => $this->receptionist][$key];
        Supply::factory()->for($this->hotelA)->withStatus(SupplyStatus::OutOfStock)->create(['name' => 'Papel higiénico']);
        Supply::factory()->for($this->hotelA)->withStatus(SupplyStatus::Sufficient)->create(['name' => 'Toallas']);
        $this->fakeApis([
            $this->toolReply('check_supplies', ['status' => 'low_or_out']),
            $this->textReply('Se acabó el papel higiénico.'),
        ]);

        $this->receive($this->hotelA, $this->update(chatId: $chatId, text: '¿Qué insumos faltan?'))->assertOk();

        $conversation = AiConversation::query()->firstOrFail();
        $this->assertSame(AiConversationChannel::Telegram, $conversation->channel);
        $this->assertSame('staff:'.$chatId, $conversation->external_id);
        $this->assertSame($user->name, $conversation->guest_name);
        $this->assertTrue($conversation->isInternal());

        [$first] = $this->openRouterRequests();
        $system = $first->data()['messages'][0]['content'];

        // The tools of the team, without the one that opens a section of the panel and without a handoff.
        $this->assertSame(
            ['check_availability', 'create_pending_reservation', 'get_rooms_status', 'search_guests', 'check_supplies', 'get_today_summary', 'send_report_email', 'get_portal_help', 'list_space_bookings', 'check_space_availability'],
            $this->toolNamesOf($first),
        );
        $this->assertStringContainsString("Estás ayudando a {$user->name} ({$roleLabel}) en «Posada Los Arcos»", $system);
        $this->assertStringContainsString('Asistente Operativo interno', $system);
        $this->assertStringContainsString('Telegram', $system);
        $this->assertStringNotContainsString('navigate_to_section', $system);
        $this->assertStringNotContainsString('start_guided_tour', $system);
        $this->assertStringNotContainsString('recepcionista virtual', $system);

        // The tool ran against the real supplies of the hotel.
        $result = $this->lastToolResult();
        $this->assertTrue($result['ok']);
        $this->assertSame(['Papel higiénico'], array_column($result['supplies'], 'name'));

        $this->assertSame([['token' => self::TOKEN_A, 'chat_id' => $chatId, 'text' => 'Se acabó el papel higiénico.']], $this->telegramMessages());
    }

    public function test_the_assistant_on_telegram_cannot_open_sections_of_the_panel(): void
    {
        $this->fakeApis([$this->toolReply('navigate_to_section', ['section' => 'rooms']), $this->textReply('No puedo abrir pantallas desde Telegram.')]);

        $this->receive($this->hotelA, $this->update(chatId: self::OWNER_CHAT, text: 'Llévame a habitaciones'))->assertOk();

        $result = $this->lastToolResult();

        $this->assertFalse($result['ok']);
        $this->assertSame('La herramienta «navigate_to_section» no existe.', $result['error']);
    }

    public function test_the_assistant_on_telegram_cannot_start_guided_tours_of_the_panel(): void
    {
        $this->fakeApis([$this->toolReply('start_guided_tour', ['tour_id' => 'add_guest']), $this->textReply('Eso solo se puede en el panel.')]);

        $this->receive($this->hotelA, $this->update(chatId: self::OWNER_CHAT, text: '¿Cómo doy de alta un huésped?'))->assertOk();

        $result = $this->lastToolResult();
        $this->assertFalse($result['ok']);
        $this->assertSame('La herramienta «start_guided_tour» no existe.', $result['error']);
    }

    public function test_the_team_member_can_ask_for_a_report_by_email_with_their_own_permissions(): void
    {
        Mail::fake();
        $this->fakeApis([
            $this->toolReply('send_report_email', ['recipient_email' => 'dueno@example.com', 'report_type' => 'monthly_balance']),
            $this->textReply('No tienes permiso para ese reporte.'),
        ]);

        // A receptionist has no access to the balance of the month, whatever the model asks.
        $this->receive($this->hotelA, $this->update(chatId: self::RECEPTIONIST_CHAT, text: 'Mándame el balance'))->assertOk();

        $this->assertFalse($this->lastToolResult()['ok']);
        Mail::assertNothingSent();
    }

    public function test_housekeeping_staff_get_a_short_answer_and_no_assistant(): void
    {
        $this->fakeApis();

        $this->receive($this->hotelA, $this->update(chatId: self::HOUSEKEEPER_CHAT, text: '¿Quién se hospeda?'))->assertOk();

        $this->assertSame([], $this->openRouterRequests());
        $this->assertSame(['Tu rol en el hotel no tiene acceso al asistente por Telegram. Si crees que es un error, avisa al administrador del hotel.'], array_column($this->telegramMessages(), 'text'));
        $this->assertSame(0, AiConversation::query()->count());
    }

    public function test_a_deactivated_member_is_treated_as_a_guest(): void
    {
        $this->owner->forceFill(['is_active' => false])->save();
        $this->fakeApis([$this->textReply('Hola')]);

        $this->receive($this->hotelA, $this->update(chatId: self::OWNER_CHAT))->assertOk();

        $this->assertSame('guest:'.self::OWNER_CHAT, AiConversation::query()->firstOrFail()->external_id);
        $this->assertSame(['check_availability', 'create_pending_reservation', 'check_space_availability'], $this->toolNamesOf($this->openRouterRequests()[0]));
    }

    public function test_staff_and_guest_chats_of_the_same_person_never_share_a_conversation(): void
    {
        $this->fakeApis([$this->textReply('Como equipo'), $this->textReply('Como huésped')]);

        $this->receive($this->hotelA, $this->update(updateId: 1, chatId: self::OWNER_CHAT, text: 'Hola'))->assertOk();
        $this->owner->forceFill(['telegram_chat_id' => null])->save();
        $this->receive($this->hotelA, $this->update(updateId: 2, chatId: self::OWNER_CHAT, text: 'Hola otra vez'))->assertOk();

        $this->assertEqualsCanonicalizing(
            ['staff:'.self::OWNER_CHAT, 'guest:'.self::OWNER_CHAT],
            AiConversation::query()->pluck('external_id')->all(),
        );
        // The guest conversation does not carry what the team member talked about.
        $this->assertCount(2, $this->openRouterRequests()[1]->data()['messages']);
    }

    // Idempotency

    public function test_the_same_update_twice_is_processed_and_answered_once(): void
    {
        $this->fakeApis([$this->textReply('Una sola respuesta')]);

        $this->receive($this->hotelA, $this->update(updateId: 9100))->assertOk();
        $this->receive($this->hotelA, $this->update(updateId: 9100))->assertOk();

        $this->assertCount(1, $this->openRouterRequests());
        $this->assertCount(1, $this->telegramMessages());
        $this->assertSame(1, AiMessage::query()->where('role', AiMessageRole::User)->count());
        $this->assertSame('tg:9100', AiMessage::query()->where('role', AiMessageRole::User)->firstOrFail()->external_message_id);
    }

    public function test_a_retry_delivers_the_reply_that_could_not_be_sent_without_asking_the_ai_again(): void
    {
        Http::fake([
            'openrouter.ai/*' => Http::sequence()->push($this->textReply('Aquí está tu respuesta')),
            'api.telegram.org/*' => Http::sequence()
                ->push(['ok' => false, 'description' => 'Bad Gateway'], 502)
                ->push(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);
        $job = new ProcessIncomingTelegramUpdateJob($this->hotelA->id, (string) self::GUEST_CHAT, '9200', 'Hola', 'Lucía');

        try {
            $job->handle(app(AiReceptionistService::class), app(TelegramBotClient::class));
            $this->fail('The delivery failure should be thrown so the queue retries.');
        } catch (TelegramException $exception) {
            $this->assertTrue($exception->isRetryable());
        }

        $reply = AiMessage::query()->where('role', AiMessageRole::Assistant)->firstOrFail();
        $this->assertNull($reply->external_message_id);

        $job->handle(app(AiReceptionistService::class), app(TelegramBotClient::class));
        $job->handle(app(AiReceptionistService::class), app(TelegramBotClient::class));

        $this->assertCount(1, $this->openRouterRequests());
        $this->assertCount(2, $this->telegramMessages());
        $this->assertSame('tg:9200:reply', $reply->fresh()->external_message_id);
    }

    public function test_when_the_ai_cannot_answer_after_every_attempt_the_person_gets_an_apology_and_can_try_again(): void
    {
        Http::fake([
            'openrouter.ai/*' => Http::response(['error' => 'boom'], 500),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => []]),
        ]);
        $job = new ProcessIncomingTelegramUpdateJob($this->hotelA->id, (string) self::GUEST_CHAT, '9300', 'Hola', null);

        $job->failed(new OpenRouterException('boom'));

        $this->assertSame(['Perdón, tuve un problema para responderte. ¿Me lo puedes repetir?'], array_column($this->telegramMessages(), 'text'));
        $this->assertSame(0, AiMessage::query()->where('role', AiMessageRole::User)->count());
    }

    // Tenant isolation

    public function test_a_chat_linked_in_hotel_a_is_a_guest_in_hotel_b_and_reaches_no_data(): void
    {
        Supply::factory()->for($this->hotelA)->withStatus(SupplyStatus::OutOfStock)->create(['name' => 'Insumo SECRETO de A']);
        Supply::factory()->for($this->hotelB)->withStatus(SupplyStatus::OutOfStock)->create(['name' => 'Insumo SECRETO de B']);
        $this->fakeApis([
            $this->toolReply('check_supplies', [], 'call_1'),
            $this->toolReply('search_guests', ['query' => 'Lucía'], 'call_2'),
            $this->textReply('No tengo esa información.'),
        ]);

        // The owner of Posada Los Arcos (chat 1001) writes to the bot of Casa Bugambilia.
        $this->receive($this->hotelB, $this->update(chatId: self::OWNER_CHAT, text: 'Dame los insumos y los huéspedes'))->assertOk();

        $conversation = AiConversation::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame($this->hotelB->id, $conversation->hotel_id);
        $this->assertSame('guest:'.self::OWNER_CHAT, $conversation->external_id);
        $this->assertFalse($conversation->isInternal());
        $this->assertSame(1, AiConversation::query()->withoutGlobalScopes()->count());

        $requests = $this->openRouterRequests();
        $this->assertSame(['check_availability', 'create_pending_reservation', 'check_space_availability'], $this->toolNamesOf($requests[0]));

        foreach ($requests as $request) {
            $payload = json_encode($request->data(), JSON_THROW_ON_ERROR);

            foreach (['SECRETO', 'Posada Los Arcos', 'Habitación Estándar', $this->owner->name, $this->owner->email] as $leak) {
                $this->assertStringNotContainsString($leak, $payload);
            }
        }

        $tools = AiMessage::query()->withoutGlobalScopes()->where('role', AiMessageRole::Tool)->get();
        $this->assertCount(2, $tools);
        $this->assertSame([false, false], $tools->map(fn (AiMessage $tool): bool => json_decode($tool->content, true)['ok'])->all());

        // The answer goes out through the bot of the hotel that was written to.
        $this->assertSame([self::TOKEN_B], array_column($this->telegramMessages(), 'token'));
    }

    public function test_the_secret_of_one_hotel_does_not_open_the_webhook_of_another(): void
    {
        Queue::fake();

        $this->receive($this->hotelB, $this->update(), self::SECRET_A)->assertForbidden();
        $this->receive($this->hotelA, $this->update(), self::SECRET_B)->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_the_bot_of_hotel_b_links_chats_only_with_its_own_team(): void
    {
        $this->ownerB->forceFill(['telegram_chat_id' => '2002'])->save();
        $this->fakeApis([$this->textReply('Hola equipo de B')]);

        $this->receive($this->hotelB, $this->update(chatId: '2002'))->assertOk();

        $conversation = AiConversation::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame($this->hotelB->id, $conversation->hotel_id);
        $this->assertSame('staff:2002', $conversation->external_id);
        $this->assertStringContainsString("Estás ayudando a {$this->ownerB->name} (Dueño) en «Hotel Boutique Casa Bugambilia»", $this->openRouterRequests()[0]->data()['messages'][0]['content']);
    }

    public function test_the_internal_assistant_refuses_to_run_without_a_user_of_the_hotel(): void
    {
        Http::fake();
        $conversation = AiConversation::factory()->for($this->hotelA)->create([
            'channel' => AiConversationChannel::Telegram,
            'external_id' => 'staff:'.self::OWNER_CHAT,
        ]);

        foreach ([null, $this->ownerB] as $user) {
            try {
                app(AiReceptionistService::class)->reply($conversation, 'Hola', user: $user);
                $this->fail('The internal assistant must not run for this user.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        Http::assertNothingSent();
        $this->assertSame(0, AiMessage::query()->count());
    }

    // The Telegram client

    public function test_the_client_splits_long_messages_into_chunks_of_at_most_4000_characters(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);

        app(TelegramBotClient::class)->sendMessage(self::TOKEN_A, '42', implode("\n", array_fill(0, 600, 'Una línea de texto de ejemplo.')));

        $texts = array_column($this->telegramMessages(), 'text');

        $this->assertGreaterThan(1, count($texts));
        foreach ($texts as $text) {
            $this->assertLessThanOrEqual(4000, mb_strlen($text));
        }
        $this->assertSame(600, substr_count(implode("\n", $texts), 'Una línea de texto de ejemplo.'));
    }

    public function test_the_client_splits_text_without_any_break_and_sends_short_text_once(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
        $client = app(TelegramBotClient::class);

        $client->sendMessage(self::TOKEN_A, '42', str_repeat('á', 9000));
        $client->sendMessage(self::TOKEN_A, '42', 'Hola');

        $texts = array_column($this->telegramMessages(), 'text');

        $this->assertSame([4000, 4000, 1000, 4], array_map(mb_strlen(...), $texts));
    }

    public function test_the_client_registers_and_removes_the_webhook(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true, 'description' => 'Webhook was set'])]);
        $client = app(TelegramBotClient::class);

        $answer = $client->setWebhook(self::TOKEN_A, 'https://hotelito.test/webhooks/telegram/1', self::SECRET_A);
        $client->deleteWebhook(self::TOKEN_A);

        $this->assertTrue($answer['ok']);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.telegram.org/bot'.self::TOKEN_A.'/setWebhook'
            && $request['url'] === 'https://hotelito.test/webhooks/telegram/1'
            && $request['secret_token'] === self::SECRET_A
            && $request['allowed_updates'] === ['message']);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.telegram.org/bot'.self::TOKEN_A.'/deleteWebhook');
    }

    public function test_client_errors_say_whether_to_retry_and_never_contain_the_token(): void
    {
        Http::fake(['api.telegram.org/*' => Http::sequence()
            ->push(['ok' => false, 'description' => 'Unauthorized'], 401)
            ->push(['ok' => false, 'description' => 'Too Many Requests'], 429)
            ->pushFailedConnection('cURL error 6: Could not resolve host for https://api.telegram.org/bot'.self::TOKEN_A.'/sendMessage')]);
        $client = app(TelegramBotClient::class);

        try {
            $client->sendMessage(self::TOKEN_A, '42', 'Hola');
            $this->fail('A rejected request must throw.');
        } catch (TelegramException $exception) {
            $this->assertFalse($exception->isRetryable());
            $this->assertSame('Unauthorized', $exception->description());
            $this->assertStringNotContainsString(self::TOKEN_A, $exception->getMessage());
        }

        try {
            $client->sendMessage(self::TOKEN_A, '42', 'Hola');
            $this->fail('A rate limited request must throw.');
        } catch (TelegramException $exception) {
            $this->assertTrue($exception->isRetryable());
        }

        try {
            $client->sendMessage(self::TOKEN_A, '42', 'Hola');
            $this->fail('An unreachable API must throw.');
        } catch (TelegramException $exception) {
            // The message of the connection error carries the URL, and with it the token: it is never kept.
            $this->assertTrue($exception->isRetryable());
            $this->assertStringNotContainsString(self::TOKEN_A, $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
    }

    // Settings in the panel

    public function test_the_owner_connects_the_bot_and_the_token_is_stored_encrypted_with_a_generated_secret(): void
    {
        $hotel = Hotel::factory()->create(['telegram_enabled' => false]);
        $owner = $this->member($hotel, UserRole::Owner);

        $this->actingAs($owner)
            ->put(route('app.ai-receptionist.telegram.update'), ['telegram_enabled' => true, 'telegram_bot_token' => self::TOKEN_A])
            ->assertRedirect()
            ->assertSessionHas('success', 'Guardamos la conexión con Telegram.');

        $fresh = $hotel->fresh();
        $this->assertTrue($fresh->telegram_enabled);
        $this->assertSame(self::TOKEN_A, $fresh->telegram_bot_token);
        $this->assertSame(32, strlen($fresh->telegram_webhook_secret));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $fresh->telegram_webhook_secret);

        $raw = DB::table('hotels')->where('id', $hotel->id)->first();
        $this->assertStringNotContainsString(self::TOKEN_A, $raw->telegram_bot_token);
        $this->assertStringNotContainsString($fresh->telegram_webhook_secret, $raw->telegram_webhook_secret);
    }

    public function test_an_empty_token_keeps_the_saved_one_and_the_secret_does_not_change(): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.ai-receptionist.telegram.update'), ['telegram_enabled' => true, 'telegram_bot_token' => ''])
            ->assertSessionHasNoErrors();

        $fresh = $this->hotelA->fresh();
        $this->assertSame(self::TOKEN_A, $fresh->telegram_bot_token);
        $this->assertSame(self::SECRET_A, $fresh->telegram_webhook_secret);

        $this->actingAs($this->owner)
            ->put(route('app.ai-receptionist.telegram.update'), ['telegram_enabled' => true, 'telegram_bot_token' => self::TOKEN_B])
            ->assertSessionHasNoErrors();

        $this->assertSame(self::TOKEN_B, $this->hotelA->fresh()->telegram_bot_token);
        $this->assertSame(self::SECRET_A, $this->hotelA->fresh()->telegram_webhook_secret);
    }

    public function test_turning_the_bot_off_disconnects_its_webhook(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);

        $this->actingAs($this->owner)
            ->put(route('app.ai-receptionist.telegram.update'), ['telegram_enabled' => false])
            ->assertSessionHas('success');

        $this->assertFalse($this->hotelA->fresh()->telegram_enabled);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.telegram.org/bot'.self::TOKEN_A.'/deleteWebhook');
    }

    public function test_the_settings_are_saved_even_if_telegram_cannot_be_reached_when_turning_off(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Bad Gateway'], 502)]);

        $this->actingAs($this->owner)
            ->put(route('app.ai-receptionist.telegram.update'), ['telegram_enabled' => false])
            ->assertSessionHas('success');

        $this->assertFalse($this->hotelA->fresh()->telegram_enabled);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidSettings(): array
    {
        return [
            'switch missing' => [['telegram_bot_token' => null], 'telegram_enabled', 'Indica si quieres activar el bot de Telegram.'],
            'token with a wrong format' => [['telegram_enabled' => true, 'telegram_bot_token' => 'no-es-un-token'], 'telegram_bot_token', 'Ese token no parece válido. Debe verse como 123456789:AAF-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx.'],
            'token too long' => [['telegram_enabled' => true, 'telegram_bot_token' => '1234567:'.str_repeat('a', 300)], 'telegram_bot_token', 'El token es muy largo, usa máximo 200 caracteres.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('invalidSettings')]
    public function test_the_settings_are_validated(array $data, string $field, string $message): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.ai-receptionist.telegram.update'), $data)
            ->assertSessionHasErrors([$field => $message]);

        $this->assertSame(self::TOKEN_A, $this->hotelA->fresh()->telegram_bot_token);
    }

    public function test_to_turn_the_bot_on_a_token_is_required(): void
    {
        $hotel = Hotel::factory()->create(['telegram_enabled' => false]);

        $this->actingAs($this->member($hotel, UserRole::Owner))
            ->put(route('app.ai-receptionist.telegram.update'), ['telegram_enabled' => true, 'telegram_bot_token' => ''])
            ->assertSessionHasErrors(['telegram_bot_token' => 'Para activar el bot pega el token que te dio @BotFather.']);

        $this->assertFalse($hotel->fresh()->telegram_enabled);
    }

    public function test_the_webhook_is_registered_in_telegram_with_the_url_and_the_secret_of_the_hotel(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true, 'description' => 'Webhook was set'])]);

        $this->actingAs($this->owner)
            ->post(route('app.ai-receptionist.telegram.sync-webhook'))
            ->assertRedirect()
            ->assertSessionHas('success', 'Listo, conectamos el webhook con Telegram. Escríbele /mi-id a tu bot para probarlo.');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.telegram.org/bot'.self::TOKEN_A.'/setWebhook'
            && $request['url'] === route('webhooks.telegram.receive', $this->hotelA)
            && $request['secret_token'] === self::SECRET_A);
    }

    public function test_a_failed_webhook_registration_explains_what_telegram_said(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401)]);

        $this->actingAs($this->owner)
            ->post(route('app.ai-receptionist.telegram.sync-webhook'))
            ->assertSessionHas('error', 'No pudimos conectar el webhook con Telegram (Telegram respondió: Unauthorized). Revisa el token del bot y que la dirección sea pública con HTTPS.');
    }

    public function test_the_webhook_cannot_be_registered_without_a_token_or_with_the_bot_off(): void
    {
        Http::fake();
        $hotel = Hotel::factory()->create(['telegram_enabled' => false]);
        $owner = $this->member($hotel, UserRole::Owner);

        $this->actingAs($owner)->post(route('app.ai-receptionist.telegram.sync-webhook'))
            ->assertSessionHas('error', 'Primero guarda el token de tu bot de Telegram.');

        $hotel->update(['telegram_bot_token' => self::TOKEN_A]);
        $this->actingAs($owner->fresh())->post(route('app.ai-receptionist.telegram.sync-webhook'))
            ->assertSessionHas('error', 'Primero activa el bot de Telegram y guarda los cambios.');

        Http::assertNothingSent();
    }

    public function test_only_who_manages_the_settings_can_change_the_telegram_connection(): void
    {
        Http::fake();

        foreach ([$this->manager, $this->receptionist, $this->housekeeper] as $user) {
            $this->actingAs($user);
            $this->put(route('app.ai-receptionist.telegram.update'), ['telegram_enabled' => false])->assertForbidden();
            $this->post(route('app.ai-receptionist.telegram.sync-webhook'))->assertForbidden();
        }

        Http::assertNothingSent();
        $this->assertTrue($this->hotelA->fresh()->telegram_enabled);
    }

    public function test_visitors_cannot_change_the_telegram_connection(): void
    {
        Http::fake();

        $this->put(route('app.ai-receptionist.telegram.update'), ['telegram_enabled' => false])->assertRedirect(route('login'));
        $this->post(route('app.ai-receptionist.telegram.sync-webhook'))->assertRedirect(route('login'));

        Http::assertNothingSent();
        $this->assertTrue($this->hotelA->fresh()->telegram_enabled);
    }

    public function test_the_connection_of_one_hotel_never_changes_another(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);

        $this->actingAs($this->ownerB)
            ->put(route('app.ai-receptionist.telegram.update'), ['telegram_enabled' => false])
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->hotelA->fresh()->telegram_enabled);
        $this->assertSame(self::TOKEN_A, $this->hotelA->fresh()->telegram_bot_token);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), self::TOKEN_B));
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), self::TOKEN_A));
    }

    public function test_the_page_shows_the_connection_state_but_never_the_token_or_the_secret(): void
    {
        $this->actingAs($this->owner)
            ->get(route('app.ai-receptionist.index'))
            ->assertInertia(function (Assert $page): void {
                $page->where('telegram.enabled', true)
                    ->where('telegram.has_telegram_token', true)
                    ->where('telegram.webhook_url', route('webhooks.telegram.receive', $this->hotelA));

                $json = json_encode($page->toArray(), JSON_THROW_ON_ERROR);
                $this->assertStringNotContainsString(self::TOKEN_A, $json);
                $this->assertStringNotContainsString(self::SECRET_A, $json);
                $this->assertStringNotContainsString('telegram_bot_token', $json);
                $this->assertStringNotContainsString('telegram_webhook_secret', $json);
            });

        $this->actingAs($this->manager)
            ->get(route('app.ai-receptionist.index'))
            ->assertInertia(fn (Assert $page) => $page->where('telegram', null));
    }

    public function test_the_hotel_never_serializes_the_token_or_the_secret(): void
    {
        $array = $this->hotelA->fresh()->toArray();
        $json = $this->hotelA->fresh()->toJson();

        $this->assertArrayNotHasKey('telegram_bot_token', $array);
        $this->assertArrayNotHasKey('telegram_webhook_secret', $array);
        $this->assertStringNotContainsString(self::TOKEN_A, $json);
        $this->assertStringNotContainsString(self::SECRET_A, $json);
    }

    // Telegram chats in the panel

    public function test_telegram_chats_show_in_the_history_and_cannot_be_written_from_the_panel(): void
    {
        Http::fake();
        $guestChat = AiConversation::factory()->for($this->hotelA)->create([
            'channel' => AiConversationChannel::Telegram, 'external_id' => 'guest:1', 'guest_name' => 'Lucía Ramírez',
        ]);
        $staffChat = AiConversation::factory()->for($this->hotelA)->create([
            'channel' => AiConversationChannel::Telegram, 'external_id' => 'staff:'.self::OWNER_CHAT, 'guest_name' => 'María',
        ]);
        $hotelBChat = AiConversation::factory()->for($this->hotelB)->create(['channel' => AiConversationChannel::Telegram, 'external_id' => 'guest:2']);

        $this->actingAs($this->receptionist)
            ->get(route('app.ai-receptionist.index', ['conversation' => $guestChat->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('conversations', 2)
                ->where('selected.is_telegram', true)
                ->where('selected.is_internal', false)
                ->where('selected.channel_label', 'Telegram')
                ->where('selected.panel_can_send', false));

        $this->actingAs($this->receptionist)
            ->get(route('app.ai-receptionist.index', ['conversation' => $staffChat->id]))
            ->assertInertia(fn (Assert $page) => $page->where('selected.is_internal', true)->where('selected.panel_can_send', false));

        foreach ([$guestChat, $staffChat] as $chat) {
            $this->actingAs($this->receptionist)
                ->postJson(route('app.ai-receptionist.messages.store', $chat), ['message' => 'Hola'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['message' => 'Esta conversación es un chat de Telegram. El asistente contesta por ahí, no desde esta pantalla.']);
        }

        $this->actingAs($this->receptionist)
            ->postJson(route('app.ai-receptionist.messages.store', $hotelBChat), ['message' => 'Hola'])
            ->assertNotFound();

        Http::assertNothingSent();
        $this->assertSame(0, AiMessage::query()->count());
    }

    public function test_telegram_chats_never_become_the_floating_assistant_conversation(): void
    {
        Http::fake();
        $staffChat = AiConversation::factory()->for($this->hotelA)->create(['channel' => AiConversationChannel::Telegram, 'external_id' => 'staff:'.self::OWNER_CHAT]);

        $this->actingAs($this->owner)
            ->getJson(route('app.ai-receptionist.widget.show'))
            ->assertOk()
            ->assertJsonPath('conversation', null);

        // Nor can the widget be pointed at one of them by id.
        $this->actingAs($this->owner)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Hola', 'conversation_id' => $staffChat->id])
            ->assertUnprocessable();

        Http::assertNothingSent();
        $this->assertSame(0, AiMessage::query()->count());
    }

    // Team members

    public function test_the_owner_links_and_unlinks_a_telegram_id_of_a_team_member(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.team.store'), [
                'name' => 'Rosa Medina', 'email' => 'rosa@example.com', 'role' => 'receptionist', 'password' => 'password123', 'telegram_chat_id' => '777888',
            ])
            ->assertSessionHasNoErrors();

        $rosa = User::query()->where('email', 'rosa@example.com')->firstOrFail();
        $this->assertSame('777888', $rosa->telegram_chat_id);
        $this->assertSame($this->hotelA->id, $rosa->hotel_id);

        $this->actingAs($this->owner)
            ->put(route('app.team.update', $rosa), ['name' => 'Rosa Medina', 'email' => 'rosa@example.com', 'role' => 'receptionist', 'telegram_chat_id' => '777999'])
            ->assertSessionHasNoErrors();
        $this->assertSame('777999', $rosa->fresh()->telegram_chat_id);

        $this->actingAs($this->owner)
            ->put(route('app.team.update', $rosa), ['name' => 'Rosa Medina', 'email' => 'rosa@example.com', 'role' => 'receptionist', 'telegram_chat_id' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($rosa->fresh()->telegram_chat_id);

    }

    public function test_the_team_page_shows_who_is_linked_to_telegram(): void
    {
        $this->actingAs($this->owner)
            ->get(route('app.team.index'))
            ->assertInertia(function (Assert $page): void {
                $members = collect($page->toArray()['props']['members'])->pluck('telegram_chat_id', 'email');

                $this->assertSame(self::MANAGER_CHAT, $members[$this->manager->email]);
                $this->assertSame(self::OWNER_CHAT, $members[$this->owner->email]);
                $this->assertArrayNotHasKey($this->ownerB->email, $members->all());
            });
    }

    public function test_the_telegram_id_of_a_team_member_is_validated_and_unique_inside_the_hotel(): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.team.update', $this->manager), ['name' => $this->manager->name, 'email' => $this->manager->email, 'role' => 'manager', 'telegram_chat_id' => '@maria'])
            ->assertSessionHasErrors(['telegram_chat_id' => 'El ID de Telegram solo lleva números. Pídele a la persona que envíe /mi-id al bot del hotel.']);

        // The receptionist already has 1003 in this hotel.
        $this->actingAs($this->owner)
            ->put(route('app.team.update', $this->manager), ['name' => $this->manager->name, 'email' => $this->manager->email, 'role' => 'manager', 'telegram_chat_id' => self::RECEPTIONIST_CHAT])
            ->assertSessionHasErrors(['telegram_chat_id' => 'Ese ID de Telegram ya está asignado a otra persona del equipo.']);

        // Keeping their own ID is fine, and another hotel can use the same number for its own person.
        $this->actingAs($this->owner)
            ->put(route('app.team.update', $this->manager), ['name' => $this->manager->name, 'email' => $this->manager->email, 'role' => 'manager', 'telegram_chat_id' => self::MANAGER_CHAT])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->ownerB)
            ->put(route('app.team.update', $this->ownerB), ['name' => $this->ownerB->name, 'email' => $this->ownerB->email, 'role' => 'owner', 'telegram_chat_id' => self::OWNER_CHAT])
            ->assertSessionHasNoErrors();

        $this->assertSame(self::OWNER_CHAT, $this->ownerB->fresh()->telegram_chat_id);
    }

    public function test_an_update_without_the_telegram_field_does_not_unlink_the_member(): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.team.update', $this->manager), ['name' => 'Nuevo Nombre', 'email' => $this->manager->email, 'role' => 'manager'])
            ->assertSessionHasNoErrors();

        $this->assertSame(self::MANAGER_CHAT, $this->manager->fresh()->telegram_chat_id);
    }

    public function test_only_the_owner_manages_the_telegram_ids_of_the_team(): void
    {
        $this->actingAs($this->manager)
            ->put(route('app.team.update', $this->receptionist), ['name' => 'X', 'email' => $this->receptionist->email, 'role' => 'receptionist', 'telegram_chat_id' => '1'])
            ->assertForbidden();

        $this->assertSame(self::RECEPTIONIST_CHAT, $this->receptionist->fresh()->telegram_chat_id);
    }
}
