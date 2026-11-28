<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DocumentType;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuestManagementTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $ownerA;

    private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);
        $this->ownerA = User::factory()->for($this->hotelA)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function guestFor(Hotel $hotel, array $attributes = []): Guest
    {
        return Guest::factory()->for($hotel)->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function guestPayload(array $overrides = []): array
    {
        return [
            'first_name' => 'Ana Sofía',
            'last_name' => 'Ramírez Cruz',
            'email' => 'ana@example.com',
            'phone' => '55 4821 7390',
            'document_type' => DocumentType::Ine->value,
            'document_number' => '1234567890123',
            'country' => 'México',
            'city' => 'Ciudad de México',
            'is_vip' => false,
            'notes' => 'Prefiere planta baja.',
            ...$overrides,
        ];
    }

    // Access

    public function test_guests_are_redirected_to_login_from_every_guest_route(): void
    {
        $guest = $this->guestFor($this->hotelA);

        $this->get(route('app.guests.index'))->assertRedirect(route('login'));
        $this->post(route('app.guests.store'), [])->assertRedirect(route('login'));
        $this->put(route('app.guests.update', $guest), [])->assertRedirect(route('login'));
        $this->delete(route('app.guests.destroy', $guest))->assertRedirect(route('login'));
        $this->getJson(route('app.guests.search'))->assertUnauthorized();
    }

    // CRUD

    public function test_the_guest_list_shows_the_full_record_of_each_guest(): void
    {
        $this->guestFor($this->hotelA, [
            'first_name' => 'Ana Sofía',
            'last_name' => 'Ramírez Cruz',
            'document_type' => DocumentType::Passport,
            'is_vip' => true,
            'notes' => 'Alérgica a las plumas.',
        ]);

        $this->actingAs($this->ownerA)
            ->get(route('app.guests.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Guests/Index')
                ->has('guests', 1)
                ->where('guests.0.full_name', 'Ana Sofía Ramírez Cruz')
                ->where('guests.0.document_type', 'passport')
                ->where('guests.0.document_type_label', 'Pasaporte')
                ->where('guests.0.is_vip', true)
                ->where('guests.0.notes', 'Alérgica a las plumas.')
                ->where('totalGuests', 1)
                ->has('documentTypes', 4)
                ->where('pagination.total', 1));
    }

    public function test_the_guest_list_is_paginated_by_fifteen(): void
    {
        Guest::factory()->count(20)->for($this->hotelA)->create();

        $this->actingAs($this->ownerA);

        $this->get(route('app.guests.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('guests', 15)
                ->where('pagination.current_page', 1)
                ->where('pagination.last_page', 2)
                ->where('pagination.total', 20)
                ->where('pagination.from', 1)
                ->where('pagination.to', 15));

        $this->get(route('app.guests.index', ['page' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('guests', 5)
                ->where('pagination.current_page', 2)
                ->where('pagination.to', 20));
    }

    public function test_a_page_beyond_the_last_one_redirects_to_the_last_page(): void
    {
        Guest::factory()->count(16)->for($this->hotelA)->create();

        $this->actingAs($this->ownerA)
            ->get(route('app.guests.index', ['page' => 5, 'vip' => 0]))
            ->assertRedirect(route('app.guests.index', ['page' => 2, 'vip' => 0]));
    }

    public function test_a_guest_can_be_created_in_the_hotel_of_the_user(): void
    {
        $this->actingAs($this->ownerA)
            ->from(route('app.guests.index'))
            ->post(route('app.guests.store'), $this->guestPayload(['is_vip' => true]))
            ->assertRedirect(route('app.guests.index'))
            ->assertSessionHas('success', 'Listo, registramos a «Ana Sofía Ramírez Cruz».');

        $this->assertDatabaseHas('guests', [
            'hotel_id' => $this->hotelA->id,
            'first_name' => 'Ana Sofía',
            'last_name' => 'Ramírez Cruz',
            'email' => 'ana@example.com',
            'phone' => '55 4821 7390',
            'document_type' => 'ine',
            'document_number' => '1234567890123',
            'country' => 'México',
            'is_vip' => true,
        ]);
    }

    public function test_only_the_name_and_country_are_needed_to_register_a_guest(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.guests.store'), [
                'first_name' => 'Luis',
                'last_name' => 'Pérez',
                'country' => 'México',
                'is_vip' => false,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('guests', ['first_name' => 'Luis', 'email' => null, 'phone' => null, 'document_type' => null]);
    }

    public function test_a_hotel_id_sent_in_the_payload_is_ignored_when_creating_a_guest(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.guests.store'), $this->guestPayload(['hotel_id' => $this->hotelB->id]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('guests', ['first_name' => 'Ana Sofía', 'hotel_id' => $this->hotelA->id]);
        $this->assertDatabaseMissing('guests', ['hotel_id' => $this->hotelB->id]);
    }

    public function test_guests_can_share_email_and_phone(): void
    {
        $this->guestFor($this->hotelA, ['email' => 'familia@example.com', 'phone' => '55 4821 7390']);

        $this->actingAs($this->ownerA)
            ->post(route('app.guests.store'), $this->guestPayload([
                'first_name' => 'Pedro',
                'email' => 'familia@example.com',
                'phone' => '55 4821 7390',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Guest::query()->where('email', 'familia@example.com')->count());
    }

    public function test_a_guest_can_be_updated(): void
    {
        $guest = $this->guestFor($this->hotelA, ['first_name' => 'Ana', 'is_vip' => false]);

        $this->actingAs($this->ownerA)
            ->put(route('app.guests.update', $guest), $this->guestPayload([
                'first_name' => 'Ana Sofía',
                'is_vip' => true,
                'document_type' => DocumentType::Passport->value,
                'city' => 'Guadalajara',
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Guardamos los cambios de «Ana Sofía Ramírez Cruz».');

        $this->assertDatabaseHas('guests', [
            'id' => $guest->id,
            'hotel_id' => $this->hotelA->id,
            'first_name' => 'Ana Sofía',
            'is_vip' => true,
            'document_type' => 'passport',
            'city' => 'Guadalajara',
        ]);
    }

    public function test_deleting_a_guest_archives_it_with_a_soft_delete(): void
    {
        $guest = $this->guestFor($this->hotelA, ['first_name' => 'Ana', 'last_name' => 'Ramírez']);

        $this->actingAs($this->ownerA)
            ->delete(route('app.guests.destroy', $guest))
            ->assertSessionHas('success', 'Eliminamos a «Ana Ramírez» del directorio. Su historial de estancias se conserva.');

        $this->assertSoftDeleted('guests', ['id' => $guest->id]);

        $this->get(route('app.guests.index'))
            ->assertInertia(fn (Assert $page) => $page->has('guests', 0)->where('totalGuests', 0));
        $this->getJson(route('app.guests.search'))->assertJsonCount(0, 'data');
    }

    // Search and filters

    public function test_the_guest_list_can_be_searched_by_name_phone_email_and_document_number(): void
    {
        $this->guestFor($this->hotelA, [
            'first_name' => 'Ana Sofía',
            'last_name' => 'Ramírez Cruz',
            'email' => 'ana@example.com',
            'phone' => '55 4821 7390',
            'document_number' => 'INE-111',
        ]);
        $this->guestFor($this->hotelA, [
            'first_name' => 'Jorge Luis',
            'last_name' => 'Treviño Garza',
            'email' => 'jorge@example.com',
            'phone' => '81 1534 9028',
            'document_number' => 'LIC-222',
        ]);

        $this->actingAs($this->ownerA);

        $searches = [
            'ana' => 'Ana Sofía',
            'ramírez cruz' => 'Ana Sofía',
            'cruz ana' => 'Ana Sofía',
            '1534' => 'Jorge Luis',
            'jorge@example' => 'Jorge Luis',
            'LIC-222' => 'Jorge Luis',
        ];

        foreach ($searches as $term => $expectedFirstName) {
            $term = (string) $term; // PHP turns numeric array keys such as '1534' into integers.

            $this->get(route('app.guests.index', ['search' => $term]))
                ->assertInertia(fn (Assert $page) => $page
                    ->has('guests', 1)
                    ->where('guests.0.first_name', $expectedFirstName)
                    ->where('filters.search', $term));
        }

        $this->get(route('app.guests.index', ['search' => 'nadie así']))
            ->assertInertia(fn (Assert $page) => $page->has('guests', 0)->where('totalGuests', 2));
    }

    public function test_the_guest_list_can_show_only_vip_guests(): void
    {
        $this->guestFor($this->hotelA, ['first_name' => 'Ana', 'is_vip' => true]);
        $this->guestFor($this->hotelA, ['first_name' => 'Luis', 'is_vip' => false]);

        $this->actingAs($this->ownerA)
            ->get(route('app.guests.index', ['vip' => 1]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('guests', 1)
                ->where('guests.0.first_name', 'Ana')
                ->where('filters.vip', true));
    }

    public function test_the_search_and_vip_filters_work_together(): void
    {
        $this->guestFor($this->hotelA, ['first_name' => 'Ana', 'last_name' => 'López', 'is_vip' => true]);
        $this->guestFor($this->hotelA, ['first_name' => 'Ana', 'last_name' => 'Pérez', 'is_vip' => false]);

        $this->actingAs($this->ownerA)
            ->get(route('app.guests.index', ['search' => 'ana', 'vip' => 1]))
            ->assertInertia(fn (Assert $page) => $page->has('guests', 1)->where('guests.0.last_name', 'López'));
    }

    public function test_the_search_endpoint_returns_a_lightweight_json_list(): void
    {
        $guest = $this->guestFor($this->hotelA, [
            'first_name' => 'Ana Sofía',
            'last_name' => 'Ramírez Cruz',
            'email' => 'ana@example.com',
            'phone' => '55 4821 7390',
            'is_vip' => true,
        ]);
        $this->guestFor($this->hotelA, ['first_name' => 'Luis', 'last_name' => 'Pérez', 'phone' => '81 1534 9028']);

        $this->actingAs($this->ownerA)
            ->getJson(route('app.guests.search', ['search' => 'ramírez']))
            ->assertOk()
            ->assertExactJson([
                'data' => [[
                    'id' => $guest->id,
                    'full_name' => 'Ana Sofía Ramírez Cruz',
                    'email' => 'ana@example.com',
                    'phone' => '55 4821 7390',
                    'is_vip' => true,
                ]],
            ]);
    }

    public function test_the_search_endpoint_finds_guests_by_phone_and_email_and_filters_vip(): void
    {
        $this->guestFor($this->hotelA, ['first_name' => 'Ana', 'phone' => '55 4821 7390', 'email' => 'ana@example.com', 'is_vip' => true]);
        $this->guestFor($this->hotelA, ['first_name' => 'Luis', 'phone' => '81 1534 9028', 'email' => 'luis@example.com']);

        $this->actingAs($this->ownerA);

        $this->getJson(route('app.guests.search', ['search' => '1534']))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', fn (string $name) => str_starts_with($name, 'Luis'));
        $this->getJson(route('app.guests.search', ['search' => 'ana@example']))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_vip', true);
        $this->getJson(route('app.guests.search', ['vip' => 1]))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_vip', true);
        $this->getJson(route('app.guests.search'))->assertJsonCount(2, 'data');
    }

    public function test_the_search_endpoint_returns_at_most_ten_guests(): void
    {
        Guest::factory()->count(12)->for($this->hotelA)->create();

        $this->actingAs($this->ownerA)
            ->getJson(route('app.guests.search'))
            ->assertOk()
            ->assertJsonCount(10, 'data');
    }

    // Validation

    public function test_registering_a_guest_without_data_shows_each_required_message(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.guests.store'), [])
            ->assertSessionHasErrors([
                'first_name' => 'Escribe el nombre del huésped.',
                'last_name' => 'Escribe los apellidos del huésped.',
                'country' => 'Escribe el país del huésped.',
                'is_vip' => 'Indica si el huésped es VIP.',
            ]);

        $this->assertDatabaseCount('guests', 0);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidGuestInputs(): array
    {
        return [
            'missing first name' => [['first_name' => ''], 'first_name', 'Escribe el nombre del huésped.'],
            'missing last name' => [['last_name' => ''], 'last_name', 'Escribe los apellidos del huésped.'],
            'malformed email' => [['email' => 'ana@'], 'email', 'Revisa el correo, parece que no es válido (por ejemplo, nombre@correo.com).'],
            'phone with letters' => [['phone' => '55-ABCD'], 'phone', 'El teléfono solo puede llevar números, espacios y los signos + - ( ).'],
            'unknown document type' => [['document_type' => 'credencial'], 'document_type', 'El tipo de identificación no es válido. Elige uno de la lista.'],
            'notes too long' => [['notes' => str_repeat('a', 2001)], 'notes', 'Las notas son muy largas, usa máximo 2,000 caracteres.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidGuestInputs')]
    public function test_invalid_guest_values_are_rejected_with_a_friendly_message(array $input, string $field, string $message): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.guests.store'), $this->guestPayload($input))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('guests', 0);
    }

    public function test_updating_a_guest_applies_the_same_validation(): void
    {
        $guest = $this->guestFor($this->hotelA, ['first_name' => 'Ana']);

        $this->actingAs($this->ownerA)
            ->put(route('app.guests.update', $guest), $this->guestPayload(['first_name' => '', 'email' => 'no-es-correo']))
            ->assertSessionHasErrors(['first_name', 'email']);

        $this->assertDatabaseHas('guests', ['id' => $guest->id, 'first_name' => 'Ana']);
    }

    // Tenant isolation

    public function test_a_hotel_does_not_see_guests_of_another_hotel_in_the_list(): void
    {
        $this->guestFor($this->hotelA, ['first_name' => 'Ana', 'is_vip' => true]);
        $this->guestFor($this->hotelB, ['first_name' => 'Emily', 'last_name' => 'Carter', 'email' => 'emily@example.com', 'phone' => '512 555 0148']);

        $this->actingAs($this->ownerB);

        $this->get(route('app.guests.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('guests', 1)
                ->where('guests.0.first_name', 'Emily')
                ->where('totalGuests', 1)
                ->where('pagination.total', 1));

        $this->get(route('app.guests.index', ['search' => 'Ana']))
            ->assertInertia(fn (Assert $page) => $page->has('guests', 0));
        $this->get(route('app.guests.index', ['vip' => 1]))
            ->assertInertia(fn (Assert $page) => $page->has('guests', 0));
    }

    public function test_a_hotel_does_not_see_guests_of_another_hotel_in_the_search_endpoint(): void
    {
        $this->guestFor($this->hotelA, ['first_name' => 'Ana', 'phone' => '55 4821 7390', 'is_vip' => true]);
        $this->guestFor($this->hotelB, ['first_name' => 'Emily', 'last_name' => 'Carter', 'email' => 'emily@example.com', 'phone' => '512 555 0148']);

        $this->actingAs($this->ownerB);

        $this->getJson(route('app.guests.search'))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', fn (string $name) => str_starts_with($name, 'Emily'));
        $this->getJson(route('app.guests.search', ['search' => 'Ana']))->assertJsonCount(0, 'data');
        $this->getJson(route('app.guests.search', ['search' => '4821']))->assertJsonCount(0, 'data');
        $this->getJson(route('app.guests.search', ['vip' => 1]))->assertJsonCount(0, 'data');
    }

    public function test_a_hotel_gets_404_when_it_tries_to_change_a_guest_of_another_hotel(): void
    {
        $guestOfA = $this->guestFor($this->hotelA, ['first_name' => 'Ana']);

        $this->actingAs($this->ownerB);

        $this->put(route('app.guests.update', $guestOfA), $this->guestPayload(['first_name' => 'Hackeada']))->assertNotFound();
        $this->delete(route('app.guests.destroy', $guestOfA))->assertNotFound();

        $this->assertDatabaseHas('guests', [
            'id' => $guestOfA->id,
            'hotel_id' => $this->hotelA->id,
            'first_name' => 'Ana',
            'deleted_at' => null,
        ]);
    }

    public function test_an_archived_guest_cannot_be_changed_again(): void
    {
        $guest = $this->guestFor($this->hotelA);
        $guest->delete();

        $this->actingAs($this->ownerA)
            ->put(route('app.guests.update', $guest), $this->guestPayload())
            ->assertNotFound();
    }

    // Dashboard

    public function test_the_dashboard_counts_the_guests_of_the_hotel_and_how_many_are_vip(): void
    {
        $this->guestFor($this->hotelA, ['is_vip' => true]);
        $this->guestFor($this->hotelA, ['is_vip' => true]);
        $this->guestFor($this->hotelA);
        $archived = $this->guestFor($this->hotelA, ['is_vip' => true]);
        $archived->delete();
        $this->guestFor($this->hotelB, ['is_vip' => true]);

        $this->actingAs($this->ownerA)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.registered_guests', 3)
                ->where('stats.vip_guests', 2));
    }

    // Model and enum

    public function test_full_name_joins_first_and_last_name(): void
    {
        $guest = $this->guestFor($this->hotelA, ['first_name' => 'Ana Sofía', 'last_name' => 'Ramírez Cruz']);

        $this->assertSame('Ana Sofía Ramírez Cruz', $guest->full_name);
    }

    public function test_a_new_guest_defaults_to_mexico_and_not_vip(): void
    {
        $guest = new Guest(['first_name' => 'Luis', 'last_name' => 'Pérez']);

        $this->assertSame('México', $guest->country);
        $this->assertFalse($guest->is_vip);
    }

    public function test_the_search_scope_ignores_an_empty_term(): void
    {
        $this->guestFor($this->hotelA);
        $this->guestFor($this->hotelA);

        $this->assertSame(2, Guest::query()->search(null)->count());
        $this->assertSame(2, Guest::query()->search('   ')->count());
    }

    public function test_document_type_exposes_label_and_options(): void
    {
        $this->assertSame(
            [
                ['value' => 'ine', 'label' => 'INE / IFE'],
                ['value' => 'passport', 'label' => 'Pasaporte'],
                ['value' => 'drivers_license', 'label' => 'Licencia de conducir'],
                ['value' => 'other', 'label' => 'Otro'],
            ],
            DocumentType::options(),
        );
    }
}
