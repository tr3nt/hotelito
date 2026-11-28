<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Hotel;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC_MESSAGE = 'Si existe una cuenta activa con ese correo, te enviaremos un enlace para restablecer tu contraseña.';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $hotel = Hotel::factory()->create(['name' => 'Posada Los Arcos']);

        $this->user = User::factory()->for($hotel)->role(UserRole::Owner)->create([
            'name' => 'María Hernández',
            'email' => 'maria@posadalosarcos.mx',
        ]);
    }

    // Pages

    public function test_the_forgot_password_page_renders_for_guests(): void
    {
        $this->get('/forgot-password')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));
    }

    public function test_the_reset_page_gets_the_token_and_the_email_from_the_link(): void
    {
        $this->get('/reset-password/abc123?email=maria%40posadalosarcos.mx')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/ResetPassword')
                ->where('token', 'abc123')
                ->where('email', 'maria@posadalosarcos.mx'));
    }

    public function test_signed_in_users_are_sent_to_their_panel_instead(): void
    {
        $this->actingAs($this->user)->get('/forgot-password')->assertRedirect(route('app.dashboard'));
        $this->get('/reset-password/abc123')->assertRedirect(route('app.dashboard'));
    }

    public function test_the_login_page_links_to_the_recovery_form(): void
    {
        $this->assertSame('/forgot-password', route('password.request', absolute: false));
        $this->assertSame('/reset-password/token', route('password.reset', 'token', absolute: false));
    }

    // Asking for the link

    public function test_an_active_user_gets_the_reset_link(): void
    {
        Notification::fake();

        $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => 'maria@posadalosarcos.mx'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('success', self::GENERIC_MESSAGE)
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($this->user, ResetPasswordNotification::class);
        Notification::assertCount(1);
    }

    public function test_an_unknown_email_gets_the_same_answer_and_no_email(): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'nadie@ejemplo.mx'])
            ->assertSessionHas('success', self::GENERIC_MESSAGE)
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_a_deactivated_user_gets_the_same_answer_and_no_email(): void
    {
        Notification::fake();
        $this->user->forceFill(['is_active' => false])->save();

        $this->post('/forgot-password', ['email' => 'maria@posadalosarcos.mx'])
            ->assertSessionHas('success', self::GENERIC_MESSAGE)
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidEmails(): array
    {
        return [
            'empty' => ['', 'Escribe tu correo electrónico.'],
            'malformed' => ['no-es-correo', 'Revisa tu correo, parece que le falta algo (por ejemplo, nombre@correo.com).'],
        ];
    }

    #[DataProvider('invalidEmails')]
    public function test_the_email_format_is_validated(string $email, string $message): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => $email])->assertSessionHasErrors(['email' => $message]);

        Notification::assertNothingSent();
    }

    public function test_requesting_links_is_rate_limited(): void
    {
        Notification::fake();

        foreach (range(1, 6) as $attempt) {
            $this->post('/forgot-password', ['email' => 'nadie@ejemplo.mx'])->assertSessionHas('success');
        }

        $this->post('/forgot-password', ['email' => 'nadie@ejemplo.mx'])->assertStatus(429);
    }

    // The email

    public function test_the_email_is_in_spanish_with_the_link_and_the_expiration(): void
    {
        $notification = new ResetPasswordNotification('el-token');
        $mail = $notification->toMail($this->user);
        $html = $mail->render()->toHtml();

        $this->assertSame('Restablece tu contraseña en Hotelito', $mail->subject);
        $this->assertSame('¡Hola, María Hernández!', $mail->greeting);
        $this->assertSame('Restablecer contraseña', $mail->actionText);
        $this->assertSame(url('/reset-password/el-token?email=maria%40posadalosarcos.mx'), $mail->actionUrl);

        foreach ([
            'Restablecer contraseña',
            'este enlace vence en 60 minutos',
            'Si tú no lo pediste',
            'Con cariño, el equipo de Hotelito',
            'Si tienes problemas con el botón «Restablecer contraseña»',
            'Todos los derechos reservados.',
        ] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }

        $this->assertStringNotContainsString('Regards', $html);
        $this->assertStringNotContainsString("If you're having trouble", $html);
    }

    public function test_the_link_in_the_email_opens_the_reset_page(): void
    {
        Notification::fake();
        $this->post('/forgot-password', ['email' => 'maria@posadalosarcos.mx']);

        $url = null;
        Notification::assertSentTo($this->user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$url): bool {
            $url = $notification->toMail($this->user)->actionUrl;

            return true;
        });

        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Auth/ResetPassword')
            ->where('email', 'maria@posadalosarcos.mx'));
    }

    // Choosing the new password

    public function test_a_valid_token_changes_the_password_and_the_user_can_sign_in_with_it(): void
    {
        Notification::fake();
        $this->post('/forgot-password', ['email' => 'maria@posadalosarcos.mx']);

        $token = null;
        Notification::assertSentTo($this->user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        $oldRememberToken = $this->user->fresh()->remember_token;

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'maria@posadalosarcos.mx',
            'password' => 'nueva-clave-segura',
            'password_confirmation' => 'nueva-clave-segura',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('success', 'Listo, cambiamos tu contraseña. Ya puedes iniciar sesión con la nueva.')
            ->assertSessionHasNoErrors();

        $user = $this->user->fresh();

        $this->assertTrue(Hash::check('nueva-clave-segura', $user->password));
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertNotSame($oldRememberToken, $user->remember_token);

        $this->assertGuest();
        $this->post('/login', ['email' => 'maria@posadalosarcos.mx', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'maria@posadalosarcos.mx', 'password' => 'nueva-clave-segura'])->assertRedirect(route('app.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_token_can_only_be_used_once(): void
    {
        $token = Password::createToken($this->user);
        $payload = ['token' => $token, 'email' => 'maria@posadalosarcos.mx', 'password' => 'nueva-clave-segura', 'password_confirmation' => 'nueva-clave-segura'];

        $this->post('/reset-password', $payload)->assertRedirect(route('login'));

        $this->post('/reset-password', [...$payload, 'password' => 'otra-clave-distinta', 'password_confirmation' => 'otra-clave-distinta'])
            ->assertSessionHasErrors(['email' => 'El enlace para restablecer tu contraseña no es válido o ya venció. Solicita uno nuevo.']);

        $this->assertTrue(Hash::check('nueva-clave-segura', $this->user->fresh()->password));
    }

    public function test_a_wrong_token_is_rejected_and_the_password_is_unchanged(): void
    {
        Password::createToken($this->user);

        $this->post('/reset-password', [
            'token' => 'token-equivocado',
            'email' => 'maria@posadalosarcos.mx',
            'password' => 'nueva-clave-segura',
            'password_confirmation' => 'nueva-clave-segura',
        ])->assertSessionHasErrors(['email' => 'El enlace para restablecer tu contraseña no es válido o ya venció. Solicita uno nuevo.']);

        $this->assertTrue(Hash::check('password', $this->user->fresh()->password));
    }

    public function test_an_expired_token_is_rejected(): void
    {
        $token = Password::createToken($this->user);

        $this->travel(61)->minutes();

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'maria@posadalosarcos.mx',
            'password' => 'nueva-clave-segura',
            'password_confirmation' => 'nueva-clave-segura',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('password', $this->user->fresh()->password));
    }

    public function test_a_deactivated_user_cannot_reset_the_password_even_with_a_valid_token(): void
    {
        $token = Password::createToken($this->user);
        $this->user->forceFill(['is_active' => false])->save();

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'maria@posadalosarcos.mx',
            'password' => 'nueva-clave-segura',
            'password_confirmation' => 'nueva-clave-segura',
        ])->assertSessionHasErrors(['email' => 'El enlace para restablecer tu contraseña no es válido o ya venció. Solicita uno nuevo.']);

        $this->assertTrue(Hash::check('password', $this->user->fresh()->password));
    }

    /**
     * @return array<string, array{array<string, string>, string, string}>
     */
    public static function invalidResets(): array
    {
        return [
            'no password' => [['password' => '', 'password_confirmation' => ''], 'password', 'Escribe tu nueva contraseña.'],
            'too short' => [['password' => 'corta', 'password_confirmation' => 'corta'], 'password', 'La contraseña debe tener al menos 8 caracteres.'],
            'confirmation does not match' => [['password_confirmation' => 'otra-distinta'], 'password', 'Las contraseñas no coinciden. Escríbelas otra vez.'],
            'no email' => [['email' => ''], 'email', 'Escribe tu correo electrónico.'],
            'no token' => [['token' => ''], 'token', 'El enlace no es válido. Solicita uno nuevo para restablecer tu contraseña.'],
        ];
    }

    /**
     * @param  array<string, string>  $overrides
     */
    #[DataProvider('invalidResets')]
    public function test_the_new_password_is_validated_in_spanish(array $overrides, string $field, string $message): void
    {
        $token = Password::createToken($this->user);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'maria@posadalosarcos.mx',
            'password' => 'nueva-clave-segura',
            'password_confirmation' => 'nueva-clave-segura',
            ...$overrides,
        ])->assertSessionHasErrors([$field => $message]);

        $this->assertTrue(Hash::check('password', $this->user->fresh()->password));
    }
}
