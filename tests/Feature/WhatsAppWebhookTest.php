<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AiConversationChannel;
use App\Enums\AiConversationStatus;
use App\Enums\AiMessageRole;
use App\Enums\UserRole;
use App\Exceptions\OpenRouterException;
use App\Exceptions\WhatsAppException;
use App\Http\Middleware\EnsureUserHasActiveHotel;
use App\Jobs\ProcessIncomingWhatsAppMessageJob;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Hotel;
use App\Models\User;
use App\Services\Ai\AiReceptionistService;
use App\Services\WhatsApp\WhatsAppCloudClient;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE_ID_A = '111111111111111';

    private const PHONE_ID_B = '222222222222222';

    private const TOKEN_A = 'EAAG-secret-token-of-hotel-a';

    private const TOKEN_B = 'EAAG-secret-token-of-hotel-b';

    private const APP_SECRET = 'meta-app-secret';

    private const GUEST_PHONE = '5215512345678';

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

        $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00:00', 'America/Mexico_City'));

        config([
            'services.openrouter.api_key' => 'test-key',
            'services.openrouter.base_url' => 'https://openrouter.ai/api/v1',
            'services.whatsapp.verify_token' => 'verify-me',
            'services.whatsapp.app_secret' => self::APP_SECRET,
            'services.whatsapp.graph_version' => 'v21.0',
        ]);

        $this->hotelA = Hotel::factory()->create([
            'name' => 'Posada Los Arcos',
            'whatsapp_enabled' => true,
            'whatsapp_phone_number_id' => self::PHONE_ID_A,
            'whatsapp_access_token' => self::TOKEN_A,
        ]);
        $this->hotelB = Hotel::factory()->create([
            'name' => 'Hotel Boutique Casa Bugambilia',
            'whatsapp_enabled' => true,
            'whatsapp_phone_number_id' => self::PHONE_ID_B,
            'whatsapp_access_token' => self::TOKEN_B,
        ]);

        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create();
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->housekeeper = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();
    }

    // Helpers

    /**
     * @return array<string, mixed>
     */
    private function payload(
        string $phoneNumberId = self::PHONE_ID_A,
        string $wamid = 'wamid.IN1',
        string $text = 'Hola, ¿tienen habitación para este fin de semana?',
        string $type = 'text',
        string $from = self::GUEST_PHONE,
        ?string $name = 'Lucía Ramírez',
    ): array {
        $message = ['from' => $from, 'id' => $wamid, 'timestamp' => '1790000000', 'type' => $type];

        if ($type === 'text') {
            $message['text'] = ['body' => $text];
        } else {
            $message[$type] = ['id' => 'media-1'];
        }

        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'WABA-1',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'metadata' => ['display_phone_number' => '5214881234567', 'phone_number_id' => $phoneNumberId],
                        'contacts' => $name === null ? [] : [['profile' => ['name' => $name], 'wa_id' => $from]],
                        'messages' => [$message],
                    ],
                ]],
            ]],
        ];
    }

    /**
     * Post a notification the way Meta does: raw JSON signed with the app secret.
     *
     * @param  array<string, mixed>  $payload
     */
    private function webhook(array $payload, ?string $secret = self::APP_SECRET): TestResponse
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

        if ($secret !== null) {
            $server['HTTP_X_HUB_SIGNATURE_256'] = 'sha256='.hash_hmac('sha256', $json, $secret);
        }

        return $this->call('POST', route('webhooks.whatsapp.receive'), [], [], [], $server, $json);
    }

    /**
     * @return array<string, mixed>
     */
    private function modelReply(string $content = '¡Hola! Con gusto te ayudo.'): array
    {
        return ['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]]];
    }

    /**
     * @param  list<array<string, mixed>>|null  $modelReplies  Defaults to one reply.
     */
    private function fakeHttp(?array $modelReplies = null, int $whatsappStatus = 200): void
    {
        $model = Http::sequence();

        foreach ($modelReplies ?? [$this->modelReply()] as $reply) {
            $model->push($reply);
        }

        Http::fake([
            'openrouter.ai/*' => $model,
            'graph.facebook.com/*' => Http::response(
                $whatsappStatus === 200 ? ['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.OUT']]] : ['error' => ['message' => 'Meta says no', 'code' => 190]],
                $whatsappStatus,
            ),
        ]);
    }

    private function requestsTo(string $host): int
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), $host))->count();
    }

    private function job(
        ?Hotel $hotel = null,
        string $wamid = 'wamid.IN1',
        string $type = 'text',
        ?string $text = 'Hola',
        string $from = self::GUEST_PHONE,
        ?string $name = 'Lucía Ramírez',
    ): ProcessIncomingWhatsAppMessageJob {
        return new ProcessIncomingWhatsAppMessageJob(($hotel ?? $this->hotelA)->id, $from, $name, $wamid, $type, $text);
    }

    private function runJob(ProcessIncomingWhatsAppMessageJob $job): void
    {
        $job->handle(app(AiReceptionistService::class), app(WhatsAppCloudClient::class));
    }

    private function whatsappConversation(?Hotel $hotel = null, AiConversationStatus $status = AiConversationStatus::Active, string $from = self::GUEST_PHONE): AiConversation
    {
        return AiConversation::factory()->for($hotel ?? $this->hotelA)->create([
            'channel' => AiConversationChannel::Whatsapp,
            'external_id' => $from,
            'guest_name' => 'Lucía Ramírez',
            'guest_phone' => '+'.$from,
            'status' => $status,
        ]);
    }

    // Webhook verification (GET)

    public function test_meta_verifies_the_webhook_with_the_right_token(): void
    {
        $this->get(route('webhooks.whatsapp.verify', [
            'hub_mode' => 'subscribe',
            'hub_verify_token' => 'verify-me',
            'hub_challenge' => '1158201444',
        ]))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertContent('1158201444');
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function badVerificationRequests(): array
    {
        return [
            'wrong token' => [['hub_mode' => 'subscribe', 'hub_verify_token' => 'nope', 'hub_challenge' => '1']],
            'no token' => [['hub_mode' => 'subscribe', 'hub_challenge' => '1']],
            'empty token' => [['hub_mode' => 'subscribe', 'hub_verify_token' => '', 'hub_challenge' => '1']],
            'wrong mode' => [['hub_mode' => 'unsubscribe', 'hub_verify_token' => 'verify-me', 'hub_challenge' => '1']],
            'no mode' => [['hub_verify_token' => 'verify-me', 'hub_challenge' => '1']],
            'token with different case' => [['hub_mode' => 'subscribe', 'hub_verify_token' => 'VERIFY-ME', 'hub_challenge' => '1']],
        ];
    }

    /**
     * @param  array<string, string>  $query
     */
    #[DataProvider('badVerificationRequests')]
    public function test_the_verification_is_refused_with_403_when_anything_is_wrong(array $query): void
    {
        $this->get(route('webhooks.whatsapp.verify', $query))->assertForbidden();
    }

    public function test_the_verification_is_refused_when_the_server_has_no_verify_token_even_if_the_request_sends_an_empty_one(): void
    {
        config(['services.whatsapp.verify_token' => null]);

        $this->get(route('webhooks.whatsapp.verify', ['hub_mode' => 'subscribe', 'hub_verify_token' => '', 'hub_challenge' => '1']))->assertForbidden();
        $this->get(route('webhooks.whatsapp.verify', ['hub_mode' => 'subscribe', 'hub_challenge' => '1']))->assertForbidden();
    }

    // Signature (POST)

    public function test_a_notification_with_an_invalid_signature_is_rejected_with_403(): void
    {
        Queue::fake();

        $this->webhook($this->payload(), 'another-secret')->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_a_notification_without_a_signature_is_rejected_when_a_secret_is_configured(): void
    {
        Queue::fake();

        $this->webhook($this->payload(), null)->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_a_signature_made_for_another_body_is_rejected(): void
    {
        Queue::fake();

        $signedBody = json_encode($this->payload(wamid: 'wamid.SIGNED'));
        $server = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $signedBody, self::APP_SECRET),
        ];

        $this->call('POST', route('webhooks.whatsapp.receive'), [], [], [], $server, json_encode($this->payload(wamid: 'wamid.TAMPERED')))
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_a_valid_signature_is_accepted_and_meta_gets_an_immediate_ok(): void
    {
        Queue::fake();

        $this->webhook($this->payload())->assertOk()->assertContent('EVENT_RECEIVED');

        Queue::assertPushed(ProcessIncomingWhatsAppMessageJob::class, 1);
    }

    public function test_without_an_app_secret_the_signature_is_not_checked(): void
    {
        Queue::fake();
        config(['services.whatsapp.app_secret' => null]);

        $this->webhook($this->payload(), null)->assertOk();

        Queue::assertPushed(ProcessIncomingWhatsAppMessageJob::class, 1);
    }

    public function test_the_webhook_is_public_and_exempt_from_the_csrf_check(): void
    {
        foreach (['webhooks.whatsapp.verify', 'webhooks.whatsapp.receive'] as $name) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();

            $this->assertNotContains('auth', $middleware);
            $this->assertNotContains(EnsureUserHasActiveHotel::class, $middleware);
        }

        $this->assertContains('webhooks/*', app(PreventRequestForgery::class)->getExcludedPaths());
    }

    // Routing to the right hotel

    public function test_a_text_message_is_queued_for_the_hotel_that_owns_the_phone_number_id(): void
    {
        Queue::fake();

        $this->webhook($this->payload(self::PHONE_ID_A, 'wamid.IN7', 'Quiero reservar', 'text', '5215598765432', 'Pedro Gómez'))->assertOk();

        Queue::assertPushed(ProcessIncomingWhatsAppMessageJob::class, fn (ProcessIncomingWhatsAppMessageJob $job) => $job->hotelId === $this->hotelA->id
            && $job->fromPhone === '5215598765432'
            && $job->contactName === 'Pedro Gómez'
            && $job->externalMessageId === 'wamid.IN7'
            && $job->messageType === 'text'
            && $job->textBody === 'Quiero reservar');
    }

    public function test_each_phone_number_id_is_routed_to_its_own_hotel(): void
    {
        Queue::fake();

        $this->webhook($this->payload(self::PHONE_ID_B, 'wamid.B1'))->assertOk();

        Queue::assertPushed(ProcessIncomingWhatsAppMessageJob::class, 1);
        Queue::assertPushed(ProcessIncomingWhatsAppMessageJob::class, fn (ProcessIncomingWhatsAppMessageJob $job) => $job->hotelId === $this->hotelB->id);
        Queue::assertNotPushed(ProcessIncomingWhatsAppMessageJob::class, fn (ProcessIncomingWhatsAppMessageJob $job) => $job->hotelId === $this->hotelA->id);
    }

    public function test_one_notification_with_messages_for_two_hotels_queues_each_one_for_its_hotel(): void
    {
        Queue::fake();

        $a = $this->payload(self::PHONE_ID_A, 'wamid.A1');
        $b = $this->payload(self::PHONE_ID_B, 'wamid.B1');
        $combined = ['object' => 'whatsapp_business_account', 'entry' => [...$a['entry'], ...$b['entry']]];
        $combined['entry'][0]['changes'][0]['value']['messages'][] = ['from' => self::GUEST_PHONE, 'id' => 'wamid.A2', 'type' => 'text', 'text' => ['body' => 'Otra pregunta']];

        $this->webhook($combined)->assertOk();

        Queue::assertPushed(ProcessIncomingWhatsAppMessageJob::class, 3);
        Queue::assertPushed(ProcessIncomingWhatsAppMessageJob::class, fn ($job) => $job->hotelId === $this->hotelA->id && $job->externalMessageId === 'wamid.A1');
        Queue::assertPushed(ProcessIncomingWhatsAppMessageJob::class, fn ($job) => $job->hotelId === $this->hotelA->id && $job->externalMessageId === 'wamid.A2');
        Queue::assertPushed(ProcessIncomingWhatsAppMessageJob::class, fn ($job) => $job->hotelId === $this->hotelB->id && $job->externalMessageId === 'wamid.B1');
    }

    public function test_delivery_statuses_are_ignored(): void
    {
        Queue::fake();

        $statusOnly = ['object' => 'whatsapp_business_account', 'entry' => [['id' => 'W', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp',
            'metadata' => ['phone_number_id' => self::PHONE_ID_A],
            'statuses' => [['id' => 'wamid.OUT', 'status' => 'delivered', 'recipient_id' => self::GUEST_PHONE]],
        ]]]]]];

        $this->webhook($statusOnly)->assertOk();

        Queue::assertNothingPushed();
    }

    public function test_messages_for_an_unknown_disabled_or_inactive_hotel_are_dropped_with_a_200(): void
    {
        Queue::fake();

        $this->webhook($this->payload('999999999999999'))->assertOk();

        $this->hotelA->update(['whatsapp_enabled' => false]);
        $this->webhook($this->payload(self::PHONE_ID_A))->assertOk();

        $this->hotelA->update(['whatsapp_enabled' => true, 'is_active' => false]);
        $this->webhook($this->payload(self::PHONE_ID_A))->assertOk();

        Queue::assertNothingPushed();
    }

    public function test_a_non_text_message_is_queued_with_its_type(): void
    {
        Queue::fake();

        $this->webhook($this->payload(wamid: 'wamid.AUDIO', type: 'audio'))->assertOk();

        Queue::assertPushed(ProcessIncomingWhatsAppMessageJob::class, fn (ProcessIncomingWhatsAppMessageJob $job) => $job->messageType === 'audio' && $job->textBody === null);
    }

    public function test_malformed_payloads_are_answered_with_a_200_and_queue_nothing(): void
    {
        Queue::fake();

        $this->webhook([])->assertOk();
        $this->webhook(['entry' => 'nope'])->assertOk();
        $this->webhook(['entry' => [['changes' => [['value' => ['messages' => [['from' => '', 'id' => '']]]]]]]])->assertOk();
        $this->webhook(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => self::PHONE_ID_A], 'messages' => [['text' => ['body' => 'sin id']]]]]]]]])->assertOk();

        $this->call('POST', route('webhooks.whatsapp.receive'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', '{not json', self::APP_SECRET),
        ], '{not json')->assertOk();

        Queue::assertNothingPushed();
    }

    // The conversation and the AI answer

    public function test_a_text_message_is_answered_by_the_ai_and_sent_back_through_the_whatsapp_cloud_api(): void
    {
        $this->fakeHttp([$this->modelReply('¡Hola Lucía! Sí tenemos disponibilidad.')]);

        $this->webhook($this->payload(wamid: 'wamid.IN1', text: 'Hola, ¿tienen lugar este fin?'))->assertOk();

        $conversation = AiConversation::query()->firstOrFail();

        $this->assertSame($this->hotelA->id, $conversation->hotel_id);
        $this->assertSame(AiConversationChannel::Whatsapp, $conversation->channel);
        $this->assertSame(self::GUEST_PHONE, $conversation->external_id);
        $this->assertSame('Lucía Ramírez', $conversation->guest_name);
        $this->assertSame('+'.self::GUEST_PHONE, $conversation->guest_phone);
        $this->assertSame(AiConversationStatus::Active, $conversation->status);

        $messages = $conversation->messages()->orderBy('id')->get();

        $this->assertCount(2, $messages);
        $this->assertSame(AiMessageRole::User, $messages[0]->role);
        $this->assertSame('Hola, ¿tienen lugar este fin?', $messages[0]->content);
        $this->assertSame('wamid.IN1', $messages[0]->external_message_id);
        $this->assertSame(AiMessageRole::Assistant, $messages[1]->role);
        $this->assertSame('¡Hola Lucía! Sí tenemos disponibilidad.', $messages[1]->content);
        $this->assertSame('wamid.OUT', $messages[1]->external_message_id);

        // The model got the context of the hotel the number belongs to.
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'openrouter.ai')
            && str_contains($request['messages'][0]['content'], 'Posada Los Arcos')
            && ! str_contains($request['messages'][0]['content'], 'Casa Bugambilia'));

        // And the answer went to the guest with the token and the number of that hotel.
        Http::assertSent(fn (Request $request) => $request->url() === 'https://graph.facebook.com/v21.0/'.self::PHONE_ID_A.'/messages'
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer '.self::TOKEN_A)
            && $request->data() === [
                'messaging_product' => 'whatsapp',
                'to' => self::GUEST_PHONE,
                'type' => 'text',
                'text' => ['body' => '¡Hola Lucía! Sí tenemos disponibilidad.'],
            ]);
        $this->assertSame(1, $this->requestsTo('graph.facebook.com'));
    }

    public function test_the_conversation_continues_while_it_is_open_and_the_ai_remembers_it(): void
    {
        $this->fakeHttp([$this->modelReply('Primera respuesta'), $this->modelReply('Segunda respuesta')]);

        $this->webhook($this->payload(wamid: 'wamid.IN1', text: 'Primera pregunta'));
        $this->webhook($this->payload(wamid: 'wamid.IN2', text: 'Segunda pregunta'));

        $this->assertSame(1, AiConversation::query()->count());
        $this->assertSame(4, AiMessage::query()->count());

        $secondCall = Http::recorded(fn (Request $request) => str_contains($request->url(), 'openrouter.ai'))->last()[0];
        $contents = array_column($secondCall['messages'], 'content');

        $this->assertContains('Primera pregunta', $contents);
        $this->assertContains('Primera respuesta', $contents);
        $this->assertContains('Segunda pregunta', $contents);
    }

    public function test_a_guest_who_writes_after_the_conversation_was_closed_gets_a_new_one(): void
    {
        $closed = $this->whatsappConversation(status: AiConversationStatus::Closed);
        $this->fakeHttp();

        $this->webhook($this->payload())->assertOk();

        $this->assertSame(2, AiConversation::query()->count());
        $this->assertSame(0, $closed->messages()->count());
        $this->assertSame(AiConversationStatus::Active, AiConversation::query()->latest('id')->firstOrFail()->status);
    }

    public function test_the_most_recent_open_conversation_of_the_guest_is_the_one_used(): void
    {
        $old = $this->whatsappConversation();
        $old->update(['last_message_at' => now()->subDays(3)]);
        $recent = $this->whatsappConversation();
        $this->fakeHttp();

        $this->webhook($this->payload())->assertOk();

        $this->assertSame(0, $old->messages()->count());
        $this->assertSame(2, $recent->messages()->count());
        $this->assertSame(2, AiConversation::query()->count());
    }

    public function test_different_guests_and_different_hotels_never_share_a_conversation(): void
    {
        $this->fakeHttp([$this->modelReply(), $this->modelReply(), $this->modelReply()]);

        $this->webhook($this->payload(self::PHONE_ID_A, 'wamid.A1', from: '5215511111111'));
        $this->webhook($this->payload(self::PHONE_ID_A, 'wamid.A2', from: '5215522222222'));
        // The same guest writes to the other hotel.
        $this->webhook($this->payload(self::PHONE_ID_B, 'wamid.B1', from: '5215511111111'));

        $this->assertSame(3, AiConversation::query()->count());
        $this->assertSame(2, AiConversation::query()->where('hotel_id', $this->hotelA->id)->count());
        $this->assertSame(1, AiConversation::query()->where('hotel_id', $this->hotelB->id)->count());
    }

    public function test_a_webhook_for_one_hotel_never_creates_anything_in_another_hotel(): void
    {
        $this->fakeHttp();

        $this->webhook($this->payload(self::PHONE_ID_A))->assertOk();

        $this->assertSame(0, AiConversation::query()->where('hotel_id', $this->hotelB->id)->count());
        $this->assertSame(0, AiMessage::query()->where('hotel_id', $this->hotelB->id)->count());
        $this->assertSame(2, AiMessage::query()->where('hotel_id', $this->hotelA->id)->count());

        // The token of the other hotel was never used.
        Http::assertNotSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer '.self::TOKEN_B));
    }

    public function test_the_name_of_the_contact_is_saved_when_the_conversation_had_none(): void
    {
        $conversation = $this->whatsappConversation();
        $conversation->update(['guest_name' => null]);
        $this->fakeHttp();

        $this->webhook($this->payload(name: 'Lucía Ramírez'))->assertOk();

        $this->assertSame('Lucía Ramírez', $conversation->fresh()->guest_name);
    }

    // Idempotency

    public function test_the_same_message_received_twice_is_processed_and_answered_only_once(): void
    {
        $this->fakeHttp([$this->modelReply('Una sola respuesta'), $this->modelReply('No debería haber una segunda')]);

        $this->webhook($this->payload(wamid: 'wamid.SAME'))->assertOk();
        $this->webhook($this->payload(wamid: 'wamid.SAME'))->assertOk();
        $this->webhook($this->payload(wamid: 'wamid.SAME'))->assertOk();

        $this->assertSame(1, AiConversation::query()->count());
        $this->assertSame(1, AiMessage::query()->where('external_message_id', 'wamid.SAME')->count());
        $this->assertSame(2, AiMessage::query()->count());
        $this->assertSame(1, $this->requestsTo('openrouter.ai'));
        $this->assertSame(1, $this->requestsTo('graph.facebook.com'));
    }

    public function test_the_same_message_id_in_another_hotel_is_a_different_message(): void
    {
        $this->fakeHttp([$this->modelReply(), $this->modelReply()]);

        $this->webhook($this->payload(self::PHONE_ID_A, 'wamid.SHARED'));
        $this->webhook($this->payload(self::PHONE_ID_B, 'wamid.SHARED'));

        $this->assertSame(2, AiConversation::query()->count());
        $this->assertSame(2, $this->requestsTo('graph.facebook.com'));
    }

    public function test_a_retry_after_a_failed_delivery_only_sends_the_stored_reply_again(): void
    {
        Http::fake([
            'openrouter.ai/*' => Http::response($this->modelReply('Aquí tienes la información')),
            'graph.facebook.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'Service unavailable']], 503)
                ->push(['messages' => [['id' => 'wamid.OUT2']]], 200),
        ]);

        try {
            $this->runJob($this->job());
            $this->fail('The delivery failure should have been thrown so the queue retries it.');
        } catch (WhatsAppException $exception) {
            $this->assertTrue($exception->isRetryable());
        }

        $reply = AiMessage::query()->where('role', AiMessageRole::Assistant)->firstOrFail();
        $this->assertNull($reply->external_message_id);

        // The queue retries the same job: the guest message is not processed again, only the reply goes out.
        $this->runJob($this->job());
        // And a third time (Meta resends the webhook): nothing else happens.
        $this->runJob($this->job());

        $this->assertSame('wamid.OUT2', $reply->fresh()->external_message_id);
        $this->assertSame(2, AiMessage::query()->count());
        $this->assertSame(1, $this->requestsTo('openrouter.ai'));
        $this->assertSame(2, $this->requestsTo('graph.facebook.com'));
    }

    // Human handoff

    public function test_a_handed_off_conversation_keeps_the_guest_message_but_gets_no_ai_answer(): void
    {
        $conversation = $this->whatsappConversation(status: AiConversationStatus::HandedOff);
        $conversation->update(['last_message_at' => now()->subHour()]);
        Http::fake();

        $this->webhook($this->payload(wamid: 'wamid.IN9', text: 'Sigo esperando respuesta'))->assertOk();

        $messages = $conversation->messages()->get();

        $this->assertCount(1, $messages);
        $this->assertSame(AiMessageRole::User, $messages[0]->role);
        $this->assertSame('Sigo esperando respuesta', $messages[0]->content);
        $this->assertSame('wamid.IN9', $messages[0]->external_message_id);
        $this->assertTrue($conversation->fresh()->last_message_at->equalTo(now()));
        $this->assertSame(AiConversationStatus::HandedOff, $conversation->fresh()->status);

        Http::assertNothingSent();
        $this->assertSame(1, AiConversation::query()->count());
    }

    public function test_a_non_text_message_in_a_handed_off_conversation_is_stored_as_a_note_without_any_reply(): void
    {
        $conversation = $this->whatsappConversation(status: AiConversationStatus::HandedOff);
        Http::fake();

        $this->webhook($this->payload(wamid: 'wamid.PIC', type: 'image'))->assertOk();

        $this->assertSame('[El huésped envió un mensaje de tipo «image», que no se puede leer.]', $conversation->messages()->firstOrFail()->content);
        Http::assertNothingSent();
    }

    public function test_the_ai_answers_again_once_the_conversation_is_resumed(): void
    {
        $conversation = $this->whatsappConversation(status: AiConversationStatus::HandedOff);
        $this->fakeHttp([$this->modelReply('Ya estoy de vuelta')]);

        $this->webhook($this->payload(wamid: 'wamid.IN1'));
        $this->assertSame(0, $this->requestsTo('openrouter.ai'));

        $this->actingAs($this->receptionist)
            ->patch(route('app.ai-receptionist.conversations.resume', $conversation))
            ->assertSessionHas('success', 'Listo, la recepcionista IA volvió a atender esta conversación.');

        $this->assertSame(AiConversationStatus::Active, $conversation->fresh()->status);

        auth()->logout();
        $this->webhook($this->payload(wamid: 'wamid.IN2', text: '¿Hay alguien?'));

        $this->assertSame(1, $this->requestsTo('openrouter.ai'));
        $this->assertSame(1, $this->requestsTo('graph.facebook.com'));
        $this->assertSame(3, $conversation->messages()->count());
    }

    // Messages that are not text

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonTextTypes(): array
    {
        return ['audio' => ['audio'], 'image' => ['image'], 'sticker' => ['sticker'], 'document' => ['document'], 'location' => ['location'], 'video' => ['video']];
    }

    #[DataProvider('nonTextTypes')]
    public function test_a_message_that_is_not_text_gets_a_fixed_answer_without_using_the_ai(string $type): void
    {
        $this->fakeHttp();

        $this->webhook($this->payload(wamid: 'wamid.MEDIA', type: $type))->assertOk();

        $this->assertSame(0, $this->requestsTo('openrouter.ai'));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'graph.facebook.com')
            && $request['text']['body'] === 'Por el momento solo puedo leer mensajes de texto. ¿Me podrías escribir en qué te puedo ayudar?'
            && $request['to'] === self::GUEST_PHONE);

        $messages = AiMessage::query()->orderBy('id')->get();

        $this->assertCount(2, $messages);
        $this->assertSame("[El huésped envió un mensaje de tipo «{$type}», que no se puede leer.]", $messages[0]->content);
        $this->assertSame('wamid.MEDIA', $messages[0]->external_message_id);
        $this->assertSame(AiMessageRole::Assistant, $messages[1]->role);
        $this->assertSame('wamid.OUT', $messages[1]->external_message_id);
    }

    public function test_a_repeated_non_text_message_is_answered_only_once(): void
    {
        $this->fakeHttp();

        $this->webhook($this->payload(wamid: 'wamid.MEDIA', type: 'audio'));
        $this->webhook($this->payload(wamid: 'wamid.MEDIA', type: 'audio'));

        $this->assertSame(1, $this->requestsTo('graph.facebook.com'));
    }

    public function test_the_type_stored_in_the_note_is_cleaned_up(): void
    {
        $this->fakeHttp();

        $this->runJob($this->job(wamid: 'wamid.ODD', type: '<script>X1', text: null));

        $this->assertSame('[El huésped envió un mensaje de tipo «scriptx», que no se puede leer.]', AiMessage::query()->orderBy('id')->firstOrFail()->content);
    }

    // Errors

    /**
     * @return array<string, array{0: int, 1: bool}>
     */
    public static function whatsappFailures(): array
    {
        return [
            'server error' => [500, true],
            'bad gateway' => [502, true],
            'rate limited' => [429, true],
            'bad request' => [400, false],
            'invalid token' => [401, false],
            'forbidden' => [403, false],
        ];
    }

    #[DataProvider('whatsappFailures')]
    public function test_the_client_says_whether_a_failure_is_worth_retrying(int $status, bool $retryable): void
    {
        $this->fakeHttp(whatsappStatus: $status);

        try {
            app(WhatsAppCloudClient::class)->sendText($this->hotelA, self::GUEST_PHONE, 'Hola');
            $this->fail('A WhatsAppException was expected.');
        } catch (WhatsAppException $exception) {
            $this->assertSame($retryable, $exception->isRetryable());
            $this->assertStringContainsString((string) $status, $exception->getMessage());
            $this->assertStringContainsString('Meta says no', $exception->getMessage());
            $this->assertStringNotContainsString(self::TOKEN_A, $exception->getMessage());
        }
    }

    public function test_the_job_throws_to_be_retried_when_meta_is_down_but_gives_up_when_the_token_is_rejected(): void
    {
        $this->fakeHttp(whatsappStatus: 503);

        $this->expectException(WhatsAppException::class);
        $this->runJob($this->job());
    }

    public function test_a_rejected_token_does_not_make_the_job_retry(): void
    {
        $this->fakeHttp(whatsappStatus: 401);

        $this->runJob($this->job());

        // The reply stays stored; the job ended without throwing, so the queue does not retry it for nothing.
        $this->assertSame(2, AiMessage::query()->count());
        $this->assertNull(AiMessage::query()->where('role', AiMessageRole::Assistant)->firstOrFail()->external_message_id);
        $this->assertSame(1, $this->requestsTo('graph.facebook.com'));
    }

    public function test_a_connection_failure_is_retryable(): void
    {
        Http::fake(['graph.facebook.com/*' => fn () => throw new ConnectionException('timeout')]);

        try {
            app(WhatsAppCloudClient::class)->sendText($this->hotelA, self::GUEST_PHONE, 'Hola');
            $this->fail('A WhatsAppException was expected.');
        } catch (WhatsAppException $exception) {
            $this->assertTrue($exception->isRetryable());
        }
    }

    public function test_the_client_refuses_to_send_without_a_token_or_a_phone_number_id(): void
    {
        Http::fake();
        $hotel = Hotel::factory()->create(['whatsapp_phone_number_id' => null, 'whatsapp_access_token' => null]);

        try {
            app(WhatsAppCloudClient::class)->sendText($hotel, self::GUEST_PHONE, 'Hola');
            $this->fail('A WhatsAppException was expected.');
        } catch (WhatsAppException $exception) {
            $this->assertFalse($exception->isRetryable());
        }

        Http::assertNothingSent();
    }

    public function test_a_failed_ai_answer_drops_the_guest_message_so_the_retry_can_answer_it(): void
    {
        Http::fake([
            'openrouter.ai/*' => Http::sequence()->push(['error' => ['message' => 'overloaded']], 500)->push($this->modelReply('Ya sí pude responder')),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OUT']]]),
        ]);

        try {
            $this->runJob($this->job());
            $this->fail('The AI failure should have been thrown so the queue retries it.');
        } catch (OpenRouterException) {
            $this->assertSame(0, AiMessage::query()->count());
            $this->assertSame(0, $this->requestsTo('graph.facebook.com'));
        }

        $this->runJob($this->job());

        $this->assertSame(2, AiMessage::query()->count());
        $this->assertSame(1, $this->requestsTo('graph.facebook.com'));
    }

    public function test_when_the_ai_fails_for_good_the_guest_gets_an_apology_instead_of_silence(): void
    {
        $this->fakeHttp();

        $this->job()->failed(OpenRouterException::requestFailed(500));

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'graph.facebook.com')
            && str_starts_with($request['text']['body'], 'Disculpa, tuve un problema'));
    }

    public function test_other_failures_do_not_send_an_apology(): void
    {
        $this->fakeHttp();

        $this->job()->failed(new \RuntimeException('boom'));

        Http::assertNothingSent();
    }

    public function test_a_job_for_a_hotel_that_turned_whatsapp_off_does_nothing(): void
    {
        Http::fake();
        $this->hotelA->update(['whatsapp_enabled' => false]);

        $this->runJob($this->job());

        $this->assertSame(0, AiConversation::query()->count());
        Http::assertNothingSent();
    }

    public function test_the_job_is_configured_to_retry_three_times_with_a_growing_wait(): void
    {
        $job = $this->job();

        $this->assertSame(3, $job->tries);
        $this->assertSame([10, 30, 60], $job->backoff);
    }

    // Reactivating the AI from the panel

    public function test_the_front_desk_can_give_a_conversation_back_to_the_ai(): void
    {
        foreach ([$this->owner, $this->manager, $this->receptionist] as $user) {
            $conversation = $this->whatsappConversation(status: AiConversationStatus::HandedOff);

            $this->actingAs($user)
                ->patch(route('app.ai-receptionist.conversations.resume', $conversation))
                ->assertRedirect(route('app.ai-receptionist.index', ['conversation' => $conversation->id]))
                ->assertSessionHas('success');

            $this->assertSame(AiConversationStatus::Active, $conversation->fresh()->status);
        }
    }

    public function test_housekeeping_cannot_reactivate_the_ai(): void
    {
        $conversation = $this->whatsappConversation(status: AiConversationStatus::HandedOff);

        $this->actingAs($this->housekeeper)
            ->patch(route('app.ai-receptionist.conversations.resume', $conversation))
            ->assertForbidden();

        $this->assertSame(AiConversationStatus::HandedOff, $conversation->fresh()->status);
    }

    public function test_only_a_handed_off_conversation_can_be_resumed(): void
    {
        foreach ([AiConversationStatus::Active, AiConversationStatus::Closed] as $status) {
            $conversation = $this->whatsappConversation(status: $status);

            $this->actingAs($this->owner)
                ->patch(route('app.ai-receptionist.conversations.resume', $conversation))
                ->assertSessionHas('error', 'Esta conversación no está transferida a recepción, así que no hay nada que reactivar.');

            $this->assertSame($status, $conversation->fresh()->status);
        }
    }

    public function test_a_hotel_cannot_reactivate_a_conversation_of_another_hotel(): void
    {
        $conversation = $this->whatsappConversation(status: AiConversationStatus::HandedOff);

        $this->actingAs($this->ownerB)
            ->patch(route('app.ai-receptionist.conversations.resume', $conversation))
            ->assertNotFound();

        $this->assertSame(AiConversationStatus::HandedOff, $conversation->fresh()->status);
    }

    public function test_the_panel_cannot_write_into_a_whatsapp_conversation(): void
    {
        $conversation = $this->whatsappConversation();
        Http::fake();

        $this->actingAs($this->owner)
            ->post(route('app.ai-receptionist.messages.store', $conversation), ['message' => 'Hola'])
            ->assertSessionHasErrors(['message' => 'Esta conversación es de un huésped real por WhatsApp. La recepcionista IA le contesta por ahí, no desde esta pantalla.']);

        Http::assertNothingSent();
        $this->assertSame(0, $conversation->messages()->count());
    }

    public function test_the_conversation_list_tells_whatsapp_from_the_simulator(): void
    {
        $whatsapp = $this->whatsappConversation(status: AiConversationStatus::HandedOff);
        $simulator = AiConversation::factory()->for($this->hotelA)->create(['last_message_at' => now()->subDay()]);

        $this->actingAs($this->receptionist)
            ->get(route('app.ai-receptionist.index', ['conversation' => $whatsapp->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/AiReceptionist/Index')
                ->where('conversations.0.id', $whatsapp->id)
                ->where('conversations.0.channel', 'whatsapp')
                ->where('conversations.0.is_whatsapp', true)
                ->where('conversations.0.panel_can_send', false)
                ->where('conversations.0.can_resume', true)
                ->where('conversations.1.id', $simulator->id)
                ->where('conversations.1.is_whatsapp', false)
                ->where('conversations.1.panel_can_send', true)
                ->where('conversations.1.can_resume', false));
    }

    // Connection settings and the token

    private function settings(array $overrides = []): array
    {
        return [
            'whatsapp_enabled' => true,
            'whatsapp_phone_number_id' => '333333333333333',
            'whatsapp_access_token' => 'EAAG-new-token',
            ...$overrides,
        ];
    }

    public function test_the_access_token_is_stored_encrypted_and_hidden_from_every_array_form(): void
    {
        $raw = DB::table('hotels')->where('id', $this->hotelA->id)->value('whatsapp_access_token');

        $this->assertNotSame(self::TOKEN_A, $raw);
        $this->assertStringNotContainsString(self::TOKEN_A, (string) $raw);
        $this->assertSame(self::TOKEN_A, Crypt::decryptString($raw));

        $hotel = $this->hotelA->fresh();

        $this->assertSame(self::TOKEN_A, $hotel->whatsapp_access_token);
        $this->assertArrayNotHasKey('whatsapp_access_token', $hotel->toArray());
        $this->assertStringNotContainsString(self::TOKEN_A, $hotel->toJson());
        $this->assertStringNotContainsString(self::TOKEN_A, (string) json_encode($hotel));
    }

    public function test_the_owner_saves_the_connection_and_the_token_is_never_sent_back_to_the_browser(): void
    {
        $this->actingAs($this->owner)
            ->from(route('app.ai-receptionist.index'))
            ->put(route('app.ai-receptionist.whatsapp.update'), $this->settings(['whatsapp_phone_number_id' => ' 333333333333333 ', 'whatsapp_access_token' => 'EAAG-brand-new-token']))
            ->assertRedirect(route('app.ai-receptionist.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Guardamos la conexión con WhatsApp.');

        $hotel = $this->hotelA->fresh();

        $this->assertTrue($hotel->whatsapp_enabled);
        $this->assertSame('333333333333333', $hotel->whatsapp_phone_number_id);
        $this->assertSame('EAAG-brand-new-token', $hotel->whatsapp_access_token);
        $this->assertNotSame('EAAG-brand-new-token', DB::table('hotels')->where('id', $hotel->id)->value('whatsapp_access_token'));

        $response = $this->get(route('app.ai-receptionist.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('whatsapp.enabled', true)
                ->where('whatsapp.phone_number_id', '333333333333333')
                ->where('whatsapp.has_whatsapp_token', true)
                ->where('whatsapp.webhook_url', url('/webhooks/whatsapp'))
                ->where('whatsapp.is_server_ready', true)
                ->missing('whatsapp.whatsapp_access_token')
                ->missing('whatsapp.access_token')
                ->missing('auth.hotel.whatsapp_access_token'));

        $content = $response->getContent();

        $this->assertStringNotContainsString('EAAG-brand-new-token', $content);
        $this->assertStringNotContainsString(self::TOKEN_A, $content);
    }

    public function test_an_empty_token_keeps_the_saved_one_and_a_new_one_replaces_it(): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.ai-receptionist.whatsapp.update'), $this->settings(['whatsapp_access_token' => '']))
            ->assertSessionHasNoErrors();

        $this->assertSame(self::TOKEN_A, $this->hotelA->fresh()->whatsapp_access_token);

        $this->put(route('app.ai-receptionist.whatsapp.update'), $this->settings(['whatsapp_access_token' => null]))->assertSessionHasNoErrors();
        $this->assertSame(self::TOKEN_A, $this->hotelA->fresh()->whatsapp_access_token);

        $this->put(route('app.ai-receptionist.whatsapp.update'), $this->settings(['whatsapp_access_token' => 'EAAG-rotated']))->assertSessionHasNoErrors();
        $this->assertSame('EAAG-rotated', $this->hotelA->fresh()->whatsapp_access_token);
    }

    public function test_the_connection_can_be_turned_off_without_losing_the_data(): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.ai-receptionist.whatsapp.update'), ['whatsapp_enabled' => false, 'whatsapp_phone_number_id' => self::PHONE_ID_A])
            ->assertSessionHasNoErrors();

        $hotel = $this->hotelA->fresh();

        $this->assertFalse($hotel->whatsapp_enabled);
        $this->assertSame(self::PHONE_ID_A, $hotel->whatsapp_phone_number_id);
        $this->assertSame(self::TOKEN_A, $hotel->whatsapp_access_token);

        // A switched-off hotel no longer receives anything.
        Queue::fake();
        auth()->logout();
        $this->webhook($this->payload())->assertOk();
        Queue::assertNothingPushed();
    }

    public function test_turning_it_on_needs_a_phone_number_id_and_a_token(): void
    {
        $fresh = Hotel::factory()->create();
        $owner = User::factory()->for($fresh)->role(UserRole::Owner)->create();

        $this->actingAs($owner)
            ->put(route('app.ai-receptionist.whatsapp.update'), ['whatsapp_enabled' => true])
            ->assertSessionHasErrors([
                'whatsapp_phone_number_id' => 'Para activar WhatsApp escribe el Phone Number ID de tu número.',
                'whatsapp_access_token' => 'Para activar WhatsApp escribe el Access Token.',
            ]);

        $this->put(route('app.ai-receptionist.whatsapp.update'), ['whatsapp_enabled' => true, 'whatsapp_phone_number_id' => '444444444444444'])
            ->assertSessionHasErrors(['whatsapp_access_token']);

        $this->put(route('app.ai-receptionist.whatsapp.update'), ['whatsapp_enabled' => true, 'whatsapp_access_token' => 'EAAG-x'])
            ->assertSessionHasErrors(['whatsapp_phone_number_id']);

        $this->assertFalse($fresh->fresh()->whatsapp_enabled);
    }

    public function test_a_hotel_with_a_saved_token_does_not_need_to_type_it_again_to_stay_connected(): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.ai-receptionist.whatsapp.update'), ['whatsapp_enabled' => true, 'whatsapp_phone_number_id' => self::PHONE_ID_A])
            ->assertSessionHasNoErrors();
    }

    public function test_a_phone_number_id_belongs_to_one_hotel_only(): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.ai-receptionist.whatsapp.update'), $this->settings(['whatsapp_phone_number_id' => self::PHONE_ID_B]))
            ->assertSessionHasErrors(['whatsapp_phone_number_id' => 'Ese Phone Number ID ya está conectado a otro hotel.']);

        $this->assertSame(self::PHONE_ID_A, $this->hotelA->fresh()->whatsapp_phone_number_id);
        $this->assertSame(self::PHONE_ID_B, $this->hotelB->fresh()->whatsapp_phone_number_id);

        // Its own number is fine.
        $this->put(route('app.ai-receptionist.whatsapp.update'), $this->settings(['whatsapp_phone_number_id' => self::PHONE_ID_A]))
            ->assertSessionHasNoErrors();
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidConnectionInputs(): array
    {
        return [
            'phone number id with letters' => [['whatsapp_phone_number_id' => 'abc123'], 'whatsapp_phone_number_id', 'El Phone Number ID solo lleva números. Cópialo tal cual de Meta.'],
            'phone number id too long' => [['whatsapp_phone_number_id' => str_repeat('1', 33)], 'whatsapp_phone_number_id', 'El Phone Number ID es muy largo, usa máximo 32 caracteres.'],
            'token too long' => [['whatsapp_access_token' => str_repeat('a', 1001)], 'whatsapp_access_token', 'El token es muy largo, usa máximo 1,000 caracteres.'],
            'switch missing' => [['whatsapp_enabled' => null], 'whatsapp_enabled', 'Indica si quieres activar la recepcionista IA en WhatsApp.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidConnectionInputs')]
    public function test_invalid_connection_values_are_rejected_with_a_friendly_message(array $input, string $field, string $message): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.ai-receptionist.whatsapp.update'), $this->settings($input))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertSame(self::TOKEN_A, $this->hotelA->fresh()->whatsapp_access_token);
    }

    public function test_only_the_owner_can_see_or_change_the_connection(): void
    {
        foreach ([$this->manager, $this->receptionist] as $user) {
            $this->actingAs($user)
                ->put(route('app.ai-receptionist.whatsapp.update'), $this->settings())
                ->assertForbidden();

            $response = $this->get(route('app.ai-receptionist.index'))
                ->assertInertia(fn (Assert $page) => $page->where('whatsapp', null));

            $this->assertStringNotContainsString(self::PHONE_ID_A, $response->getContent());
            $this->assertStringNotContainsString(self::TOKEN_A, $response->getContent());
        }

        $this->actingAs($this->housekeeper)->put(route('app.ai-receptionist.whatsapp.update'), $this->settings())->assertForbidden();

        $this->assertSame(self::PHONE_ID_A, $this->hotelA->fresh()->whatsapp_phone_number_id);
    }

    public function test_an_owner_only_changes_the_connection_of_their_own_hotel(): void
    {
        $this->actingAs($this->ownerB)
            ->put(route('app.ai-receptionist.whatsapp.update'), $this->settings([
                'hotel_id' => $this->hotelA->id,
                'whatsapp_phone_number_id' => '555555555555555',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('555555555555555', $this->hotelB->fresh()->whatsapp_phone_number_id);
        $this->assertSame(self::PHONE_ID_A, $this->hotelA->fresh()->whatsapp_phone_number_id);
        $this->assertSame(self::TOKEN_A, $this->hotelA->fresh()->whatsapp_access_token);
    }

    public function test_guests_are_redirected_to_login_from_the_new_panel_routes(): void
    {
        $conversation = $this->whatsappConversation(status: AiConversationStatus::HandedOff);

        $this->put(route('app.ai-receptionist.whatsapp.update'), $this->settings())->assertRedirect(route('login'));
        $this->patch(route('app.ai-receptionist.conversations.resume', $conversation))->assertRedirect(route('login'));
    }

    public function test_the_whatsapp_configuration_has_sensible_defaults(): void
    {
        $this->assertSame('v21.0', config('services.whatsapp.graph_version'));
        $this->assertArrayHasKey('verify_token', config('services.whatsapp'));
        $this->assertArrayHasKey('app_secret', config('services.whatsapp'));
    }
}
