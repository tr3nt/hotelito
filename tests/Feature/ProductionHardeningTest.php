<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Supplies\UpdateSupplyStatusAction;
use App\Enums\SupplyStatus;
use App\Enums\UserRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Mail\HotelReportMail;
use App\Models\AiConversation;
use App\Models\Hotel;
use App\Models\Supply;
use App\Models\User;
use App\Notifications\LowSupplyAlertNotification;
use App\Services\Ai\AiToolContext;
use App\Services\Ai\AiTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * What production needs: the mail provider's quota is protected (report emails and supply alerts)
 * and people see the Hotelito error pages instead of the framework's.
 */
class ProductionHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $owner;

    private User $receptionist;

    private User $housekeeper;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.openrouter.api_key' => 'test-key',
            'services.openrouter.base_url' => 'https://openrouter.ai/api/v1',
        ]);

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);
        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->housekeeper = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();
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
     * @return array<string, mixed>
     */
    private function textReply(string $content): array
    {
        return ['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]]];
    }

    /**
     * The model answers every message by asking to email a report, then says it is done.
     */
    private function fakeReportRequests(int $messages, string $reportType = 'low_supplies'): void
    {
        $sequence = Http::sequence();

        foreach (range(1, $messages) as $number) {
            $sequence->push($this->toolReply('send_report_email', ['recipient_email' => 'gerencia@example.com', 'report_type' => $reportType], "call_{$number}"));
            $sequence->push($this->textReply('Listo.'));
        }

        Http::fake(['openrouter.ai/*' => $sequence]);
    }

    /**
     * @return array<string, mixed>
     */
    private function sendReportThroughTheChat(User $user): array
    {
        return $this->actingAs($user)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Mándame los insumos'])
            ->assertOk()
            ->json('conversation.timeline');
    }

    /**
     * Run the tool directly, as the model would when answering one message.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function sendReport(User $user, ?string $email = 'gerencia@example.com', string $reportType = 'low_supplies'): array
    {
        $conversation = AiConversation::factory()->for($user->hotel)->create();

        return app(AiTools::class)->execute(
            $conversation,
            'send_report_email',
            json_encode(['recipient_email' => $email, 'report_type' => $reportType]),
            new AiToolContext($user),
        );
    }

    // Report emails: limits per person and per hotel

    public function test_a_person_can_email_five_reports_an_hour_and_the_sixth_is_blocked(): void
    {
        // The wait is read as "1 hora" only if the clock did not move a second between the first report and the last.
        $this->freezeTime();
        Mail::fake();
        $this->fakeReportRequests(6);

        foreach (range(1, 5) as $number) {
            $timeline = $this->sendReportThroughTheChat($this->owner);

            $this->assertSame('Envió reporte por correo', $timeline[array_key_last($timeline) - 1]['label'], "report {$number}");
        }

        Mail::assertSentCount(5);

        $timeline = $this->sendReportThroughTheChat($this->owner);

        // The sixth is refused: nothing is sent and the chip says the report could not be sent.
        Mail::assertSentCount(5);
        Mail::assertSent(HotelReportMail::class, 5);
        $this->assertSame('No pudo enviar el reporte', $timeline[array_key_last($timeline) - 1]['label']);

        // What the model learns is a clear message in Spanish with how long to wait.
        $tool = collect(Http::recorded())
            ->map(fn (array $pair): array => $pair[0]->data()['messages'])
            ->last();
        $result = json_decode(collect($tool)->where('role', 'tool')->last()['content'], true);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('máximo de 5 reportes por correo en esta hora', $result['error']);
        $this->assertStringContainsString('aproximadamente 1 hora', $result['error']);
        $this->assertSame(5, RateLimiter::attempts("ai-report-email:user:{$this->owner->id}"));
    }

    public function test_the_wait_tells_how_long_until_the_person_can_send_again_and_the_limit_resets(): void
    {
        Mail::fake();

        foreach (range(1, 5) as $ignored) {
            $this->assertTrue($this->sendReport($this->owner)['ok']);
        }

        $this->travel(25)->minutes();
        $blocked = $this->sendReport($this->owner);
        $this->assertFalse($blocked['ok']);
        $this->assertStringContainsString('aproximadamente 35 minutos', $blocked['error']);

        $this->travel(34)->minutes();
        $this->travel(30)->seconds();
        $this->assertStringContainsString('menos de un minuto', $this->sendReport($this->owner)['error']);

        $this->travel(31)->seconds();
        $this->assertTrue($this->sendReport($this->owner)['ok']);
        Mail::assertSentCount(6);
    }

    public function test_the_limit_is_per_person_so_a_colleague_can_still_send(): void
    {
        Mail::fake();

        foreach (range(1, 5) as $ignored) {
            $this->sendReport($this->owner);
        }

        $this->assertFalse($this->sendReport($this->owner)['ok']);
        $this->assertTrue($this->sendReport($this->receptionist)['ok']);
        Mail::assertSentCount(6);
    }

    public function test_the_hotel_can_email_twenty_reports_a_day_and_the_next_is_blocked_while_another_hotel_keeps_its_own_limit(): void
    {
        Mail::fake();
        Http::fake();
        $senders = collect(range(1, 5))->map(fn () => User::factory()->for($this->hotelA)->role(UserRole::Manager)->create());

        // Four people send five reports each: 20 in the day, none of them over their own limit.
        foreach ($senders->take(4) as $sender) {
            foreach (range(1, 5) as $ignored) {
                $this->assertTrue($this->sendReport($sender)['ok']);
            }
        }

        Mail::assertSentCount(20);

        // A fifth person, with an empty personal counter, is stopped by the hotel's limit.
        $blocked = $this->sendReport($senders->last());
        $this->assertFalse($blocked['ok']);
        $this->assertStringContainsString('El hotel ya alcanzó el máximo de 20 reportes por correo de hoy', $blocked['error']);
        $this->assertStringContainsString('aproximadamente 24 horas', $blocked['error']);
        $this->assertSame(0, RateLimiter::attempts("ai-report-email:user:{$senders->last()->id}"));
        Mail::assertSentCount(20);

        // Hotel B has its own counters, untouched.
        $this->assertSame(0, RateLimiter::attempts("ai-report-email:hotel:{$this->hotelB->id}"));
        $this->assertTrue($this->sendReport($this->ownerB)['ok']);
        $this->assertSame(1, RateLimiter::attempts("ai-report-email:hotel:{$this->hotelB->id}"));
        $this->assertSame(20, RateLimiter::attempts("ai-report-email:hotel:{$this->hotelA->id}"));
        Mail::assertSentCount(21);

        // A new day: the hotel can send again.
        $this->travel(24)->hours();
        $this->travel(1)->minutes();
        $this->assertTrue($this->sendReport($senders->last())['ok']);
    }

    public function test_requests_that_fail_validation_or_permissions_do_not_use_up_the_quota(): void
    {
        Mail::fake();

        $this->assertFalse($this->sendReport($this->owner, 'no-es-un-correo')['ok']);
        $this->assertFalse($this->sendReport($this->owner, 'gerencia@example.com', 'guests_list')['ok']);
        $this->assertFalse($this->sendReport($this->receptionist, 'gerencia@example.com', 'monthly_balance')['ok']);
        $this->assertFalse($this->sendReport($this->housekeeper)['ok']);

        foreach ([$this->owner, $this->receptionist, $this->housekeeper] as $user) {
            $this->assertSame(0, RateLimiter::attempts("ai-report-email:user:{$user->id}"));
        }

        $this->assertSame(0, RateLimiter::attempts("ai-report-email:hotel:{$this->hotelA->id}"));
        Mail::assertNothingSent();
    }

    public function test_a_report_that_could_not_be_sent_does_not_use_up_the_quota(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('Connection could not be established with host smtp-relay.brevo.com'));

        $result = $this->sendReport($this->owner);

        $this->assertFalse($result['ok']);
        $this->assertSame(0, RateLimiter::attempts("ai-report-email:user:{$this->owner->id}"));
        $this->assertSame(0, RateLimiter::attempts("ai-report-email:hotel:{$this->hotelA->id}"));
    }

    public function test_a_blocked_report_does_not_count_as_the_one_email_of_the_message_nor_hit_the_limiters(): void
    {
        Mail::fake();

        foreach (range(1, 5) as $ignored) {
            $this->sendReport($this->owner);
        }

        $this->sendReport($this->owner);
        $this->sendReport($this->owner);

        $this->assertSame(5, RateLimiter::attempts("ai-report-email:user:{$this->owner->id}"));
        $this->assertSame(5, RateLimiter::attempts("ai-report-email:hotel:{$this->hotelA->id}"));
        Mail::assertSentCount(5);
    }

    // Supply alerts: one email per supply every six hours

    /**
     * @return array{Supply, User}
     */
    private function supplyWithOneRecipient(): array
    {
        // The owner is the only person who gets the alert: the reporter never receives their own.
        $supply = Supply::factory()->for($this->hotelA)->create(['name' => 'Papel higiénico']);

        return [$supply, $this->housekeeper];
    }

    private function reportSupply(Supply $supply, User $user, SupplyStatus $status): void
    {
        app(UpdateSupplyStatusAction::class)->handle($supply, $user, $status, null);
    }

    public function test_toggling_a_supply_back_to_low_right_away_sends_a_single_alert(): void
    {
        Notification::fake();
        [$supply, $reporter] = $this->supplyWithOneRecipient();

        $this->reportSupply($supply, $reporter, SupplyStatus::Low);
        $this->reportSupply($supply, $reporter, SupplyStatus::Sufficient);
        $this->reportSupply($supply, $reporter, SupplyStatus::Low);

        Notification::assertSentToTimes($this->owner, LowSupplyAlertNotification::class, 1);
        Notification::assertSentTimes(LowSupplyAlertNotification::class, 1);
        $this->assertSame(SupplyStatus::Low, $supply->fresh()->status);
    }

    public function test_the_same_supply_can_alert_again_after_six_hours(): void
    {
        Notification::fake();
        [$supply, $reporter] = $this->supplyWithOneRecipient();

        $this->reportSupply($supply, $reporter, SupplyStatus::Low);
        $this->reportSupply($supply, $reporter, SupplyStatus::Sufficient);

        $this->travel(5)->hours();
        $this->travel(59)->minutes();
        $this->reportSupply($supply, $reporter, SupplyStatus::Low);
        Notification::assertSentTimes(LowSupplyAlertNotification::class, 1);

        $this->reportSupply($supply, $reporter, SupplyStatus::Sufficient);
        $this->travel(2)->minutes();
        $this->reportSupply($supply, $reporter, SupplyStatus::OutOfStock);
        Notification::assertSentTimes(LowSupplyAlertNotification::class, 2);
    }

    public function test_the_cooldown_belongs_to_each_supply(): void
    {
        Notification::fake();
        [$supply, $reporter] = $this->supplyWithOneRecipient();
        $other = Supply::factory()->for($this->hotelA)->create(['name' => 'Jabón de manos']);

        $this->reportSupply($supply, $reporter, SupplyStatus::Low);
        $this->reportSupply($other, $reporter, SupplyStatus::OutOfStock);

        Notification::assertSentTimes(LowSupplyAlertNotification::class, 2);
    }

    public function test_the_status_is_saved_even_when_the_alert_is_held_back_and_a_change_to_sufficient_never_alerts(): void
    {
        Notification::fake();
        [$supply, $reporter] = $this->supplyWithOneRecipient();

        $this->actingAs($reporter)->patch(route('app.supplies.status.update', $supply), ['status' => 'low'])->assertRedirect();
        $this->actingAs($reporter)->patch(route('app.supplies.status.update', $supply), ['status' => 'sufficient'])->assertRedirect();
        $this->actingAs($reporter)->patch(route('app.supplies.status.update', $supply), ['status' => 'out_of_stock'])->assertRedirect();

        $this->assertSame(SupplyStatus::OutOfStock, $supply->fresh()->status);
        Notification::assertSentTimes(LowSupplyAlertNotification::class, 1);
    }

    public function test_the_cooldown_does_not_start_when_nobody_can_receive_the_alert(): void
    {
        Notification::fake();
        $this->owner->forceFill(['is_active' => false])->save();
        [$supply, $reporter] = $this->supplyWithOneRecipient();

        $this->reportSupply($supply, $reporter, SupplyStatus::Low);

        Notification::assertNothingSent();
        $this->assertSame(0, RateLimiter::attempts("supply-alert:{$supply->id}"));

        $this->owner->forceFill(['is_active' => true])->save();
        $this->reportSupply($supply, $reporter, SupplyStatus::Sufficient);
        $this->reportSupply($supply, $reporter, SupplyStatus::Low);

        Notification::assertSentTimes(LowSupplyAlertNotification::class, 1);
    }

    // Error pages

    public function test_a_page_that_does_not_exist_shows_the_error_page_with_a_404(): void
    {
        $this->get('/esta-pagina-no-existe')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404));
    }

    public function test_a_section_without_permission_shows_the_error_page_with_a_403(): void
    {
        $this->actingAs($this->housekeeper)
            ->get(route('app.reservations.index'))
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Error')
                ->where('status', 403)
                ->where('auth.user.id', $this->housekeeper->id));

        $this->actingAs($this->receptionist)
            ->get(route('app.settings.edit'))
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 403));
    }

    public function test_the_error_page_also_answers_navigation_inside_the_app(): void
    {
        $this->actingAs($this->receptionist)
            ->get(route('app.team.index'), [
                'X-Inertia' => 'true',
                'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/')),
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->assertForbidden()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'Error')
            ->assertJsonPath('props.status', 403);
    }

    public function test_requests_that_expect_json_keep_their_json_errors(): void
    {
        $this->actingAs($this->housekeeper)
            ->getJson(route('app.ai-receptionist.widget.show'))
            ->assertForbidden()
            ->assertJsonMissingPath('component');

        $this->getJson('/esta-pagina-no-existe')->assertNotFound()->assertJsonMissingPath('component');
    }

    /**
     * @return array<string, array{int, \Closure}>
     */
    public static function failures(): array
    {
        return [
            'session expired' => [419, fn () => throw new TokenMismatchException],
            'unexpected problem' => [500, fn () => throw new RuntimeException('Algo se rompió')],
            'maintenance' => [503, fn () => abort(503)],
        ];
    }

    #[DataProvider('failures')]
    public function test_session_expired_unexpected_and_maintenance_errors_use_the_error_page(int $status, \Closure $failure): void
    {
        Route::middleware('web')->get('/__test/failure', $failure);
        config(['app.debug' => false]);

        $this->get('/__test/failure')
            ->assertStatus($status)
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', $status));
    }

    public function test_while_developing_an_unexpected_error_keeps_the_debug_page(): void
    {
        Route::middleware('web')->get('/__test/failure', fn () => throw new RuntimeException('Algo se rompió'));
        config(['app.debug' => true]);

        $this->get('/__test/failure')
            ->assertStatus(500)
            ->assertSee('Algo se rompió');
    }

    public function test_in_production_an_unexpected_error_never_shows_the_debug_page(): void
    {
        Route::middleware('web')->get('/__test/failure', fn () => throw new RuntimeException('Secreto interno'));
        config(['app.debug' => true]);
        $this->app['env'] = 'production';

        $this->get('/__test/failure')
            ->assertStatus(500)
            ->assertDontSee('Secreto interno')
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 500));
    }

    public function test_a_network_failure_of_the_ai_still_answers_in_json_not_with_an_error_page(): void
    {
        Http::fake(['openrouter.ai/*' => fn () => throw new ConnectionException('timeout')]);

        $this->actingAs($this->owner)
            ->postJson(route('app.ai-receptionist.widget.messages.store'), ['content' => 'Hola'])
            ->assertOk()
            ->assertJsonPath('conversation', null);
    }
}
