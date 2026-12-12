<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function createOwner(array $hotelState = []): User
    {
        $hotel = Hotel::factory()->create([
            'name' => 'Posada Los Arcos',
            'city' => 'Real de Catorce',
            ...$hotelState,
        ]);

        return User::factory()->for($hotel)->role(UserRole::Owner)->create([
            'name' => 'María Hernández',
            'email' => 'maria@posadalosarcos.mx',
        ]);
    }

    public function test_guest_is_redirected_to_login_from_dashboard(): void
    {
        $this->get('/app/dashboard')->assertRedirect(route('login'));
    }

    public function test_guest_is_redirected_to_login_from_app_root(): void
    {
        $this->get('/app')->assertRedirect(route('login'));
    }

    public function test_login_page_renders_for_guests(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    }

    public function test_authenticated_user_is_redirected_away_from_login(): void
    {
        $this->actingAs($this->createOwner())
            ->get('/login')
            ->assertRedirect(route('app.dashboard'));
    }

    public function test_active_hotel_user_can_log_in_and_see_the_hotel_name_on_the_dashboard(): void
    {
        $user = $this->createOwner();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('app.dashboard'));

        $this->assertAuthenticatedAs($user);

        $this->get('/app/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Dashboard')
                ->where('auth.hotel.name', 'Posada Los Arcos')
                ->where('auth.hotel.city', 'Real de Catorce')
                ->where('auth.user.name', 'María Hernández')
                ->where('auth.user.role', 'owner')
                ->where('auth.user.role_label', 'Dueño')
                ->has('stats'));
    }

    public function test_app_root_redirects_to_dashboard(): void
    {
        $this->actingAs($this->createOwner())
            ->get('/app')
            ->assertRedirect('/app/dashboard');
    }

    public function test_shared_props_never_expose_sensitive_fields(): void
    {
        $this->actingAs($this->createOwner())
            ->get('/app/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->missing('auth.user.password')
                ->missing('auth.user.remember_token')
                ->missing('auth.user.hotel_id')
                ->has('auth.user', 6)
                // The logo shows as a URL only: never the stored path.
                ->missing('auth.hotel.logo_path')
                ->has('auth.hotel', 10));
    }

    public function test_login_fails_with_a_wrong_password(): void
    {
        $user = $this->createOwner();

        $this->from('/login')
            ->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos. Revísalos e inténtalo de nuevo.']);

        $this->assertGuest();
    }

    public function test_user_of_an_inactive_hotel_cannot_log_in(): void
    {
        $user = $this->createOwner(['is_active' => false]);

        $this->from('/login')
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Tu hotel está desactivado por ahora. Comunícate con soporte de Hotelito para reactivarlo.']);

        $this->assertGuest();
    }

    public function test_user_without_hotel_cannot_log_in(): void
    {
        $user = User::factory()->withoutHotel()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_user_of_an_inactive_hotel_cannot_reach_the_dashboard_with_an_open_session(): void
    {
        $user = $this->createOwner(['is_active' => false]);

        $this->actingAs($user)
            ->get('/app/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Tu sesión se cerró porque tu hotel no está activo. Comunícate con soporte de Hotelito.');

        $this->assertGuest();
    }

    public function test_user_without_hotel_cannot_reach_the_dashboard(): void
    {
        $this->actingAs(User::factory()->withoutHotel()->create())
            ->get('/app/dashboard')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_flash_error_is_shared_with_the_login_page(): void
    {
        $this->withSession(['error' => 'Mensaje de prueba'])
            ->get('/login')
            ->assertInertia(fn (Assert $page) => $page->where('flash.error', 'Mensaje de prueba'));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidLoginPayloads')]
    public function test_login_validates_the_payload(array $payload, string $field, string $message): void
    {
        $this->post('/login', $payload)
            ->assertSessionHasErrors([$field => $message]);

        $this->assertGuest();
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidLoginPayloads(): array
    {
        return [
            'missing email' => [['password' => 'password'], 'email', 'Escribe tu correo electrónico.'],
            'malformed email' => [['email' => 'no-es-correo', 'password' => 'password'], 'email', 'Revisa tu correo, parece que le falta algo (por ejemplo, nombre@correo.com).'],
            'missing password' => [['email' => 'maria@posadalosarcos.mx'], 'password', 'Escribe tu contraseña.'],
        ];
    }

    public function test_login_is_rate_limited_after_repeated_failures(): void
    {
        $user = $this->createOwner();

        foreach (range(1, 5) as $attempt) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Demasiados intentos', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_user_can_log_out(): void
    {
        $this->actingAs($this->createOwner())
            ->post('/logout')
            ->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_guest_cannot_post_to_logout(): void
    {
        $this->post('/logout')->assertRedirect(route('login'));
    }
}
