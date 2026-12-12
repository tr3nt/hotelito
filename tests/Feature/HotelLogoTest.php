<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Hotel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The logo of the hotel: who can upload, replace and remove it, what files are accepted and that
 * every hotel only ever touches its own folder.
 */
class HotelLogoTest extends TestCase
{
    use RefreshDatabase;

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

        Storage::fake('public');
        $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);

        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create();
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->housekeeper = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();
    }

    private function upload(User $user, UploadedFile $file, array $extra = [])
    {
        return $this->actingAs($user)->post(route('app.settings.logo.update'), ['logo' => $file, ...$extra]);
    }

    private function png(string $name = 'logo.png', int $kilobytes = 0): UploadedFile
    {
        $file = UploadedFile::fake()->image($name, 300, 300);

        return $kilobytes > 0 ? $file->size($kilobytes) : $file;
    }

    /**
     * A real file on disk. Laravel's fake files get their type from the name, while a real upload is
     * identified by its content, which is what the rules check in production.
     */
    private function realFile(string $name, string $content, string $mime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'logo');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, $mime, null, true);
    }

    // ----------------------------------------------------------------------------------------------------
    // Upload, replace and remove
    // ----------------------------------------------------------------------------------------------------

    public function test_an_owner_uploads_the_logo_into_the_folder_of_their_hotel(): void
    {
        $this->upload($this->owner, $this->png())
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Listo, actualizamos el logo de tu hotel.');

        $path = $this->hotelA->fresh()->logo_path;

        $this->assertSame('hotels/'.$this->hotelA->id.'/logo_'.CarbonImmutable::now()->timestamp.'.png', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertSame(Storage::disk('public')->url($path), $this->hotelA->fresh()->logo_url);
    }

    public function test_a_manager_can_upload_the_logo_too(): void
    {
        $this->upload($this->manager, $this->png())->assertSessionHasNoErrors();

        $path = $this->hotelA->fresh()->logo_path;
        $this->assertStringStartsWith('hotels/'.$this->hotelA->id.'/logo_', (string) $path);
        Storage::disk('public')->assertExists($path);
    }

    #[DataProvider('acceptedImages')]
    public function test_png_jpg_and_webp_images_up_to_2_mb_are_accepted(string $name, int $kilobytes, string $extension): void
    {
        $this->upload($this->owner, $this->png($name, $kilobytes))->assertSessionHasNoErrors();

        $this->assertMatchesRegularExpression('#^hotels/'.$this->hotelA->id.'/logo_\d+\.'.$extension.'$#', (string) $this->hotelA->fresh()->logo_path);
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function acceptedImages(): array
    {
        return [
            'png' => ['logo.png', 0, 'png'],
            'jpg' => ['logo.jpg', 0, '(?:jpg|jpeg)'],
            'jpeg' => ['logo.jpeg', 0, '(?:jpg|jpeg)'],
            'webp' => ['logo.webp', 0, 'webp'],
            'exactly 2 MB' => ['logo.png', 2048, 'png'],
        ];
    }

    public function test_a_new_logo_replaces_and_deletes_the_previous_file(): void
    {
        $this->upload($this->owner, $this->png('first.png'))->assertSessionHasNoErrors();
        $firstPath = $this->hotelA->fresh()->logo_path;

        $this->travel(2)->seconds();
        $this->upload($this->owner, $this->png('second.png'))->assertSessionHasNoErrors();
        $secondPath = $this->hotelA->fresh()->logo_path;

        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);
        $this->assertCount(1, Storage::disk('public')->allFiles('hotels/'.$this->hotelA->id));
    }

    public function test_uploading_twice_in_the_same_second_keeps_the_file(): void
    {
        $this->upload($this->owner, $this->png('first.png'))->assertSessionHasNoErrors();
        $this->upload($this->owner, $this->png('second.png'))->assertSessionHasNoErrors();

        $path = $this->hotelA->fresh()->logo_path;

        Storage::disk('public')->assertExists($path);
        $this->assertCount(1, Storage::disk('public')->allFiles('hotels/'.$this->hotelA->id));
    }

    public function test_an_owner_and_a_manager_can_remove_the_logo(): void
    {
        foreach ([$this->owner, $this->manager] as $user) {
            $this->upload($user, $this->png())->assertSessionHasNoErrors();
            $path = $this->hotelA->fresh()->logo_path;
            Storage::disk('public')->assertExists($path);

            $this->actingAs($user)
                ->delete(route('app.settings.logo.destroy'))
                ->assertRedirect()
                ->assertSessionHas('success', 'Quitamos el logo. Se muestra de nuevo el ícono de Hotelito.');

            $this->assertNull($this->hotelA->fresh()->logo_path);
            $this->assertNull($this->hotelA->fresh()->logo_url);
            Storage::disk('public')->assertMissing($path);

            $this->travel(2)->seconds();
        }
    }

    public function test_removing_a_logo_that_does_not_exist_is_harmless(): void
    {
        $this->actingAs($this->owner)
            ->delete(route('app.settings.logo.destroy'))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertNull($this->hotelA->fresh()->logo_path);
    }

    // ----------------------------------------------------------------------------------------------------
    // What is accepted
    // ----------------------------------------------------------------------------------------------------

    public function test_svg_files_are_rejected_even_when_renamed(): void
    {
        $svg = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script><rect width="10" height="10"/></svg>';

        // The browser may say anything about the file; its content is what counts.
        foreach ([['logo.svg', 'image/svg+xml'], ['logo.png', 'image/png'], ['logo.jpg', 'image/jpeg'], ['logo.webp', 'image/webp']] as [$name, $mime]) {
            $this->upload($this->owner, $this->realFile($name, $svg, $mime))
                ->assertSessionHasErrors(['logo' => 'El logo debe ser una imagen PNG, JPG o WebP.']);
        }

        $this->assertNull($this->hotelA->fresh()->logo_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_files_that_are_not_images_are_rejected(): void
    {
        $files = [
            UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->create('logo.gif', 10, 'image/gif'),
            $this->realFile('logo.png', '<?php echo "hola";', 'image/png'),
            $this->realFile('logo.jpg', 'esto es solo texto', 'image/jpeg'),
        ];

        foreach ($files as $file) {
            $this->upload($this->owner, $file)->assertSessionHasErrors('logo');
        }

        $this->assertNull($this->hotelA->fresh()->logo_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_images_larger_than_2_mb_are_rejected_and_the_current_logo_stays(): void
    {
        $this->upload($this->owner, $this->png())->assertSessionHasNoErrors();
        $current = $this->hotelA->fresh()->logo_path;

        $this->travel(2)->seconds();
        $this->upload($this->owner, $this->png('big.png', 2049))
            ->assertSessionHasErrors(['logo' => 'El logo pesa demasiado. Usa una imagen de máximo 2 MB.']);

        $this->assertSame($current, $this->hotelA->fresh()->logo_path);
        Storage::disk('public')->assertExists($current);
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public function test_the_logo_is_required(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.settings.logo.update'), [])
            ->assertSessionHasErrors(['logo' => 'Elige la imagen del logo.']);

        $this->actingAs($this->owner)
            ->post(route('app.settings.logo.update'), ['logo' => 'no-es-un-archivo'])
            ->assertSessionHasErrors('logo');
    }

    // ----------------------------------------------------------------------------------------------------
    // Permissions
    // ----------------------------------------------------------------------------------------------------

    public function test_a_receptionist_and_housekeeping_cannot_change_or_remove_the_logo(): void
    {
        $this->upload($this->owner, $this->png())->assertSessionHasNoErrors();
        $path = $this->hotelA->fresh()->logo_path;

        foreach ([$this->receptionist, $this->housekeeper] as $user) {
            $this->upload($user, $this->png('intruder.png'))->assertForbidden();
            $this->actingAs($user)->delete(route('app.settings.logo.destroy'))->assertForbidden();
        }

        $this->assertSame($path, $this->hotelA->fresh()->logo_path);
        Storage::disk('public')->assertExists($path);
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public function test_a_visitor_who_is_not_signed_in_is_sent_to_the_login(): void
    {
        $this->post(route('app.settings.logo.update'), ['logo' => $this->png()])->assertRedirect(route('login'));
        $this->delete(route('app.settings.logo.destroy'))->assertRedirect(route('login'));

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_only_owners_and_managers_get_the_permission_to_manage_the_logo(): void
    {
        foreach ([[$this->owner, true], [$this->manager, true], [$this->receptionist, false], [$this->housekeeper, false]] as [$user, $expected]) {
            $this->actingAs($user)
                ->get(route('app.housekeeping.index'))
                ->assertInertia(fn (Assert $page) => $page->where('auth.can.manage_logo', $expected));
        }
    }

    // ----------------------------------------------------------------------------------------------------
    // What the panel shows
    // ----------------------------------------------------------------------------------------------------

    public function test_every_role_of_the_hotel_gets_the_logo_url_to_show_in_the_menu(): void
    {
        $this->actingAs($this->receptionist)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.hotel.logo_url', null));

        $this->upload($this->owner, $this->png())->assertSessionHasNoErrors();
        $url = Storage::disk('public')->url($this->hotelA->fresh()->logo_path);

        foreach ([$this->owner, $this->manager, $this->receptionist] as $user) {
            // A new request loads the user and their hotel again.
            $this->actingAs($user->fresh())
                ->get(route('app.dashboard'))
                ->assertInertia(fn (Assert $page) => $page->where('auth.hotel.logo_url', $url));
        }

        $this->actingAs($this->housekeeper->fresh())
            ->get(route('app.housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.hotel.logo_url', $url));
    }

    public function test_the_logo_path_is_never_shared_with_the_browser_only_its_url(): void
    {
        $this->upload($this->owner, $this->png())->assertSessionHasNoErrors();

        $this->actingAs($this->owner)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->missing('auth.hotel.logo_path'));
    }

    // ----------------------------------------------------------------------------------------------------
    // Isolation between hotels
    // ----------------------------------------------------------------------------------------------------

    public function test_each_hotel_only_touches_its_own_logo(): void
    {
        $this->upload($this->owner, $this->png())->assertSessionHasNoErrors();
        $pathA = $this->hotelA->fresh()->logo_path;

        $this->travel(2)->seconds();
        $this->upload($this->ownerB, $this->png('b.png'))->assertSessionHasNoErrors();
        $pathB = $this->hotelB->fresh()->logo_path;

        $this->assertStringStartsWith('hotels/'.$this->hotelB->id.'/', (string) $pathB);
        $this->assertSame($pathA, $this->hotelA->fresh()->logo_path);
        Storage::disk('public')->assertExists($pathA);

        $this->actingAs($this->ownerB)->delete(route('app.settings.logo.destroy'))->assertSessionHasNoErrors();

        Storage::disk('public')->assertMissing($pathB);
        Storage::disk('public')->assertExists($pathA);
        $this->assertSame($pathA, $this->hotelA->fresh()->logo_path);
    }

    public function test_a_hotel_id_or_path_sent_by_the_client_is_ignored(): void
    {
        $this->upload($this->owner, $this->png())->assertSessionHasNoErrors();
        $pathA = $this->hotelA->fresh()->logo_path;

        $this->travel(2)->seconds();
        $this->upload($this->ownerB, $this->png('b.png'), ['hotel_id' => $this->hotelA->id, 'logo_path' => 'hotels/'.$this->hotelA->id.'/hacked.png'])
            ->assertSessionHasNoErrors();

        $this->assertSame($pathA, $this->hotelA->fresh()->logo_path);
        $this->assertStringStartsWith('hotels/'.$this->hotelB->id.'/', (string) $this->hotelB->fresh()->logo_path);
        Storage::disk('public')->assertMissing('hotels/'.$this->hotelA->id.'/hacked.png');
    }

    public function test_another_hotel_never_sees_the_logo_of_this_one(): void
    {
        $this->upload($this->owner, $this->png())->assertSessionHasNoErrors();

        $this->actingAs($this->ownerB)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.hotel.logo_url', null));
    }

    public function test_a_hotel_without_a_logo_has_no_url(): void
    {
        $this->assertNull($this->hotelA->logo_url);

        $this->hotelA->update(['logo_path' => '']);

        $this->assertNull($this->hotelA->fresh()->logo_url);
    }
}
