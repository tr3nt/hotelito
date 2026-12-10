<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Hotel;
use App\Models\Space;
use App\Models\User;
use App\Services\PublicApi\HotelPublicApiKeyService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HotelSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $owner;

    private User $manager;

    private User $receptionist;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotelA = Hotel::factory()->create([
            'name' => 'Posada Los Arcos',
            'address' => 'Calle Constitución 24, Centro',
            'whatsapp' => '+52 488 123 4567',
            'default_deposit_percent' => 30,
            'cancellation_policy' => 'Cancelación gratuita hasta 3 días antes.',
            'house_rules' => 'No se permite fumar.',
        ]);
        $this->hotelB = Hotel::factory()->create([
            'name' => 'Hotel Boutique Casa Bugambilia',
            'timezone' => 'America/Monterrey',
            'default_deposit_percent' => 50,
        ]);

        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create();
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Posada Los Arcos de Catorce',
            'address' => 'Calle Hidalgo 12, Centro',
            'city' => 'Real de Catorce',
            'state' => 'San Luis Potosí',
            'phone' => '488 887 2031',
            'whatsapp' => '+52 488 555 0101',
            'email' => 'reservas@posadalosarcos.mx',
            'timezone' => 'America/Cancun',
            'check_in_time' => '14:00',
            'check_out_time' => '11:30',
            'default_deposit_percent' => 40,
            'cancellation_policy' => 'Cancelación gratuita hasta 5 días antes de la llegada.',
            'house_rules' => 'Se aceptan mascotas pequeñas. Silencio de 10 pm a 8 am.',
            ...$overrides,
        ];
    }

    // View

    public function test_an_owner_sees_the_settings_of_their_own_hotel(): void
    {
        $this->actingAs($this->owner)
            ->get(route('app.settings.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Settings/Edit')
                ->where('hotel.name', 'Posada Los Arcos')
                ->where('hotel.address', 'Calle Constitución 24, Centro')
                ->where('hotel.whatsapp', '+52 488 123 4567')
                ->where('hotel.timezone', 'America/Mexico_City')
                ->where('hotel.check_in_time', '15:00')
                ->where('hotel.check_out_time', '12:00')
                ->where('hotel.default_deposit_percent', 30)
                ->where('hotel.cancellation_policy', 'Cancelación gratuita hasta 3 días antes.')
                ->where('hotel.house_rules', 'No se permite fumar.')
                ->missing('hotel.id')
                ->missing('hotel.slug')
                ->missing('hotel.is_active')
                ->has('timezones', 6)
                ->where('timezones.0', ['value' => 'America/Mexico_City', 'label' => 'Centro — CDMX, Guadalajara, Puebla'])
                ->where('timezones.2', ['value' => 'America/Cancun', 'label' => 'Sureste — Cancún, Riviera Maya']));
    }

    public function test_the_settings_send_the_public_api_state_without_ever_exposing_the_key(): void
    {
        $this->actingAs($this->owner)
            ->get(route('app.settings.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('publicApi.public_api_enabled', false)
                ->where('publicApi.public_api_key_prefix', null)
                ->where('publicApi.allowed_web_origins', [])
                ->missing('publicApi.public_api_key_hash')
                ->where('auth.hotel.has_spaces', false));

        $plainKey = app(HotelPublicApiKeyService::class)->rotate($this->hotelA);
        $this->hotelA->update(['public_api_enabled' => true, 'allowed_web_origins' => ['https://hotelposada.com']]);
        Space::factory()->for($this->hotelA)->create();

        // The first request loaded the owner's hotel; a new request would load it again.
        $this->owner->unsetRelation('hotel');

        $response = $this->actingAs($this->owner)
            ->get(route('app.settings.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('publicApi.public_api_enabled', true)
                ->where('publicApi.public_api_key_prefix', substr($plainKey, 0, 13))
                ->where('publicApi.allowed_web_origins', ['https://hotelposada.com'])
                ->missing('publicApi.public_api_key_hash')
                ->missing('publicApi.api_key')
                ->where('auth.hotel.has_spaces', true));

        $this->assertStringNotContainsString($plainKey, $response->getContent());
        $this->assertStringNotContainsString(hash('sha256', $plainKey), $response->getContent());
    }

    public function test_the_public_api_state_of_another_hotel_is_never_shown(): void
    {
        app(HotelPublicApiKeyService::class)->rotate($this->hotelB);
        $this->hotelB->update(['public_api_enabled' => true, 'allowed_web_origins' => ['https://otro-hotel.com']]);

        $this->actingAs($this->owner)
            ->get(route('app.settings.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('publicApi.public_api_enabled', false)
                ->where('publicApi.public_api_key_prefix', null)
                ->where('publicApi.allowed_web_origins', []));
    }

    public function test_a_hotel_starts_with_the_standard_check_in_and_check_out_times(): void
    {
        $hotel = Hotel::factory()->create();

        $this->assertSame('15:00', $hotel->check_in_time);
        $this->assertSame('12:00', $hotel->check_out_time);
        $this->assertSame('15:00', $hotel->fresh()->check_in_time);
        $this->assertSame('12:00', $hotel->fresh()->check_out_time);
        $this->assertNull($hotel->fresh()->default_deposit_percent);
    }

    // Update

    public function test_an_owner_updates_the_data_schedule_and_policies_of_their_hotel(): void
    {
        $this->actingAs($this->owner)
            ->from(route('app.settings.edit'))
            ->put(route('app.settings.update'), $this->payload())
            ->assertRedirect(route('app.settings.edit'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Configuración del hotel actualizada correctamente.');

        $this->assertDatabaseHas('hotels', [
            'id' => $this->hotelA->id,
            'name' => 'Posada Los Arcos de Catorce',
            'address' => 'Calle Hidalgo 12, Centro',
            'city' => 'Real de Catorce',
            'state' => 'San Luis Potosí',
            'phone' => '488 887 2031',
            'whatsapp' => '+52 488 555 0101',
            'email' => 'reservas@posadalosarcos.mx',
            'timezone' => 'America/Cancun',
            'check_in_time' => '14:00',
            'check_out_time' => '11:30',
            'default_deposit_percent' => 40,
            'cancellation_policy' => 'Cancelación gratuita hasta 5 días antes de la llegada.',
            'house_rules' => 'Se aceptan mascotas pequeñas. Silencio de 10 pm a 8 am.',
        ]);
    }

    public function test_the_new_name_and_times_are_shared_with_every_page_right_away(): void
    {
        $this->actingAs($this->owner)->put(route('app.settings.update'), $this->payload());

        $this->actingAs($this->receptionist->fresh())
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.hotel.name', 'Posada Los Arcos de Catorce')
                ->where('auth.hotel.check_in_time', '14:00')
                ->where('auth.hotel.check_out_time', '11:30')
                ->where('auth.hotel.timezone', 'America/Cancun'));
    }

    public function test_optional_fields_can_be_cleared(): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.settings.update'), $this->payload([
                'address' => '',
                'phone' => '',
                'whatsapp' => '',
                'email' => '',
                'default_deposit_percent' => '',
                'cancellation_policy' => '',
                'house_rules' => '',
            ]))
            ->assertSessionHasNoErrors();

        $hotel = $this->hotelA->fresh();

        $this->assertNull($hotel->address);
        $this->assertNull($hotel->phone);
        $this->assertNull($hotel->whatsapp);
        $this->assertNull($hotel->email);
        $this->assertNull($hotel->default_deposit_percent);
        $this->assertNull($hotel->cancellation_policy);
        $this->assertNull($hotel->house_rules);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function validDepositPercents(): array
    {
        return ['zero' => [0], 'middle' => [50], 'one hundred' => [100], 'as text from the form' => ['30']];
    }

    #[DataProvider('validDepositPercents')]
    public function test_the_deposit_percent_accepts_values_from_0_to_100(mixed $percent): void
    {
        $this->actingAs($this->owner)
            ->put(route('app.settings.update'), $this->payload(['default_deposit_percent' => $percent]))
            ->assertSessionHasNoErrors();

        $this->assertSame((int) $percent, $this->hotelA->fresh()->default_deposit_percent);
    }

    public function test_every_mexican_time_zone_is_accepted(): void
    {
        $this->actingAs($this->owner);

        foreach (array_keys(Hotel::MEXICAN_TIMEZONES) as $timezone) {
            $this->put(route('app.settings.update'), $this->payload(['timezone' => $timezone]))->assertSessionHasNoErrors();
            $this->assertSame($timezone, $this->hotelA->fresh()->timezone);
        }
    }

    // Roles

    /**
     * @return array<string, array{0: string}>
     */
    public static function rolesWithoutAccess(): array
    {
        return ['manager' => ['manager'], 'receptionist' => ['receptionist']];
    }

    #[DataProvider('rolesWithoutAccess')]
    public function test_managers_and_receptionists_get_403_when_viewing_or_updating_the_settings(string $role): void
    {
        $user = $role === 'manager' ? $this->manager : $this->receptionist;

        $this->actingAs($user);

        $this->get(route('app.settings.edit'))->assertForbidden();
        $this->put(route('app.settings.update'), $this->payload())->assertForbidden();

        $this->assertDatabaseHas('hotels', ['id' => $this->hotelA->id, 'name' => 'Posada Los Arcos', 'check_in_time' => '15:00']);
    }

    public function test_guests_are_redirected_to_login_from_the_settings(): void
    {
        $this->get(route('app.settings.edit'))->assertRedirect(route('login'));
        $this->put(route('app.settings.update'), $this->payload())->assertRedirect(route('login'));
    }

    public function test_only_owners_get_the_manage_settings_permission(): void
    {
        foreach ([[$this->owner, true], [$this->manager, false], [$this->receptionist, false]] as [$user, $expected]) {
            $this->actingAs($user)
                ->get(route('app.dashboard'))
                ->assertInertia(fn (Assert $page) => $page->where('auth.can.manage_settings', $expected));
        }
    }

    // Validation

    public function test_saving_without_the_required_data_shows_each_message(): void
    {
        $this->actingAs($this->owner)
            ->putJson(route('app.settings.update'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'name' => 'Escribe el nombre del hotel.',
                'city' => 'Escribe la ciudad del hotel.',
                'state' => 'Escribe el estado del hotel.',
                'timezone' => 'Elige la zona horaria del hotel.',
                'check_in_time' => 'Indica la hora de check-in.',
                'check_out_time' => 'Indica la hora de check-out.',
            ]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidSettings(): array
    {
        return [
            'timezone outside Mexico' => [['timezone' => 'America/New_York'], 'timezone', 'La zona horaria elegida no es válida. Elige una de la lista.'],
            'made-up timezone' => [['timezone' => 'Mars/Phobos'], 'timezone', 'La zona horaria elegida no es válida. Elige una de la lista.'],
            'check-in with an impossible hour' => [['check_in_time' => '25:00'], 'check_in_time', 'La hora de check-in no es válida. Usa el formato de 24 horas, por ejemplo 15:00.'],
            'check-in written in words' => [['check_in_time' => '3 pm'], 'check_in_time', 'La hora de check-in no es válida. Usa el formato de 24 horas, por ejemplo 15:00.'],
            'check-in with seconds' => [['check_in_time' => '15:00:00'], 'check_in_time', 'La hora de check-in no es válida. Usa el formato de 24 horas, por ejemplo 15:00.'],
            'check-out with an impossible minute' => [['check_out_time' => '12:75'], 'check_out_time', 'La hora de check-out no es válida. Usa el formato de 24 horas, por ejemplo 12:00.'],
            'deposit above 100' => [['default_deposit_percent' => 101], 'default_deposit_percent', 'El anticipo sugerido debe estar entre 0 y 100 por ciento.'],
            'negative deposit' => [['default_deposit_percent' => -1], 'default_deposit_percent', 'El anticipo sugerido debe estar entre 0 y 100 por ciento.'],
            'deposit with decimals' => [['default_deposit_percent' => 33.5], 'default_deposit_percent', 'El anticipo sugerido debe ser un número entero, por ejemplo 30.'],
            'deposit that is not a number' => [['default_deposit_percent' => 'mucho'], 'default_deposit_percent', 'El anticipo sugerido debe ser un número entero, por ejemplo 30.'],
            'name too long' => [['name' => str_repeat('a', 121)], 'name', 'El nombre es muy largo, usa máximo 120 caracteres.'],
            'city too long' => [['city' => str_repeat('a', 101)], 'city', 'La ciudad es muy larga, usa máximo 100 caracteres.'],
            'address too long' => [['address' => str_repeat('a', 256)], 'address', 'La dirección es muy larga, usa máximo 255 caracteres.'],
            'phone with letters' => [['phone' => '55-ABCD'], 'phone', 'El teléfono solo puede llevar números, espacios y los signos + - ( ).'],
            'whatsapp with letters' => [['whatsapp' => 'mi whatsapp'], 'whatsapp', 'El WhatsApp solo puede llevar números, espacios y los signos + - ( ).'],
            'malformed email' => [['email' => 'reservas@'], 'email', 'Revisa el correo, parece que no es válido (por ejemplo, contacto@tuhotel.com).'],
            'cancellation policy too long' => [['cancellation_policy' => str_repeat('a', 2001)], 'cancellation_policy', 'La política de cancelación es muy larga, usa máximo 2,000 caracteres.'],
            'house rules too long' => [['house_rules' => str_repeat('a', 2001)], 'house_rules', 'El reglamento es muy largo, usa máximo 2,000 caracteres.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidSettings')]
    public function test_invalid_settings_are_rejected_with_a_friendly_message(array $input, string $field, string $message): void
    {
        $this->actingAs($this->owner)
            ->putJson(route('app.settings.update'), $this->payload($input))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message]);

        $this->assertDatabaseHas('hotels', ['id' => $this->hotelA->id, 'name' => 'Posada Los Arcos', 'timezone' => 'America/Mexico_City']);
    }

    // Tenant isolation

    public function test_a_hotel_id_sent_in_the_payload_is_ignored_and_the_other_hotel_is_left_untouched(): void
    {
        $hotelBBefore = $this->hotelB->fresh()->getAttributes();

        $this->actingAs($this->owner)
            ->put(route('app.settings.update'), $this->payload([
                'hotel_id' => $this->hotelB->id,
                'id' => $this->hotelB->id,
                'hotel' => $this->hotelB->id,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hotels', ['id' => $this->hotelA->id, 'name' => 'Posada Los Arcos de Catorce']);
        $this->assertSame($hotelBBefore, $this->hotelB->fresh()->getAttributes());
    }

    public function test_the_slug_and_the_active_flag_cannot_be_changed_from_the_settings(): void
    {
        $slug = $this->hotelA->slug;

        $this->actingAs($this->owner)
            ->put(route('app.settings.update'), $this->payload([
                'slug' => 'otro-hotel',
                'is_active' => false,
                'currency' => 'USD',
            ]))
            ->assertSessionHasNoErrors();

        $hotel = $this->hotelA->fresh();

        $this->assertSame($slug, $hotel->slug);
        $this->assertTrue($hotel->is_active);
        $this->assertSame('MXN', $hotel->currency);
    }

    public function test_each_owner_only_sees_and_edits_their_own_hotel(): void
    {
        $this->actingAs($this->ownerB)
            ->get(route('app.settings.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('hotel.name', 'Hotel Boutique Casa Bugambilia')
                ->where('hotel.timezone', 'America/Monterrey')
                ->where('hotel.default_deposit_percent', 50));

        $this->put(route('app.settings.update'), $this->payload(['name' => 'Casa Bugambilia Renovada']))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hotels', ['id' => $this->hotelB->id, 'name' => 'Casa Bugambilia Renovada']);
        $this->assertDatabaseHas('hotels', ['id' => $this->hotelA->id, 'name' => 'Posada Los Arcos']);
    }

    // Model

    public function test_the_mexican_time_zones_are_all_valid_php_zones_with_a_spanish_label(): void
    {
        $this->assertSame(
            ['America/Mexico_City', 'America/Monterrey', 'America/Cancun', 'America/Mazatlan', 'America/Hermosillo', 'America/Tijuana'],
            array_keys(Hotel::MEXICAN_TIMEZONES),
        );

        foreach (array_keys(Hotel::MEXICAN_TIMEZONES) as $timezone) {
            $this->assertContains($timezone, timezone_identifiers_list());
        }

        $this->assertSame(
            ['value' => 'America/Tijuana', 'label' => 'Noroeste — Tijuana, Ensenada'],
            Hotel::timezoneOptions()[5],
        );
    }

    public function test_today_follows_the_time_zone_chosen_in_the_settings(): void
    {
        // 05:30 UTC is 23:30 of the 27th in Mexico City (UTC-6) but 00:30 of the 28th in Cancún (UTC-5).
        $this->travelTo(CarbonImmutable::parse('2026-11-28 05:30:00', 'UTC'));

        $this->actingAs($this->owner)->put(route('app.settings.update'), $this->payload(['timezone' => 'America/Mexico_City']));
        $this->assertSame('2026-11-27', $this->hotelA->fresh()->today()->toDateString());

        $this->put(route('app.settings.update'), $this->payload(['timezone' => 'America/Cancun']));
        $this->assertSame('2026-11-28', $this->hotelA->fresh()->today()->toDateString());
    }
}
