<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ChargeCategory;
use App\Enums\ReservationStatus;
use App\Enums\SupplyCategory;
use App\Enums\SupplyStatus;
use App\Enums\UserRole;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\ReservationCharge;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Supply;
use App\Models\User;
use App\Notifications\LowSupplyAlertNotification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class SuppliesAndMinibarTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $owner;

    private User $manager;

    private User $receptionist;

    private User $housekeeper;

    private User $inactiveManager;

    private User $inactiveOwner;

    private User $ownerB;

    private User $housekeeperB;

    private Room $room;

    private Guest $guest;

    private Reservation $reservation;

    private Supply $water;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);

        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create(['name' => 'María Hernández']);
        $this->manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create(['name' => 'Luisa Fernández']);
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create(['name' => 'Diego Ríos']);
        $this->housekeeper = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create(['name' => 'Rosa Martínez']);
        $this->inactiveManager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->inactive()->create();
        $this->inactiveOwner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->inactive()->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();
        $this->housekeeperB = User::factory()->for($this->hotelB)->role(UserRole::Housekeeping)->create();

        $roomType = RoomType::factory()->for($this->hotelA)->create(['base_price' => 1000]);
        $this->room = Room::factory()->for($this->hotelA)->create(['room_type_id' => $roomType->id, 'name' => '103']);
        // ASCII on purpose, so a leak is easy to find in the raw page.
        $this->guest = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Mariana', 'last_name' => 'Lopez Quintana']);
        $this->reservation = $this->stay($this->hotelA, $this->room, $this->guest);

        $this->water = Supply::factory()->for($this->hotelA)->minibar(35)->create(['name' => 'Agua mineral 600ml']);
    }

    /**
     * A 3-night stay of $1,000 per night: lodging $3,000.
     */
    private function stay(Hotel $hotel, Room $room, Guest $guest, ReservationStatus $status = ReservationStatus::CheckedIn): Reservation
    {
        return Reservation::factory()
            ->for($hotel)
            ->state(['nightly_rate' => 1000])
            ->between('2026-11-27', '2026-11-30')
            ->withStatus($status)
            ->create(['room_id' => $room->id, 'guest_id' => $guest->id]);
    }

    private function userFor(string $role): User
    {
        return match ($role) {
            'owner' => $this->owner,
            'manager' => $this->manager,
            'receptionist' => $this->receptionist,
            'housekeeping' => $this->housekeeper,
        };
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function supplyPayload(array $overrides = []): array
    {
        return [
            'name' => 'Cerveza artesanal',
            'category' => SupplyCategory::Minibar->value,
            'sale_price' => '85',
            'notes' => null,
            'is_active' => true,
            ...$overrides,
        ];
    }

    private function supply(SupplyStatus $status = SupplyStatus::Sufficient, ?Hotel $hotel = null): Supply
    {
        return Supply::factory()->for($hotel ?? $this->hotelA)->withStatus($status)->create(['name' => 'Papel higiénico']);
    }

    // Access

    public function test_guests_are_redirected_to_login_from_every_supply_route(): void
    {
        $supply = $this->supply();

        $this->post(route('app.supplies.store'), [])->assertRedirect(route('login'));
        $this->put(route('app.supplies.update', $supply), [])->assertRedirect(route('login'));
        $this->delete(route('app.supplies.destroy', $supply))->assertRedirect(route('login'));
        $this->patch(route('app.supplies.status.update', $supply), [])->assertRedirect(route('login'));
        $this->post(route('app.housekeeping.rooms.minibar.store', $this->room), [])->assertRedirect(route('login'));
    }

    // Catalog: owner and manager

    /**
     * @return array<string, array{0: string}>
     */
    public static function rolesThatManageSupplies(): array
    {
        return ['owner' => ['owner'], 'manager' => ['manager']];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function rolesThatCannotManageSupplies(): array
    {
        return ['receptionist' => ['receptionist'], 'housekeeping' => ['housekeeping']];
    }

    #[DataProvider('rolesThatManageSupplies')]
    public function test_owners_and_managers_create_edit_and_delete_supplies(string $role): void
    {
        $this->actingAs($this->userFor($role))
            ->from(route('app.housekeeping.index', ['tab' => 'supplies']))
            ->post(route('app.supplies.store'), $this->supplyPayload([
                'hotel_id' => $this->hotelB->id,
                'status' => SupplyStatus::OutOfStock->value,
                'status_updated_by' => $this->ownerB->id,
            ]))
            ->assertRedirect(route('app.housekeeping.index', ['tab' => 'supplies']))
            ->assertSessionHas('success', 'Listo, agregamos «Cerveza artesanal» a los insumos.');

        $supply = Supply::query()->where('name', 'Cerveza artesanal')->firstOrFail();

        $this->assertSame($this->hotelA->id, $supply->hotel_id);
        $this->assertSame(SupplyCategory::Minibar, $supply->category);
        $this->assertSame('85.00', $supply->sale_price);
        $this->assertSame(SupplyStatus::Sufficient, $supply->status);
        $this->assertNull($supply->status_updated_by);
        $this->assertTrue($supply->is_active);

        $this->put(route('app.supplies.update', $supply), $this->supplyPayload(['name' => 'Cerveza de la casa', 'sale_price' => '90.50', 'notes' => 'Marca local']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Guardamos los cambios de «Cerveza de la casa».');

        $this->assertDatabaseHas('supplies', ['id' => $supply->id, 'name' => 'Cerveza de la casa', 'sale_price' => '90.50', 'notes' => 'Marca local']);

        $this->delete(route('app.supplies.destroy', $supply))
            ->assertSessionHas('success', 'Eliminamos «Cerveza de la casa» de los insumos.');

        $this->assertDatabaseMissing('supplies', ['id' => $supply->id]);
    }

    #[DataProvider('rolesThatCannotManageSupplies')]
    public function test_receptionists_and_housekeeping_get_403_when_changing_the_catalog(string $role): void
    {
        $supply = $this->supply();

        $this->actingAs($this->userFor($role));

        $this->post(route('app.supplies.store'), $this->supplyPayload())->assertForbidden();
        $this->put(route('app.supplies.update', $supply), $this->supplyPayload(['name' => 'Hackeado']))->assertForbidden();
        $this->delete(route('app.supplies.destroy', $supply))->assertForbidden();

        $this->assertDatabaseMissing('supplies', ['name' => 'Cerveza artesanal']);
        $this->assertDatabaseHas('supplies', ['id' => $supply->id, 'name' => 'Papel higiénico']);
    }

    public function test_only_minibar_products_keep_a_sale_price(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.supplies.store'), $this->supplyPayload(['name' => 'Jabón', 'category' => SupplyCategory::Bathroom->value, 'sale_price' => '50']))
            ->assertSessionHasNoErrors();

        $this->assertNull(Supply::query()->where('name', 'Jabón')->firstOrFail()->sale_price);

        // Changing a minibar product to another category drops its price too.
        $this->put(route('app.supplies.update', $this->water), $this->supplyPayload(['name' => 'Agua mineral 600ml', 'category' => SupplyCategory::Amenities->value, 'sale_price' => '35']))
            ->assertSessionHasNoErrors();

        $this->assertNull($this->water->fresh()->sale_price);
    }

    public function test_a_minibar_product_can_be_created_without_a_price_but_cannot_be_charged_yet(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.supplies.store'), $this->supplyPayload(['name' => 'Vino', 'sale_price' => null]))
            ->assertSessionHasNoErrors();

        $this->assertNull(Supply::query()->where('name', 'Vino')->firstOrFail()->sale_price);
        $this->assertCount(1, Supply::query()->sellableFromMinibar()->get());
    }

    public function test_purchase_quantity_can_be_set_on_creation_and_updated(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.supplies.store'), $this->supplyPayload(['name' => 'Papel higiénico', 'purchase_quantity' => '3 cajas de 24']))
            ->assertSessionHasNoErrors();

        $supply = Supply::query()->where('name', 'Papel higiénico')->firstOrFail();

        $this->assertSame('3 cajas de 24', $supply->purchase_quantity);

        $this->put(route('app.supplies.update', $supply), $this->supplyPayload(['name' => 'Papel higiénico', 'purchase_quantity' => '2 paquetes']))
            ->assertSessionHasNoErrors();

        $this->assertSame('2 paquetes', $supply->fresh()->purchase_quantity);
    }

    public function test_purchase_quantity_is_optional_and_can_be_null(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.supplies.store'), $this->supplyPayload(['name' => 'Toallas', 'purchase_quantity' => null]))
            ->assertSessionHasNoErrors();

        $this->assertNull(Supply::query()->where('name', 'Toallas')->firstOrFail()->purchase_quantity);

        $supply = Supply::factory()->for($this->hotelA)->create();

        $this->put(route('app.supplies.update', $supply), $this->supplyPayload(['purchase_quantity' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull($supply->fresh()->purchase_quantity);
    }

    public function test_creating_a_supply_without_data_shows_each_required_message(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.supplies.store'), [])
            ->assertSessionHasErrors([
                'name' => 'Escribe el nombre del insumo, por ejemplo «Papel higiénico».',
                'category' => 'Elige la categoría del insumo.',
            ]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidSupplyInputs(): array
    {
        return [
            'price of zero' => [['sale_price' => 0], 'sale_price', 'El precio de venta debe ser mayor a $0.00.'],
            'negative price' => [['sale_price' => -5], 'sale_price', 'El precio de venta debe ser mayor a $0.00.'],
            'price with three decimals' => [['sale_price' => '10.555'], 'sale_price', 'El precio solo puede tener hasta 2 decimales.'],
            'price that is not a number' => [['sale_price' => 'barato'], 'sale_price', 'El precio debe ser un número, por ejemplo 35 o 35.50.'],
            'unknown category' => [['category' => 'comida'], 'category', 'La categoría elegida no es válida. Elige una de la lista.'],
            'name too long' => [['name' => str_repeat('a', 121)], 'name', 'El nombre es muy largo, usa máximo 120 caracteres.'],
            'note too long' => [['notes' => str_repeat('a', 256)], 'notes', 'La nota es muy larga, usa máximo 255 caracteres.'],
            'purchase quantity too long' => [['purchase_quantity' => str_repeat('a', 101)], 'purchase_quantity', 'La cantidad a comprar es muy larga, usa máximo 100 caracteres.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidSupplyInputs')]
    public function test_invalid_supply_values_are_rejected_with_a_friendly_message(array $input, string $field, string $message): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.supplies.store'), $this->supplyPayload($input))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseMissing('supplies', ['name' => 'Cerveza artesanal']);
    }

    // Traffic light and the alert email

    public function test_housekeeping_reports_a_supply_as_low_and_owners_and_managers_get_the_email(): void
    {
        Notification::fake();
        $supply = $this->supply();

        $this->actingAs($this->housekeeper)
            ->patch(route('app.supplies.status.update', $supply), ['status' => 'low', 'notes' => 'Quedan 2 paquetes en bodega'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', '«Papel higiénico» ahora está: por terminarse.');

        $fresh = $supply->fresh();

        $this->assertSame(SupplyStatus::Low, $fresh->status);
        $this->assertSame('Quedan 2 paquetes en bodega', $fresh->notes);
        $this->assertSame($this->housekeeper->id, $fresh->status_updated_by);
        $this->assertTrue($fresh->status_updated_at->equalTo(now()));

        // Only the active owner and manager of this hotel.
        Notification::assertSentTo($this->owner, LowSupplyAlertNotification::class);
        Notification::assertSentTo($this->manager, LowSupplyAlertNotification::class);
        Notification::assertNotSentTo($this->receptionist, LowSupplyAlertNotification::class);
        Notification::assertNotSentTo($this->housekeeper, LowSupplyAlertNotification::class);
        Notification::assertNotSentTo($this->inactiveManager, LowSupplyAlertNotification::class);
        Notification::assertNotSentTo($this->inactiveOwner, LowSupplyAlertNotification::class);
        Notification::assertNotSentTo($this->ownerB, LowSupplyAlertNotification::class);
        Notification::assertSentTimes(LowSupplyAlertNotification::class, 2);
    }

    public function test_an_out_of_stock_report_also_sends_the_email(): void
    {
        Notification::fake();

        $this->actingAs($this->housekeeper)
            ->patch(route('app.supplies.status.update', $this->supply()), ['status' => 'out_of_stock'])
            ->assertSessionHasNoErrors();

        Notification::assertSentTimes(LowSupplyAlertNotification::class, 2);
    }

    public function test_the_alert_is_not_repeated_while_the_status_stays_the_same_or_when_it_improves(): void
    {
        Notification::fake();
        $supply = $this->supply();

        $this->actingAs($this->housekeeper);
        $report = fn (string $status) => $this->patch(route('app.supplies.status.update', $supply), ['status' => $status])->assertSessionHasNoErrors();

        $report('low');
        Notification::assertSentToTimes($this->owner, LowSupplyAlertNotification::class, 1);

        // Low again: nothing new.
        $report('low');
        Notification::assertSentToTimes($this->owner, LowSupplyAlertNotification::class, 1);

        // Back to sufficient is good news: no email.
        $report('sufficient');
        $report('sufficient');
        Notification::assertSentToTimes($this->owner, LowSupplyAlertNotification::class, 1);

        // Running low again after being restocked is a new alert, once the supply's 6-hour cooldown is over.
        $this->travel(7)->hours();
        $report('low');
        Notification::assertSentToTimes($this->owner, LowSupplyAlertNotification::class, 2);

        // Worse (out of stock) is a change; the same again is not.
        $this->travel(7)->hours();
        $report('out_of_stock');
        $report('out_of_stock');
        Notification::assertSentToTimes($this->owner, LowSupplyAlertNotification::class, 3);

        // From out of stock to low is still a change toward "low".
        $this->travel(7)->hours();
        $report('low');
        Notification::assertSentToTimes($this->owner, LowSupplyAlertNotification::class, 4);
        Notification::assertSentToTimes($this->manager, LowSupplyAlertNotification::class, 4);
    }

    public function test_the_person_who_made_the_report_does_not_get_the_email(): void
    {
        Notification::fake();

        $this->actingAs($this->owner)->patch(route('app.supplies.status.update', $this->supply()), ['status' => 'low']);

        Notification::assertNotSentTo($this->owner, LowSupplyAlertNotification::class);
        Notification::assertSentTo($this->manager, LowSupplyAlertNotification::class);

        Notification::fake();
        $this->actingAs($this->manager)->patch(route('app.supplies.status.update', $this->supply()), ['status' => 'out_of_stock']);

        Notification::assertNotSentTo($this->manager, LowSupplyAlertNotification::class);
        Notification::assertSentTo($this->owner, LowSupplyAlertNotification::class);
    }

    public function test_a_report_works_when_nobody_else_is_there_to_be_told(): void
    {
        Notification::fake();
        $hotel = Hotel::factory()->create();
        $onlyOwner = User::factory()->for($hotel)->role(UserRole::Owner)->create();
        $supply = $this->supply(hotel: $hotel);

        $this->actingAs($onlyOwner)
            ->patch(route('app.supplies.status.update', $supply), ['status' => 'low'])
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
        $this->assertSame(SupplyStatus::Low, $supply->fresh()->status);
    }

    public function test_a_mail_failure_does_not_block_the_report(): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('Mail server down'));
        $supply = $this->supply();

        $this->actingAs($this->housekeeper)
            ->patch(route('app.supplies.status.update', $supply), ['status' => 'out_of_stock'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame(SupplyStatus::OutOfStock, $supply->fresh()->status);
    }

    public function test_every_role_of_the_hotel_can_report_the_status(): void
    {
        Notification::fake();

        foreach (['owner', 'manager', 'receptionist', 'housekeeping'] as $role) {
            $supply = $this->supply();

            $this->actingAs($this->userFor($role))
                ->patch(route('app.supplies.status.update', $supply), ['status' => 'low'])
                ->assertSessionHasNoErrors();

            $this->assertSame(SupplyStatus::Low, $supply->fresh()->status);
        }
    }

    public function test_notes_follow_the_traffic_light(): void
    {
        Notification::fake();
        $supply = $this->supply();

        $this->actingAs($this->housekeeper);

        $this->patch(route('app.supplies.status.update', $supply), ['status' => 'low', 'notes' => '  Quedan 2 paquetes  ']);
        $this->assertSame('Quedan 2 paquetes', $supply->fresh()->notes);

        // Without a new note, a worse status keeps the old one.
        $this->patch(route('app.supplies.status.update', $supply), ['status' => 'out_of_stock']);
        $this->assertSame('Quedan 2 paquetes', $supply->fresh()->notes);

        // Back to sufficient clears the note, which described the shortage.
        $this->patch(route('app.supplies.status.update', $supply), ['status' => 'sufficient']);
        $this->assertNull($supply->fresh()->notes);
    }

    public function test_the_status_must_be_known_and_the_note_short(): void
    {
        $supply = $this->supply();

        $this->actingAs($this->housekeeper);

        $this->patch(route('app.supplies.status.update', $supply), ['status' => 'casi'])
            ->assertSessionHasErrors(['status' => 'El estado elegido no es válido. Elige uno de la lista.']);
        $this->patch(route('app.supplies.status.update', $supply), [])
            ->assertSessionHasErrors(['status' => 'Elige cuánto queda: suficiente, por terminarse o agotado.']);
        $this->patch(route('app.supplies.status.update', $supply), ['status' => 'low', 'notes' => str_repeat('a', 256)])
            ->assertSessionHasErrors(['notes' => 'La nota es muy larga, usa máximo 255 caracteres.']);

        $this->assertSame(SupplyStatus::Sufficient, $supply->fresh()->status);
    }

    public function test_the_email_is_short_and_clear_and_points_to_the_supplies_tab(): void
    {
        Notification::fake();
        $supply = $this->supply();
        $supply->category = SupplyCategory::Cleaning;
        $supply->save();

        $this->actingAs($this->housekeeper)
            ->patch(route('app.supplies.status.update', $supply), ['status' => 'out_of_stock', 'notes' => 'Se terminó el garrafón']);

        Notification::assertSentTo($this->owner, LowSupplyAlertNotification::class, function (LowSupplyAlertNotification $notification) {
            /** @var MailMessage $mail */
            $mail = $notification->toMail($this->owner);

            $this->assertSame(['mail'], $notification->via($this->owner));
            $this->assertSame('Agotado en Posada Los Arcos: Papel higiénico', $mail->subject);
            $this->assertSame('Hola, María Hernández', $mail->greeting);
            $this->assertSame(
                'En Posada Los Arcos reportaron que el insumo «Papel higiénico» (Limpieza (cloro, detergente)) ahora está: Agotado.',
                $mail->introLines[0],
            );
            $this->assertContains('Nota: Se terminó el garrafón', $mail->introLines);
            $this->assertContains('Lo reportó Rosa Martínez.', $mail->introLines);
            $this->assertSame('Revisar insumos', $mail->actionText);
            $this->assertSame(url('/app/housekeeping?tab=supplies'), $mail->actionUrl);

            return true;
        });
    }

    public function test_the_email_for_a_low_supply_says_so_and_skips_the_note_when_there_is_none(): void
    {
        $supply = $this->supply(SupplyStatus::Low);
        $mail = (new LowSupplyAlertNotification($supply, $this->housekeeper))->toMail($this->manager);

        $this->assertSame('Por terminarse en Posada Los Arcos: Papel higiénico', $mail->subject);
        $this->assertCount(2, $mail->introLines);
    }

    // Minibar

    public function test_housekeeping_records_a_minibar_consumption_with_the_price_of_the_server(): void
    {
        $this->actingAs($this->housekeeper)
            ->from(route('app.housekeeping.index'))
            ->post(route('app.housekeeping.rooms.minibar.store', $this->room), [
                'supply_id' => $this->water->id,
                'quantity' => 3,
                // None of these can be set by the client.
                'unit_price' => 1,
                'total_amount' => 1,
                'category' => 'spa',
                'reservation_id' => 999,
            ])
            ->assertRedirect(route('app.housekeeping.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Consumo de frigobar registrado en habitación 103.');

        $charge = ReservationCharge::query()->firstOrFail();

        $this->assertSame($this->reservation->id, $charge->reservation_id);
        $this->assertSame($this->hotelA->id, $charge->hotel_id);
        $this->assertSame($this->housekeeper->id, $charge->user_id);
        $this->assertSame(ChargeCategory::Bar, $charge->category);
        $this->assertSame('Frigobar: Agua mineral 600ml', $charge->description);
        $this->assertSame(3, $charge->quantity);
        $this->assertSame('35.00', $charge->unit_price);
        $this->assertSame('105.00', $charge->total_amount);

        $reservation = $this->reservation->fresh();

        $this->assertSame('3000.00', $reservation->lodging_amount);
        $this->assertSame('105.00', $reservation->extras_amount);
        $this->assertSame('3105.00', $reservation->total_amount);
    }

    public function test_minibar_consumptions_add_up_on_the_account_and_a_manager_can_report_them_too(): void
    {
        $beer = Supply::factory()->for($this->hotelA)->minibar(85.50)->create(['name' => 'Cerveza artesanal']);

        $this->actingAs($this->housekeeper)
            ->post(route('app.housekeeping.rooms.minibar.store', $this->room), ['supply_id' => $this->water->id, 'quantity' => 2, 'notes' => 'Turno de la tarde'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->manager)
            ->post(route('app.housekeeping.rooms.minibar.store', $this->room), ['supply_id' => $beer->id, 'quantity' => 1])
            ->assertSessionHasNoErrors();

        $reservation = $this->reservation->fresh();

        $this->assertSame('155.50', $reservation->extras_amount);
        $this->assertSame('3155.50', $reservation->total_amount);
        $this->assertDatabaseHas('reservation_charges', ['description' => 'Frigobar: Agua mineral 600ml', 'notes' => 'Turno de la tarde']);
    }

    public function test_the_answer_to_the_cleaning_staff_never_shows_the_guest_or_any_amount(): void
    {
        $response = $this->actingAs($this->housekeeper)
            ->post(route('app.housekeeping.rooms.minibar.store', $this->room), ['supply_id' => $this->water->id, 'quantity' => 2]);

        $message = session('success');

        $this->assertSame('Consumo de frigobar registrado en habitación 103.', $message);
        $this->assertStringNotContainsString('Mariana', $message);
        $this->assertStringNotContainsString('$', $message);
        $this->assertStringNotContainsString('70', $message);
        $response->assertSessionMissing('errors');
    }

    /**
     * @return array<string, array{0: ReservationStatus}>
     */
    public static function statusesWithoutAGuestInTheRoom(): array
    {
        return [
            'confirmed' => [ReservationStatus::Confirmed],
            'pending' => [ReservationStatus::Pending],
            'checked out' => [ReservationStatus::CheckedOut],
            'cancelled' => [ReservationStatus::Cancelled],
        ];
    }

    #[DataProvider('statusesWithoutAGuestInTheRoom')]
    public function test_a_room_without_a_checked_in_guest_is_rejected(ReservationStatus $status): void
    {
        $this->reservation->update(['status' => $status]);

        $this->actingAs($this->housekeeper)
            ->postJson(route('app.housekeeping.rooms.minibar.store', $this->room), ['supply_id' => $this->water->id, 'quantity' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room' => 'Esta habitación no tiene un huésped hospedado actualmente.']);

        $this->assertDatabaseCount('reservation_charges', 0);
        $this->assertSame('0.00', $this->reservation->fresh()->extras_amount);
    }

    public function test_a_room_with_no_reservation_at_all_is_rejected(): void
    {
        $emptyRoom = Room::factory()->for($this->hotelA)->create(['name' => '104']);

        $this->actingAs($this->housekeeper)
            ->postJson(route('app.housekeeping.rooms.minibar.store', $emptyRoom), ['supply_id' => $this->water->id, 'quantity' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('room');
    }

    public function test_the_charge_goes_to_the_guest_of_that_room_and_no_other(): void
    {
        $otherRoom = Room::factory()->for($this->hotelA)->create(['name' => '104']);
        $otherGuest = Guest::factory()->for($this->hotelA)->create();
        $other = $this->stay($this->hotelA, $otherRoom, $otherGuest);

        $this->actingAs($this->housekeeper)
            ->post(route('app.housekeeping.rooms.minibar.store', $otherRoom), ['supply_id' => $this->water->id, 'quantity' => 1])
            ->assertSessionHasNoErrors();

        $this->assertSame('35.00', $other->fresh()->extras_amount);
        $this->assertSame('0.00', $this->reservation->fresh()->extras_amount);
    }

    public function test_only_active_minibar_products_with_a_price_can_be_charged(): void
    {
        $inactive = Supply::factory()->for($this->hotelA)->minibar(40)->inactive()->create();
        $bathroom = Supply::factory()->for($this->hotelA)->create(['category' => SupplyCategory::Bathroom]);
        $withoutPrice = Supply::factory()->for($this->hotelA)->create(['category' => SupplyCategory::Minibar, 'sale_price' => null]);

        $this->actingAs($this->housekeeper);

        foreach ([$inactive, $bathroom, $withoutPrice] as $supply) {
            $this->postJson(route('app.housekeeping.rooms.minibar.store', $this->room), ['supply_id' => $supply->id, 'quantity' => 1])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['supply_id' => 'Ese producto no está disponible en el frigobar de tu hotel. Elige uno de la lista.']);
        }

        $this->assertDatabaseCount('reservation_charges', 0);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidMinibarInputs(): array
    {
        return [
            'no quantity' => [['quantity' => null], 'quantity', 'Indica cuántas piezas se consumieron.'],
            'zero pieces' => [['quantity' => 0], 'quantity', 'La cantidad debe ser de 1 a 20 piezas.'],
            'more than twenty' => [['quantity' => 21], 'quantity', 'La cantidad debe ser de 1 a 20 piezas.'],
            'not a whole number' => [['quantity' => 'dos'], 'quantity', 'La cantidad debe ser un número entero.'],
            'no product' => [['supply_id' => null], 'supply_id', 'Elige el producto que se consumió.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidMinibarInputs')]
    public function test_invalid_minibar_values_are_rejected_with_a_friendly_message(array $input, string $field, string $message): void
    {
        $this->actingAs($this->housekeeper)
            ->postJson(route('app.housekeeping.rooms.minibar.store', $this->room), [...['supply_id' => $this->water->id, 'quantity' => 1], ...$input])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message]);

        $this->assertDatabaseCount('reservation_charges', 0);
    }

    public function test_one_and_twenty_pieces_are_the_limits(): void
    {
        $this->actingAs($this->housekeeper);

        $this->post(route('app.housekeeping.rooms.minibar.store', $this->room), ['supply_id' => $this->water->id, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->post(route('app.housekeeping.rooms.minibar.store', $this->room), ['supply_id' => $this->water->id, 'quantity' => 20])->assertSessionHasNoErrors();

        $this->assertSame('735.00', $this->reservation->fresh()->extras_amount);
    }

    // What the cleaning board shows

    public function test_the_cleaning_board_gives_housekeeping_the_products_without_prices_or_guest_data(): void
    {
        Supply::factory()->for($this->hotelA)->minibar(40)->inactive()->create(['name' => 'Producto inactivo']);
        Supply::factory()->for($this->hotelA)->create(['name' => 'Jabón', 'category' => SupplyCategory::Bathroom]);

        $response = $this->actingAs($this->housekeeper)
            ->get(route('app.housekeeping.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Housekeeping/Index')
                ->has('minibarProducts', 1)
                ->where('minibarProducts.0', ['id' => $this->water->id, 'name' => 'Agua mineral 600ml'])
                ->missing('supplies.0.sale_price')
                ->missing('supplies.1.sale_price')
                ->has('supplyCategories', 6)
                ->has('supplyStatuses', 3));

        // Nothing about the guest or any amount anywhere in the page.
        $content = $response->getContent();
        $this->assertStringNotContainsString('Mariana', $content);
        $this->assertStringNotContainsString('Lopez', $content);
        $this->assertStringNotContainsString('1000', $content);
        $this->assertStringNotContainsString('sale_price', $content);
    }

    public function test_the_rooms_of_the_board_still_show_which_ones_are_occupied(): void
    {
        $this->room->update(['status' => 'cleaning']);

        $this->actingAs($this->housekeeper)
            ->get(route('app.housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('rooms.0.name', '103')
                ->where('rooms.0.is_occupied', true));
    }

    public function test_who_manages_supplies_sees_prices_and_inactive_products(): void
    {
        Supply::factory()->for($this->hotelA)->minibar(40)->inactive()->create(['name' => 'Producto inactivo']);

        $this->actingAs($this->manager)
            ->get(route('app.housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('supplies', 2)
                ->where('supplies.0.name', 'Agua mineral 600ml')
                ->where('supplies.0.sale_price', 35)
                ->where('supplies.1.is_active', false));
    }

    public function test_supplies_are_listed_with_the_ones_to_buy_first_and_alerts_counted(): void
    {
        Supply::factory()->for($this->hotelA)->withStatus(SupplyStatus::Low)->create(['name' => 'Cloro', 'category' => SupplyCategory::Cleaning]);
        Supply::factory()->for($this->hotelA)->withStatus(SupplyStatus::OutOfStock)->create(['name' => 'Shampoo']);
        Supply::factory()->for($this->hotelA)->withStatus(SupplyStatus::OutOfStock)->inactive()->create(['name' => 'Descontinuado']);

        $this->actingAs($this->housekeeper)
            ->get(route('app.housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('supplies', 3)
                ->where('supplies.0.name', 'Shampoo')
                ->where('supplies.0.status', 'out_of_stock')
                ->where('supplies.0.status_label', 'Agotado')
                ->where('supplies.1.name', 'Cloro')
                ->where('supplies.1.status_color', 'warning')
                ->where('supplies.2.name', 'Agua mineral 600ml')
                ->where('supplyAlerts', ['low' => 1, 'out_of_stock' => 1])
                ->where('filters.tab', 'rooms'));
    }

    public function test_the_supplies_tab_can_be_opened_from_a_link_and_shows_who_reported_last(): void
    {
        $supply = $this->supply();
        $this->actingAs($this->housekeeper)->patch(route('app.supplies.status.update', $supply), ['status' => 'low']);

        $this->get(route('app.housekeeping.index', ['tab' => 'supplies']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.tab', 'supplies')
                ->where('supplies.0.updated_by', 'Rosa Martínez')
                ->where('supplies.0.status_updated_at', now()->toIso8601String()));
    }

    // Dashboard

    public function test_the_dashboard_counts_the_active_supplies_that_need_restocking(): void
    {
        Supply::factory()->for($this->hotelA)->withStatus(SupplyStatus::Low)->count(2)->create();
        Supply::factory()->for($this->hotelA)->withStatus(SupplyStatus::OutOfStock)->create();
        Supply::factory()->for($this->hotelA)->withStatus(SupplyStatus::OutOfStock)->inactive()->create();
        Supply::factory()->for($this->hotelB)->withStatus(SupplyStatus::OutOfStock)->count(3)->create();

        $this->actingAs($this->owner)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.supplies_low', 2)
                ->where('stats.supplies_out_of_stock', 1)
                ->where('auth.can.manage_supplies', true));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function suppliesPermissionByRole(): array
    {
        return ['owner' => ['owner', true], 'manager' => ['manager', true], 'receptionist' => ['receptionist', false], 'housekeeping' => ['housekeeping', false]];
    }

    #[DataProvider('suppliesPermissionByRole')]
    public function test_the_supplies_permission_is_shared_for_every_role(string $role, bool $expected): void
    {
        $this->actingAs($this->userFor($role))
            ->get(route('app.housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manage_supplies', $expected));
    }

    // Tenant isolation

    public function test_a_hotel_does_not_see_the_supplies_of_another_hotel(): void
    {
        $this->supply(SupplyStatus::OutOfStock);

        $this->actingAs($this->housekeeperB)
            ->get(route('app.housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('supplies', 0)
                ->has('minibarProducts', 0)
                ->where('supplyAlerts', ['low' => 0, 'out_of_stock' => 0]));

        $this->actingAs($this->ownerB)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('stats.supplies_out_of_stock', 0));
    }

    public function test_a_hotel_gets_404_when_it_tries_to_change_a_supply_of_another_hotel(): void
    {
        Notification::fake();
        $supply = $this->supply();

        $this->actingAs($this->ownerB);

        $this->put(route('app.supplies.update', $supply), $this->supplyPayload(['name' => 'Hackeado']))->assertNotFound();
        $this->delete(route('app.supplies.destroy', $supply))->assertNotFound();
        $this->patch(route('app.supplies.status.update', $supply), ['status' => 'out_of_stock'])->assertNotFound();

        $this->actingAs($this->housekeeperB)
            ->patch(route('app.supplies.status.update', $supply), ['status' => 'out_of_stock'])
            ->assertNotFound();

        $this->assertDatabaseHas('supplies', ['id' => $supply->id, 'name' => 'Papel higiénico', 'status' => 'sufficient']);
        Notification::assertNothingSent();
    }

    public function test_an_alert_only_goes_to_the_team_of_the_hotel_of_the_supply(): void
    {
        Notification::fake();
        $supplyB = $this->supply(hotel: $this->hotelB);

        $this->actingAs($this->housekeeperB)
            ->patch(route('app.supplies.status.update', $supplyB), ['status' => 'low'])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($this->ownerB, LowSupplyAlertNotification::class);
        Notification::assertNotSentTo($this->owner, LowSupplyAlertNotification::class);
        Notification::assertNotSentTo($this->manager, LowSupplyAlertNotification::class);
    }

    public function test_a_hotel_gets_404_when_charging_a_room_of_another_hotel(): void
    {
        $this->actingAs($this->housekeeperB)
            ->postJson(route('app.housekeeping.rooms.minibar.store', $this->room), ['supply_id' => $this->water->id, 'quantity' => 1])
            ->assertNotFound();

        $this->assertDatabaseCount('reservation_charges', 0);
        $this->assertSame('0.00', $this->reservation->fresh()->extras_amount);
    }

    public function test_a_hotel_cannot_charge_a_minibar_product_of_another_hotel_to_its_own_room(): void
    {
        $roomB = Room::factory()->for($this->hotelB)->create(['name' => '103']);
        $guestB = Guest::factory()->for($this->hotelB)->create();
        $reservationB = $this->stay($this->hotelB, $roomB, $guestB);

        $this->actingAs($this->housekeeperB)
            ->postJson(route('app.housekeeping.rooms.minibar.store', $roomB), ['supply_id' => $this->water->id, 'quantity' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['supply_id' => 'Ese producto no está disponible en el frigobar de tu hotel. Elige uno de la lista.']);

        $this->assertDatabaseCount('reservation_charges', 0);
        $this->assertSame('0.00', $reservationB->fresh()->extras_amount);
    }

    // Enums and model

    public function test_the_supply_enums_expose_label_icon_color_and_options(): void
    {
        $this->assertSame(
            [
                ['value' => 'bathroom', 'label' => 'Baño (papel, jabón, shampoo)', 'icon' => 'mdi-shower', 'color' => 'info'],
                ['value' => 'cleaning', 'label' => 'Limpieza (cloro, detergente)', 'icon' => 'mdi-spray-bottle', 'color' => 'secondary'],
                ['value' => 'linens', 'label' => 'Blancos y toallas', 'icon' => 'mdi-bed-outline', 'color' => 'primary'],
                ['value' => 'amenities', 'label' => 'Amenidades (café, agua de cortesía)', 'icon' => 'mdi-coffee-outline', 'color' => 'accent'],
                ['value' => 'minibar', 'label' => 'Frigobar (bebidas y snacks a la venta)', 'icon' => 'mdi-fridge-outline', 'color' => 'warning'],
                ['value' => 'other', 'label' => 'Otros insumos', 'icon' => 'mdi-package-variant-closed', 'color' => 'grey'],
            ],
            SupplyCategory::options(),
        );
        $this->assertSame(
            [
                ['value' => 'sufficient', 'label' => 'Suficiente', 'color' => 'success', 'icon' => 'mdi-check-circle-outline'],
                ['value' => 'low', 'label' => 'Por terminarse', 'color' => 'warning', 'icon' => 'mdi-alert-outline'],
                ['value' => 'out_of_stock', 'label' => 'Agotado', 'color' => 'error', 'icon' => 'mdi-close-circle-outline'],
            ],
            SupplyStatus::options(),
        );
        $this->assertFalse(SupplyStatus::Sufficient->needsRestock());
        $this->assertTrue(SupplyStatus::Low->needsRestock());
        $this->assertTrue(SupplyStatus::OutOfStock->needsRestock());
    }

    public function test_a_new_supply_is_sufficient_and_active_by_default(): void
    {
        $supply = new Supply(['name' => 'Cloro', 'category' => SupplyCategory::Cleaning]);

        $this->assertSame(SupplyStatus::Sufficient, $supply->status);
        $this->assertTrue($supply->is_active);
        $this->assertSame($this->hotelA->id, $this->water->hotel_id);
        $this->assertNull($this->water->updatedBy);
    }
}
