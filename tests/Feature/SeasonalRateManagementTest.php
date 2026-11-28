<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SeasonalRateType;
use App\Enums\UserRole;
use App\Models\AiConversation;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SeasonalRate;
use App\Models\User;
use App\Services\Ai\AiTools;
use App\Services\Pricing\RoomPricingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SeasonalRateManagementTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $owner;

    private User $manager;

    private User $receptionist;

    private User $housekeeper;

    private User $ownerB;

    private RoomType $standard;

    private RoomType $suite;

    private RoomType $typeOfB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);

        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create();
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->housekeeper = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();

        $this->standard = RoomType::factory()->for($this->hotelA)->create(['name' => 'Habitación Estándar', 'base_price' => 1000, 'max_guests' => 2]);
        $this->suite = RoomType::factory()->for($this->hotelA)->create(['name' => 'Suite Los Arcos', 'base_price' => 2000, 'max_guests' => 4]);
        $this->typeOfB = RoomType::factory()->for($this->hotelB)->create(['name' => 'Master Suite', 'base_price' => 3000]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function rate(array $attributes = [], ?Hotel $hotel = null): SeasonalRate
    {
        return SeasonalRate::factory()->for($hotel ?? $this->hotelA)->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Día de Muertos',
            'room_type_id' => null,
            'start_date' => '2026-10-31',
            'end_date' => '2026-11-03',
            'type' => 'percentage',
            'value' => 25,
            ...$overrides,
        ];
    }

    private function price(RoomType $roomType, string $checkIn, string $checkOut): array
    {
        return app(RoomPricingService::class)
            ->calculate($roomType, CarbonImmutable::parse($checkIn), CarbonImmutable::parse($checkOut))
            ->toArray();
    }

    // CRUD and permissions

    /**
     * @return array<string, array{UserRole}>
     */
    public static function rolesThatManageRates(): array
    {
        return ['owner' => [UserRole::Owner], 'manager' => [UserRole::Manager]];
    }

    #[DataProvider('rolesThatManageRates')]
    public function test_owners_and_managers_can_create_edit_toggle_and_delete_seasons(UserRole $role): void
    {
        $user = User::factory()->for($this->hotelA)->role($role)->create();

        $this->actingAs($user)
            ->post(route('app.seasonal-rates.store'), $this->payload())
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Listo, creamos la temporada «Día de Muertos».');

        $rate = SeasonalRate::query()->firstOrFail();

        $this->assertSame($this->hotelA->id, $rate->hotel_id);
        $this->assertSame(SeasonalRateType::Percentage, $rate->type);
        $this->assertSame('25.00', $rate->value);
        $this->assertTrue($rate->is_active);
        $this->assertSame('2026-10-31', $rate->start_date->toDateString());

        $this->put(route('app.seasonal-rates.update', $rate), $this->payload(['name' => 'Todos Santos', 'value' => -15, 'end_date' => '2026-11-02']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Guardamos los cambios de la temporada «Todos Santos».');

        $rate->refresh();
        $this->assertSame('Todos Santos', $rate->name);
        $this->assertSame('-15.00', $rate->value);
        $this->assertSame('2026-11-02', $rate->end_date->toDateString());

        $this->patch(route('app.seasonal-rates.toggle-active', $rate))
            ->assertSessionHas('success', 'La temporada «Todos Santos» quedó inactiva y ya no se aplica a las nuevas reservas.');
        $this->assertFalse($rate->fresh()->is_active);

        $this->patch(route('app.seasonal-rates.toggle-active', $rate))
            ->assertSessionHas('success', 'La temporada «Todos Santos» ya está activa y se aplicará a las nuevas reservas.');
        $this->assertTrue($rate->fresh()->is_active);

        $this->delete(route('app.seasonal-rates.destroy', $rate))
            ->assertSessionHas('success', 'Eliminamos la temporada «Todos Santos».');
        $this->assertDatabaseCount('seasonal_rates', 0);
    }

    public function test_a_fixed_price_season_for_a_room_type_can_be_created(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.seasonal-rates.store'), $this->payload([
                'name' => 'Año Nuevo', 'type' => 'fixed_price', 'room_type_id' => $this->suite->id, 'value' => 4500,
            ]))
            ->assertSessionHasNoErrors();

        $rate = SeasonalRate::query()->firstOrFail();

        $this->assertSame(SeasonalRateType::FixedPrice, $rate->type);
        $this->assertSame($this->suite->id, $rate->room_type_id);
        $this->assertSame('4500.00', $rate->value);
    }

    public function test_a_season_can_be_created_as_inactive_and_the_hotel_id_in_the_payload_is_ignored(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.seasonal-rates.store'), $this->payload(['is_active' => false, 'hotel_id' => $this->hotelB->id]))
            ->assertSessionHasNoErrors();

        $rate = SeasonalRate::query()->withoutGlobalScopes()->firstOrFail();

        $this->assertFalse($rate->is_active);
        $this->assertSame($this->hotelA->id, $rate->hotel_id);
    }

    public function test_receptionists_can_see_the_seasons_but_cannot_change_them(): void
    {
        $rate = $this->rate(['name' => 'Navidad']);

        $this->actingAs($this->receptionist)
            ->get(route('app.seasonal-rates.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/SeasonalRates/Index')
                ->where('auth.can.manage_rooms', false)
                ->has('seasonalRates', 1));

        $this->post(route('app.seasonal-rates.store'), $this->payload())->assertForbidden();
        $this->put(route('app.seasonal-rates.update', $rate), $this->payload(['name' => 'Hackeada']))->assertForbidden();
        $this->patch(route('app.seasonal-rates.toggle-active', $rate))->assertForbidden();
        $this->delete(route('app.seasonal-rates.destroy', $rate))->assertForbidden();

        $this->assertSame('Navidad', $rate->fresh()->name);
        $this->assertTrue($rate->fresh()->is_active);
        $this->assertDatabaseCount('seasonal_rates', 1);
    }

    public function test_housekeeping_staff_get_a_403_in_the_whole_module(): void
    {
        $rate = $this->rate();

        $this->actingAs($this->housekeeper);

        $this->get(route('app.seasonal-rates.index'))->assertForbidden();
        $this->post(route('app.seasonal-rates.store'), $this->payload())->assertForbidden();
        $this->put(route('app.seasonal-rates.update', $rate), $this->payload())->assertForbidden();
        $this->patch(route('app.seasonal-rates.toggle-active', $rate))->assertForbidden();
        $this->delete(route('app.seasonal-rates.destroy', $rate))->assertForbidden();
        $this->get(route('app.reservations.available-rooms', ['check_in_date' => '2026-12-01', 'check_out_date' => '2026-12-02']))->assertForbidden();
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get(route('app.seasonal-rates.index'))->assertRedirect(route('login'));
        $this->post(route('app.seasonal-rates.store'), $this->payload())->assertRedirect(route('login'));
    }

    public function test_the_list_is_ordered_by_date_and_exposes_what_the_page_needs(): void
    {
        $this->rate(['name' => 'Navidad', 'start_date' => '2026-12-12', 'end_date' => '2027-01-06', 'value' => 35]);
        $this->rate(['name' => 'Día de Muertos', 'start_date' => '2026-10-31', 'end_date' => '2026-11-03', 'value' => 25]);
        $this->rate(['name' => 'Año Nuevo', 'start_date' => '2026-12-30', 'end_date' => '2027-01-01', 'is_active' => false])
            ->update(['type' => SeasonalRateType::FixedPrice, 'value' => 4500, 'room_type_id' => $this->suite->id]);
        $this->rate(['name' => 'De otro hotel'], $this->hotelB);

        $this->actingAs($this->owner)
            ->get(route('app.seasonal-rates.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('seasonalRates', 3)
                ->where('seasonalRates.0.name', 'Día de Muertos')
                ->where('seasonalRates.0.type', 'percentage')
                ->where('seasonalRates.0.type_label', 'Porcentaje sobre tarifa base')
                ->where('seasonalRates.0.room_type_id', null)
                ->where('seasonalRates.0.room_type_name', null)
                ->where('seasonalRates.0.start_date', '2026-10-31')
                ->where('seasonalRates.0.value', 25)
                ->where('seasonalRates.2.name', 'Año Nuevo')
                ->where('seasonalRates.2.room_type_name', 'Suite Los Arcos')
                ->where('seasonalRates.2.value', 4500)
                ->where('seasonalRates.2.is_active', false)
                ->has('roomTypes', 2)
                ->where('types', [
                    ['value' => 'percentage', 'label' => 'Porcentaje sobre tarifa base'],
                    ['value' => 'fixed_price', 'label' => 'Precio fijo por noche (MXN)'],
                ]));
    }

    public function test_a_room_type_with_seasons_cannot_be_deleted(): void
    {
        $this->rate(['room_type_id' => $this->suite->id, 'name' => 'Suite en Navidad']);

        $this->actingAs($this->owner)
            ->delete(route('app.room-types.destroy', $this->suite))
            ->assertSessionHas('error', 'No puedes eliminar «Suite Los Arcos» porque tiene temporadas con tarifa propia. Elimina o cambia esas temporadas primero.');

        $this->assertDatabaseHas('room_types', ['id' => $this->suite->id]);
    }

    // Validation

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'no name' => [['name' => ''], 'name', 'Escribe el nombre de la temporada, por ejemplo «Semana Santa».'],
            'no start date' => [['start_date' => ''], 'start_date', 'Elige la fecha en que empieza la temporada.'],
            'wrong date format' => [['end_date' => '31/12/2026'], 'end_date', 'La fecha de fin no es válida.'],
            'ends before it starts' => [['start_date' => '2026-12-20', 'end_date' => '2026-12-19'], 'end_date', 'La fecha de fin debe ser igual o posterior a la de inicio.'],
            'unknown type' => [['type' => 'discount'], 'type', 'El tipo de tarifa elegido no es válido.'],
            'no value' => [['value' => ''], 'value', 'Escribe el porcentaje o el precio de la temporada.'],
            'value is not a number' => [['value' => 'mucho'], 'value', 'El valor debe ser un número, por ejemplo 40 o -15.'],
            'too many decimals' => [['value' => 12.345], 'value', 'El valor solo puede tener hasta 2 decimales.'],
            'percentage of zero' => [['value' => 0], 'value', 'El porcentaje no puede ser 0. Usa un número positivo para subir el precio o negativo para bajarlo.'],
            'percentage below -90' => [['value' => -90.5], 'value', 'El porcentaje debe estar entre -90 y 500.'],
            'percentage above 500' => [['value' => 500.01], 'value', 'El porcentaje debe estar entre -90 y 500.'],
            'fixed price without room type' => [['type' => 'fixed_price', 'value' => 4500], 'room_type_id', 'El precio fijo necesita un tipo de habitación. Elige uno o usa un porcentaje para todo el hotel.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_seasons_are_rejected_with_a_message_in_spanish(array $overrides, string $field, string $message): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.seasonal-rates.store'), $this->payload($overrides))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('seasonal_rates', 0);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidFixedPrices(): array
    {
        return ['zero' => [0], 'negative' => [-100]];
    }

    #[DataProvider('invalidFixedPrices')]
    public function test_a_fixed_price_must_be_greater_than_zero(mixed $value): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.seasonal-rates.store'), $this->payload(['type' => 'fixed_price', 'room_type_id' => $this->suite->id, 'value' => $value]))
            ->assertSessionHasErrors(['value' => 'El precio fijo debe ser mayor a $0.00 MXN.']);
    }

    public function test_the_edges_of_the_allowed_values_are_accepted(): void
    {
        $this->actingAs($this->owner);

        foreach ([-90, 500, 0.5, -0.01] as $value) {
            $this->post(route('app.seasonal-rates.store'), $this->payload(['value' => $value]))->assertSessionHasNoErrors();
        }

        // A one-day season: start and end on the same date.
        $this->post(route('app.seasonal-rates.store'), $this->payload(['start_date' => '2026-12-12', 'end_date' => '2026-12-12']))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('seasonal_rates', 5);
    }

    // Night by night pricing

    public function test_a_stay_is_priced_night_by_night_with_the_exact_sum(): void
    {
        // Night of Dec 23 is normal; nights of Dec 24 and 25 are +50%.
        $this->rate(['name' => 'Navidad', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 50]);

        $price = $this->price($this->standard, '2026-12-23', '2026-12-26');

        $this->assertSame(3, $price['nights']);
        $this->assertSame(1000.0, $price['base_rate']);
        $this->assertSame(4000.0, $price['total_amount']);
        $this->assertSame(1333.33, $price['average_nightly_rate']);
        $this->assertTrue($price['has_seasonal_rates']);
        $this->assertSame(['Navidad'], $price['applied_seasons']);
        $this->assertSame([
            ['date' => '2026-12-23', 'rate' => 1000.0, 'season_name' => null],
            ['date' => '2026-12-24', 'rate' => 1500.0, 'season_name' => 'Navidad'],
            ['date' => '2026-12-25', 'rate' => 1500.0, 'season_name' => 'Navidad'],
        ], $price['breakdown']);
    }

    public function test_a_stay_without_seasons_costs_the_base_rate(): void
    {
        $this->rate(['start_date' => '2026-12-24', 'end_date' => '2026-12-26']);

        $price = $this->price($this->standard, '2026-12-01', '2026-12-04');

        $this->assertSame(3000.0, $price['total_amount']);
        $this->assertSame(1000.0, $price['average_nightly_rate']);
        $this->assertFalse($price['has_seasonal_rates']);
        $this->assertSame([], $price['applied_seasons']);
        $this->assertSame([null, null, null], array_column($price['breakdown'], 'season_name'));
    }

    /**
     * @return array<string, array{string, string, list<string|null>}>
     */
    public static function seasonBoundaries(): array
    {
        return [
            'check-out on the first day of the season' => ['2026-12-22', '2026-12-24', [null, null]],
            'first day of the season is charged' => ['2026-12-23', '2026-12-25', [null, 'Navidad']],
            'last day of the season is charged' => ['2026-12-25', '2026-12-27', ['Navidad', null]],
            'check-in the day after the season' => ['2026-12-26', '2026-12-28', [null, null]],
            'a one-night stay on the last day' => ['2026-12-25', '2026-12-26', ['Navidad']],
        ];
    }

    /**
     * Season: Dec 24 to Dec 25, both ends inclusive.
     *
     * @param  list<string|null>  $expectedSeasons
     */
    #[DataProvider('seasonBoundaries')]
    public function test_both_ends_of_a_season_are_inclusive_and_the_check_out_night_is_not_charged(string $checkIn, string $checkOut, array $expectedSeasons): void
    {
        $this->rate(['name' => 'Navidad', 'start_date' => '2026-12-24', 'end_date' => '2026-12-25']);

        $this->assertSame($expectedSeasons, array_column($this->price($this->standard, $checkIn, $checkOut)['breakdown'], 'season_name'));
    }

    public function test_a_rule_of_the_room_type_wins_over_a_general_rule_even_if_the_general_one_is_newer(): void
    {
        $this->rate(['name' => 'Suite Navidad', 'room_type_id' => $this->suite->id, 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 10]);
        $this->rate(['name' => 'Hotel Navidad', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 100]);

        $suite = $this->price($this->suite, '2026-12-24', '2026-12-26');
        $standard = $this->price($this->standard, '2026-12-24', '2026-12-26');

        $this->assertSame(4400.0, $suite['total_amount']);
        $this->assertSame(['Suite Navidad'], $suite['applied_seasons']);
        $this->assertSame(4000.0, $standard['total_amount']);
        $this->assertSame(['Hotel Navidad'], $standard['applied_seasons']);
    }

    public function test_between_rules_of_the_same_level_the_most_recent_one_wins(): void
    {
        $this->rate(['name' => 'Primera', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 10]);
        $this->rate(['name' => 'Segunda', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 20]);
        $this->rate(['name' => 'Tercera', 'room_type_id' => $this->suite->id, 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 30]);
        $this->rate(['name' => 'Cuarta', 'room_type_id' => $this->suite->id, 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 40]);

        $this->assertSame(['Segunda'], $this->price($this->standard, '2026-12-24', '2026-12-26')['applied_seasons']);
        $this->assertSame(['Cuarta'], $this->price($this->suite, '2026-12-24', '2026-12-26')['applied_seasons']);
        $this->assertSame(2400.0, $this->price($this->standard, '2026-12-24', '2026-12-26')['total_amount']);
    }

    public function test_the_priority_is_decided_night_by_night(): void
    {
        // The suite rule covers only the second night, the hotel rule covers all three.
        $this->rate(['name' => 'Hotel', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 50]);
        $this->rate(['name' => 'Suite', 'room_type_id' => $this->suite->id, 'start_date' => '2026-12-25', 'end_date' => '2026-12-25'])
            ->update(['type' => SeasonalRateType::FixedPrice, 'value' => 5000]);

        $price = $this->price($this->suite, '2026-12-24', '2026-12-27');

        $this->assertSame([3000.0, 5000.0, 3000.0], array_column($price['breakdown'], 'rate'));
        $this->assertSame(11000.0, $price['total_amount']);
        $this->assertSame(['Hotel', 'Suite'], $price['applied_seasons']);
    }

    public function test_a_fixed_price_sets_the_rate_of_every_night(): void
    {
        $this->rate(['name' => 'Año Nuevo', 'room_type_id' => $this->suite->id, 'start_date' => '2026-12-30', 'end_date' => '2027-01-01'])
            ->update(['type' => SeasonalRateType::FixedPrice, 'value' => 4500]);

        $price = $this->price($this->suite, '2026-12-30', '2027-01-02');

        $this->assertSame(13500.0, $price['total_amount']);
        $this->assertSame(4500.0, $price['average_nightly_rate']);
        $this->assertSame(2000.0, $price['base_rate']);
    }

    public function test_a_hotel_wide_fixed_price_is_ignored(): void
    {
        $this->rate(['start_date' => '2026-12-24', 'end_date' => '2026-12-26'])
            ->update(['type' => SeasonalRateType::FixedPrice, 'value' => 99, 'room_type_id' => null]);

        $this->assertSame(2000.0, $this->price($this->standard, '2026-12-24', '2026-12-26')['total_amount']);
    }

    public function test_discounts_apply_and_a_rate_never_goes_below_zero(): void
    {
        $this->rate(['name' => 'Temporada baja', 'start_date' => '2026-09-01', 'end_date' => '2026-09-30', 'value' => -15]);
        // The API never accepts it, but a rate below -100% must not produce a negative price.
        $this->rate(['name' => 'Error', 'room_type_id' => $this->suite->id, 'start_date' => '2026-09-01', 'end_date' => '2026-09-30', 'value' => -150]);

        $this->assertSame(1700.0, $this->price($this->standard, '2026-09-10', '2026-09-12')['total_amount']);
        $this->assertSame(0.0, $this->price($this->suite, '2026-09-10', '2026-09-12')['total_amount']);
    }

    public function test_every_night_is_rounded_to_cents_before_adding_them_up(): void
    {
        $roomType = RoomType::factory()->for($this->hotelA)->create(['base_price' => 999.99]);
        $this->rate(['start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 15]);

        $price = $this->price($roomType, '2026-12-24', '2026-12-27');

        $this->assertSame(1149.99, $price['breakdown'][0]['rate']);
        $this->assertSame(3449.97, $price['total_amount']);
        $this->assertSame(1149.99, $price['average_nightly_rate']);
    }

    public function test_inactive_rules_other_room_types_and_other_hotels_never_apply(): void
    {
        $this->rate(['name' => 'Inactiva', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26'])->update(['is_active' => false]);
        $this->rate(['name' => 'Solo suites', 'room_type_id' => $this->suite->id, 'start_date' => '2026-12-24', 'end_date' => '2026-12-26']);
        $this->rate(['name' => 'Del otro hotel', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 300], $this->hotelB);

        $price = $this->price($this->standard, '2026-12-24', '2026-12-26');

        $this->assertSame(2000.0, $price['total_amount']);
        $this->assertFalse($price['has_seasonal_rates']);
    }

    // Reservations

    private function room(RoomType $roomType, string $name): Room
    {
        return Room::factory()->for($roomType->hotel)->create(['room_type_id' => $roomType->id, 'name' => $name]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function reservationPayload(Room $room, Guest $guest, array $overrides = []): array
    {
        return [
            'room_id' => $room->id,
            'guest_id' => $guest->id,
            'check_in_date' => '2026-12-23',
            'check_out_date' => '2026-12-26',
            'adults' => 2,
            'children' => 0,
            'source' => 'direct',
            ...$overrides,
        ];
    }

    public function test_the_available_rooms_endpoint_returns_the_calculated_price_of_each_room(): void
    {
        $this->rate(['name' => 'Navidad', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 50]);
        $this->room($this->standard, '101');
        $this->room($this->suite, '201');

        $response = $this->actingAs($this->receptionist)
            ->getJson(route('app.reservations.available-rooms', ['check_in_date' => '2026-12-23', 'check_out_date' => '2026-12-26']))
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $standard = collect($response->json('data'))->firstWhere('name', '101');

        $this->assertSame(4000, $standard['calculated_total']);
        $this->assertSame(1333.33, $standard['average_nightly_rate']);
        $this->assertTrue($standard['has_seasonal_rates']);
        $this->assertSame(['Navidad'], $standard['applied_seasons']);
        $this->assertSame(3, $standard['nights']);
        $this->assertSame(1000, $standard['base_price']);
        $this->assertSame(
            [['date' => '2026-12-23', 'rate' => 1000, 'season_name' => null], ['date' => '2026-12-24', 'rate' => 1500, 'season_name' => 'Navidad'], ['date' => '2026-12-25', 'rate' => 1500, 'season_name' => 'Navidad']],
            $standard['breakdown'],
        );

        $suite = collect($response->json('data'))->firstWhere('name', '201');
        $this->assertSame(8000, $suite['calculated_total']);
    }

    public function test_the_available_rooms_endpoint_flags_stays_without_seasons(): void
    {
        $this->room($this->standard, '101');

        $this->actingAs($this->receptionist)
            ->getJson(route('app.reservations.available-rooms', ['check_in_date' => '2026-12-01', 'check_out_date' => '2026-12-03']))
            ->assertJsonPath('data.0.has_seasonal_rates', false)
            ->assertJsonPath('data.0.applied_seasons', [])
            ->assertJsonPath('data.0.calculated_total', 2000);
    }

    public function test_a_new_reservation_is_priced_with_the_seasonal_rates_when_no_rate_is_sent(): void
    {
        $this->rate(['name' => 'Navidad', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 50]);
        $room = $this->room($this->standard, '101');
        $guest = Guest::factory()->for($this->hotelA)->create();

        $this->actingAs($this->receptionist)
            ->post(route('app.reservations.store'), $this->reservationPayload($room, $guest))
            ->assertSessionHasNoErrors();

        $reservation = Reservation::query()->firstOrFail();

        $this->assertSame(3, $reservation->nights);
        $this->assertSame('4000.00', $reservation->total_amount);
        $this->assertSame('1333.33', $reservation->nightly_rate);
    }

    public function test_a_null_rate_also_means_automatic_pricing(): void
    {
        $this->rate(['start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 50]);
        $room = $this->room($this->standard, '101');
        $guest = Guest::factory()->for($this->hotelA)->create();

        $this->actingAs($this->receptionist)
            ->post(route('app.reservations.store'), $this->reservationPayload($room, $guest, ['nightly_rate' => null]))
            ->assertSessionHasNoErrors();

        $this->assertSame('4000.00', Reservation::query()->firstOrFail()->total_amount);
    }

    public function test_a_manual_rate_overrides_the_seasonal_pricing(): void
    {
        $this->rate(['start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 50]);
        $room = $this->room($this->standard, '101');
        $guest = Guest::factory()->for($this->hotelA)->create();

        $this->actingAs($this->receptionist)
            ->post(route('app.reservations.store'), $this->reservationPayload($room, $guest, ['nightly_rate' => 900]))
            ->assertSessionHasNoErrors();

        $reservation = Reservation::query()->firstOrFail();

        $this->assertSame('900.00', $reservation->nightly_rate);
        $this->assertSame('2700.00', $reservation->total_amount);
    }

    public function test_a_reservation_without_seasons_keeps_costing_the_base_rate(): void
    {
        $room = $this->room($this->standard, '101');
        $guest = Guest::factory()->for($this->hotelA)->create();

        $this->actingAs($this->receptionist)
            ->post(route('app.reservations.store'), $this->reservationPayload($room, $guest, ['check_in_date' => '2026-12-01', 'check_out_date' => '2026-12-03']))
            ->assertSessionHasNoErrors();

        $reservation = Reservation::query()->firstOrFail();

        $this->assertSame('1000.00', $reservation->nightly_rate);
        $this->assertSame('2000.00', $reservation->total_amount);
    }

    public function test_changing_the_dates_of_a_reservation_prices_it_again_but_editing_other_data_does_not(): void
    {
        $room = $this->room($this->standard, '101');
        $guest = Guest::factory()->for($this->hotelA)->create();
        $reservation = Reservation::factory()->for($this->hotelA)->state(['nightly_rate' => 1000])
            ->between('2026-12-01', '2026-12-03')->create(['room_id' => $room->id, 'guest_id' => $guest->id]);
        $this->rate(['name' => 'Navidad', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 50]);

        // Only the notes change: the amounts stay even though a season now exists for other dates.
        $this->actingAs($this->receptionist)
            ->put(route('app.reservations.update', $reservation), $this->reservationPayload($room, $guest, [
                'check_in_date' => '2026-12-01', 'check_out_date' => '2026-12-03', 'notes' => 'Llegan tarde',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('2000.00', $reservation->fresh()->total_amount);
        $this->assertSame('1000.00', $reservation->fresh()->nightly_rate);

        // New dates inside the season: priced again, night by night.
        $this->put(route('app.reservations.update', $reservation), $this->reservationPayload($room, $guest))
            ->assertSessionHasNoErrors();

        $reservation->refresh();
        $this->assertSame('4000.00', $reservation->total_amount);
        $this->assertSame('1333.33', $reservation->nightly_rate);
        $this->assertSame(3, $reservation->nights);

        // A manual rate on the same dates overrides it.
        $this->put(route('app.reservations.update', $reservation), $this->reservationPayload($room, $guest, ['nightly_rate' => 1100]))
            ->assertSessionHasNoErrors();

        $this->assertSame('3300.00', $reservation->fresh()->total_amount);
    }

    // AI receptionist

    /**
     * @return array<string, mixed>
     */
    private function runTool(string $tool, array $arguments): array
    {
        $conversation = AiConversation::factory()->for($this->hotelA)->create();

        return app(AiTools::class)->execute($conversation, $tool, json_encode($arguments));
    }

    public function test_the_ai_quotes_seasonal_prices_and_names_the_season(): void
    {
        $this->rate(['name' => 'Temporada Navideña', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 50]);
        $this->room($this->standard, '101');
        $this->room($this->suite, '201');

        $result = $this->runTool('check_availability', ['check_in_date' => '2026-12-23', 'check_out_date' => '2026-12-26', 'guests_count' => 2]);

        $this->assertTrue($result['ok']);

        $standard = collect($result['options'])->firstWhere('room_name', '101');

        $this->assertEquals(4000, $standard['total']);
        $this->assertSame('$4,000.00 MXN', $standard['total_formatted']);
        $this->assertEquals(1000, $standard['base_nightly_rate']);
        $this->assertEquals(1333.33, $standard['average_nightly_rate']);
        $this->assertTrue($standard['has_seasonal_rates']);
        $this->assertSame(['Temporada Navideña'], $standard['applied_seasons']);

        $suite = collect($result['options'])->firstWhere('room_name', '201');
        $this->assertSame('$8,000.00 MXN', $suite['total_formatted']);
    }

    public function test_the_ai_quotes_the_base_price_when_no_season_applies(): void
    {
        $this->rate(['start_date' => '2026-12-24', 'end_date' => '2026-12-26']);
        $this->room($this->standard, '101');

        $option = $this->runTool('check_availability', ['check_in_date' => '2026-12-01', 'check_out_date' => '2026-12-03', 'guests_count' => 2])['options'][0];

        $this->assertSame('$2,000.00 MXN', $option['total_formatted']);
        $this->assertFalse($option['has_seasonal_rates']);
        $this->assertSame([], $option['applied_seasons']);
    }

    public function test_a_reservation_made_by_the_ai_uses_the_seasonal_total(): void
    {
        $this->rate(['name' => 'Temporada Navideña', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 50]);
        $room = $this->room($this->standard, '101');

        $result = $this->runTool('create_pending_reservation', [
            'room_id' => $room->id,
            'check_in_date' => '2026-12-23',
            'check_out_date' => '2026-12-26',
            'guest_first_name' => 'Lucía',
            'guest_last_name' => 'Ramírez',
            'guest_phone' => '55 1234 5678',
            'adults' => 2,
        ]);

        $this->assertTrue($result['ok']);
        $this->assertSame('$4,000.00 MXN', $result['total_formatted']);
        $this->assertSame(['Temporada Navideña'], $result['applied_seasons']);
        $this->assertSame('4000.00', Reservation::query()->firstOrFail()->total_amount);
    }

    // Tenant isolation

    public function test_a_hotel_does_not_see_the_seasons_of_another_hotel(): void
    {
        $this->rate(['name' => 'De A']);
        $this->rate(['name' => 'De B'], $this->hotelB);

        $this->actingAs($this->ownerB)
            ->get(route('app.seasonal-rates.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('seasonalRates', 1)
                ->where('seasonalRates.0.name', 'De B')
                ->has('roomTypes', 1)
                ->where('roomTypes.0.name', 'Master Suite'));
    }

    public function test_a_hotel_cannot_change_the_seasons_of_another_hotel(): void
    {
        $rate = $this->rate(['name' => 'De A']);

        $this->actingAs($this->ownerB);

        $this->put(route('app.seasonal-rates.update', $rate), $this->payload(['name' => 'Hackeada']))->assertNotFound();
        $this->patch(route('app.seasonal-rates.toggle-active', $rate))->assertNotFound();
        $this->delete(route('app.seasonal-rates.destroy', $rate))->assertNotFound();

        $rate->refresh();
        $this->assertSame('De A', $rate->name);
        $this->assertTrue($rate->is_active);
        $this->assertDatabaseCount('seasonal_rates', 1);
    }

    public function test_a_hotel_cannot_use_a_room_type_of_another_hotel(): void
    {
        $this->actingAs($this->ownerB)
            ->postJson(route('app.seasonal-rates.store'), $this->payload(['room_type_id' => $this->suite->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_type_id' => 'El tipo de habitación elegido no existe en tu hotel. Elige uno de la lista.']);

        $ownRate = $this->rate(['name' => 'De B'], $this->hotelB);

        $this->putJson(route('app.seasonal-rates.update', $ownRate), $this->payload(['room_type_id' => $this->suite->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('room_type_id');

        $this->assertDatabaseCount('seasonal_rates', 1);
        $this->assertNull($ownRate->fresh()->room_type_id);
    }

    public function test_a_hotel_can_use_its_own_room_type_for_a_fixed_price(): void
    {
        $this->actingAs($this->ownerB)
            ->post(route('app.seasonal-rates.store'), $this->payload(['type' => 'fixed_price', 'room_type_id' => $this->typeOfB->id, 'value' => 5000]))
            ->assertSessionHasNoErrors();

        $this->assertSame($this->typeOfB->id, SeasonalRate::query()->firstOrFail()->room_type_id);
    }

    public function test_the_rules_of_a_hotel_never_price_the_stays_of_another_hotel(): void
    {
        $this->rate(['name' => 'Solo de A', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'value' => 300]);
        $roomOfB = $this->room($this->typeOfB, 'B-1');
        $guestOfB = Guest::factory()->for($this->hotelB)->create();

        $this->actingAs($this->ownerB)
            ->post(route('app.reservations.store'), $this->reservationPayload($roomOfB, $guestOfB))
            ->assertSessionHasNoErrors();

        $this->assertSame('9000.00', Reservation::query()->firstOrFail()->total_amount);
    }
}
