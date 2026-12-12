<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CfdiInvoiceType;
use App\Enums\InvoiceStatus;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\CfdiInvoice;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\CfdiPdfService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The invoices module (income and expense CFDI kept with their original XML), its link with reservations and the
 * accounting role, who only works there. Uses the CFDI 4.0 fixture of the PDF tests.
 */
class CfdiInvoicesAndAccountantTest extends TestCase
{
    use RefreshDatabase;

    private const UUID = '6128396F-C09B-4EC6-8699-43C5F7E3B230';

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $owner;

    private User $manager;

    private User $receptionist;

    private User $housekeeper;

    private User $accountant;

    private User $ownerB;

    private User $accountantB;

    private Room $room;

    private Guest $guest;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        // Saturday 12/12/2026, 10:00 in Mexico City.
        $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);

        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create();
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->housekeeper = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create();
        $this->accountant = User::factory()->for($this->hotelA)->role(UserRole::Accountant)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();
        $this->accountantB = User::factory()->for($this->hotelB)->role(UserRole::Accountant)->create();

        $roomType = RoomType::factory()->for($this->hotelA)->create(['base_price' => 1000]);
        $this->room = Room::factory()->for($this->hotelA)->create(['room_type_id' => $roomType->id, 'name' => '101']);
        $this->guest = Guest::factory()->for($this->hotelA)->create();
    }

    private function xml(string $version = '4.0'): string
    {
        return (string) file_get_contents(base_path("tests/Fixtures/cfdi/cfdi-{$version}.xml"));
    }

    private function upload(?string $xml = null, string $name = 'factura.xml'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $xml ?? $this->xml());
    }

    /**
     * Another invoice: same fixture with a different UUID and folio.
     */
    private function otherXml(string $uuid, string $folio = '2000'): string
    {
        return str_replace([self::UUID, 'Folio="1024"'], [$uuid, 'Folio="'.$folio.'"'], $this->xml());
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function store(User $user, string $type = 'income', ?string $xml = null, array $extra = []): TestResponse
    {
        return $this->actingAs($user->fresh())->post(route('app.invoices.store'), [
            'xml' => $this->upload($xml),
            'type' => $type,
            ...$extra,
        ], ['Accept' => 'application/json']);
    }

    private function reservation(string $checkIn = '2026-12-20', string $checkOut = '2026-12-22', array $attributes = []): Reservation
    {
        return Reservation::factory()->for($this->hotelA)->between($checkIn, $checkOut)->withStatus(ReservationStatus::Confirmed)->create([
            'room_id' => $this->room->id,
            'guest_id' => $this->guest->id,
            ...$attributes,
        ]);
    }

    private function invoiceOf(Hotel $hotel, CfdiInvoiceType $type = CfdiInvoiceType::Income, array $attributes = []): CfdiInvoice
    {
        return CfdiInvoice::factory()->for($hotel)->state(['type' => $type])->create($attributes);
    }

    /**
     * The PDF is shown in the browser (`inline`), not saved: it opens in the new tab of its button.
     */
    private function assertInlinePdf(TestResponse $response, string $fileName): void
    {
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('inline; filename='.$fileName, $response->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
    }

    // ----------------------------------------------------------------------------------------------------
    // Accounting role
    // ----------------------------------------------------------------------------------------------------

    public function test_accounting_lands_on_invoices_when_it_enters_the_panel(): void
    {
        $this->assertSame('app.invoices.index', $this->accountant->homeRoute());

        $this->actingAs($this->accountant)->get('/app')->assertRedirect(route('app.invoices.index'));
    }

    public function test_accounting_signing_in_always_lands_on_invoices_even_after_a_remembered_url(): void
    {
        $this->accountant->forceFill(['password' => bcrypt('contraseña-segura-1')])->save();

        $this->withSession(['url.intended' => url('/app/dashboard')])
            ->post(route('login.store'), ['email' => $this->accountant->email, 'password' => 'contraseña-segura-1'])
            ->assertRedirect(route('app.invoices.index'));
    }

    public function test_accounting_uploads_income_and_expense_downloads_the_untouched_xml_and_the_pdf(): void
    {
        $income = $this->store($this->accountant, 'income')->assertCreated();
        $expense = $this->store($this->accountant, 'expense', $this->otherXml('AAAAAAAA-1111-4222-8333-444444444444'))->assertCreated();

        $income->assertJsonPath('invoice.type', 'income')->assertJsonPath('invoice.reference', 'A 1024');
        $expense->assertJsonPath('invoice.type', 'expense');

        $original = $this->xml();
        $stored = CfdiInvoice::query()->findOrFail($income->json('invoice.id'));
        // Exactly the same text: the SAT validates that one.
        $this->assertSame($original, $stored->xml_content);

        $download = $this->actingAs($this->accountant->fresh())->get(route('app.invoices.download-xml', $stored))->assertOk();
        $this->assertSame($original, $download->getContent());
        $this->assertSame('application/xml; charset=UTF-8', $download->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=XAXX010101000_A1024.xml', (string) $download->headers->get('Content-Disposition'));

        $pdf = $this->actingAs($this->accountant->fresh())->get(route('app.invoices.download-pdf', $stored))->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertInlinePdf($pdf, 'XAXX010101000_A1024.pdf');

        $this->actingAs($this->accountant->fresh())->delete(route('app.invoices.destroy', $stored))->assertRedirect();
        $this->assertModelMissing($stored);
    }

    public function test_accounting_can_use_the_quick_converter(): void
    {
        $this->actingAs($this->accountant)->get(route('app.cfdi-pdf.index'))->assertRedirect(route('app.invoices.index', ['tab' => 'converter']));
        $this->actingAs($this->accountant->fresh())->get(route('app.invoices.index', ['tab' => 'converter']))->assertOk();
        $this->actingAs($this->accountant->fresh())->postJson(route('app.cfdi-pdf.preview'), ['xml' => $this->upload()])->assertOk()->assertJsonPath('uuid', self::UUID);

        $pdf = $this->actingAs($this->accountant->fresh())->post(route('app.cfdi-pdf.generate'), ['xml' => $this->upload()], ['Accept' => 'application/json'])->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function screensAccountingCannotOpen(): array
    {
        return [
            'dashboard' => ['app.dashboard'],
            'rooms' => ['app.rooms.index'],
            'room types' => ['app.room-types.index'],
            'cleaning board' => ['app.housekeeping.index'],
            'reservations' => ['app.reservations.index'],
            'guests' => ['app.guests.index'],
            'events' => ['app.space-bookings.index'],
            'spaces' => ['app.spaces.index'],
            'seasonal rates' => ['app.seasonal-rates.index'],
            'payments' => ['app.payments.index'],
            'cash shifts' => ['app.cash-shifts.index'],
            'expenses' => ['app.expenses.index'],
            'balance' => ['app.balance.index'],
            'staff' => ['app.staff.index'],
            'team' => ['app.team.index'],
            'settings' => ['app.settings.edit'],
            'ai assistant' => ['app.ai-receptionist.index'],
            'ai assistant widget' => ['app.ai-receptionist.widget.show'],
            'external bookings polling' => ['app.notifications.external-bookings'],
            'guest search' => ['app.guests.search'],
            'event calendar data' => ['app.space-bookings.calendar'],
        ];
    }

    #[DataProvider('screensAccountingCannotOpen')]
    public function test_accounting_gets_403_everywhere_but_invoices(string $route): void
    {
        $this->actingAs($this->accountant)->get(route($route))->assertForbidden();
    }

    public function test_accounting_cannot_change_anything_outside_invoices(): void
    {
        $reservation = $this->reservation();

        $this->actingAs($this->accountant)->post(route('app.reservations.store'), [])->assertForbidden();
        $this->actingAs($this->accountant)->patch(route('app.reservations.invoice.update', $reservation), ['requires_invoice' => true])->assertForbidden();
        $this->actingAs($this->accountant)->patch(route('app.housekeeping.rooms.update', $this->room), ['status' => 'cleaning'])->assertForbidden();
        $this->actingAs($this->accountant)->post(route('app.settings.logo.update'), [])->assertForbidden();
        $this->actingAs($this->accountant)->post(route('app.settings.public-api.generate-key'))->assertForbidden();
        $this->actingAs($this->accountant)->post(route('app.ai-receptionist.widget.messages.store'), ['content' => 'hola'])->assertForbidden();
        $this->actingAs($this->accountant)->post(route('app.team.store'), [])->assertForbidden();
        $this->actingAs($this->accountant)->put(route('app.settings.update'), [])->assertForbidden();
    }

    public function test_accounting_gets_the_permissions_of_invoices_only(): void
    {
        $this->actingAs($this->accountant)
            ->get(route('app.invoices.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.role', 'accountant')
                ->where('auth.user.role_label', 'Contabilidad')
                ->where('auth.can.access_invoices', true)
                ->where('auth.can.manage_invoices', true)
                ->where('auth.can.access_front_desk', false)
                ->where('auth.can.access_housekeeping_board', false)
                ->where('auth.can.manage_team', false)
                ->where('auth.can.manage_expenses', false)
                ->where('auth.can.manage_settings', false)
                ->where('canManage', true));
    }

    public function test_the_owner_creates_an_accounting_user_who_then_lands_on_invoices(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.team.store'), ['name' => 'Laura Contreras', 'email' => 'laura@contadores.mx', 'role' => 'accountant', 'password' => 'contraseña-segura-1'])
            ->assertSessionHasNoErrors();

        $member = User::query()->where('email', 'laura@contadores.mx')->firstOrFail();

        $this->assertSame(UserRole::Accountant, $member->role);
        $this->assertSame($this->hotelA->id, $member->hotel_id);
        $this->assertSame('app.invoices.index', $member->homeRoute());

        $this->actingAs($this->owner->fresh())
            ->put(route('app.team.update', $this->receptionist), ['name' => $this->receptionist->name, 'email' => $this->receptionist->email, 'role' => 'accountant'])
            ->assertSessionHasNoErrors();
        $this->assertSame(UserRole::Accountant, $this->receptionist->fresh()->role);
    }

    // ----------------------------------------------------------------------------------------------------
    // Duplicates and hotels
    // ----------------------------------------------------------------------------------------------------

    public function test_the_same_invoice_cannot_be_loaded_twice_in_a_hotel(): void
    {
        $this->store($this->owner)->assertCreated();

        $this->store($this->manager)
            ->assertUnprocessable()
            ->assertJsonPath('errors.xml.0', 'Esta factura (UUID) ya fue cargada anteriormente.');

        // The same UUID written in lowercase is the same invoice.
        $this->store($this->owner, 'income', str_replace(self::UUID, strtolower(self::UUID), $this->xml()))
            ->assertUnprocessable()
            ->assertJsonPath('errors.xml.0', 'Esta factura (UUID) ya fue cargada anteriormente.');

        // Even as an expense: it is still that invoice of that hotel.
        $this->store($this->owner, 'expense')->assertUnprocessable();

        $this->assertSame(1, CfdiInvoice::query()->count());
    }

    public function test_another_hotel_can_have_the_same_invoice(): void
    {
        $this->store($this->owner)->assertCreated();
        $this->store($this->ownerB)->assertCreated();

        $this->assertSame(2, CfdiInvoice::query()->withoutGlobalScopes()->where('uuid', self::UUID)->count());
        $this->assertSame([$this->hotelA->id, $this->hotelB->id], CfdiInvoice::query()->withoutGlobalScopes()->orderBy('hotel_id')->pluck('hotel_id')->all());
    }

    public function test_the_database_itself_refuses_a_repeated_uuid_in_the_same_hotel(): void
    {
        $this->invoiceOf($this->hotelA, attributes: ['uuid' => self::UUID]);
        $this->invoiceOf($this->hotelB, attributes: ['uuid' => self::UUID]);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->invoiceOf($this->hotelA, attributes: ['uuid' => self::UUID]);
    }

    public function test_invoices_without_a_uuid_do_not_collide(): void
    {
        $this->invoiceOf($this->hotelA, attributes: ['uuid' => null]);
        $this->invoiceOf($this->hotelA, attributes: ['uuid' => null]);

        $this->assertSame(2, CfdiInvoice::query()->count());
    }

    public function test_a_hotel_never_sees_downloads_or_deletes_the_invoices_of_another(): void
    {
        $theirs = $this->invoiceOf($this->hotelB, attributes: ['folio' => '777', 'receptor_name' => 'Cliente del Hotel B']);
        $theirsExpense = $this->invoiceOf($this->hotelB, CfdiInvoiceType::Expense);

        foreach ([$theirs, $theirsExpense] as $invoice) {
            $this->actingAs($this->owner->fresh())->get(route('app.invoices.download-xml', $invoice))->assertNotFound();
            $this->actingAs($this->owner->fresh())->get(route('app.invoices.download-pdf', $invoice))->assertNotFound();
            $this->actingAs($this->owner->fresh())->delete(route('app.invoices.destroy', $invoice))->assertNotFound();
            $this->actingAs($this->accountant->fresh())->get(route('app.invoices.download-xml', $invoice))->assertNotFound();
        }

        $this->assertModelExists($theirs);

        foreach (['income', 'expense'] as $tab) {
            $response = $this->actingAs($this->owner->fresh())->get(route('app.invoices.index', ['tab' => $tab]))->assertOk();
            $this->assertStringNotContainsString('Cliente del Hotel B', $response->getContent());
            $response->assertInertia(fn (Assert $page) => $page->has('invoices', 0)->where('totals.count', 0));
        }
    }

    public function test_the_hotel_and_the_uploader_come_from_the_session_never_from_the_request(): void
    {
        $response = $this->store($this->owner, 'income', null, ['hotel_id' => $this->hotelB->id, 'uploaded_by' => $this->ownerB->id])->assertCreated();

        $invoice = CfdiInvoice::query()->findOrFail($response->json('invoice.id'));

        $this->assertSame($this->hotelA->id, $invoice->hotel_id);
        $this->assertSame($this->owner->id, $invoice->uploaded_by);
    }

    // ----------------------------------------------------------------------------------------------------
    // What is kept
    // ----------------------------------------------------------------------------------------------------

    public function test_the_data_of_the_list_is_copied_from_the_xml(): void
    {
        $invoice = CfdiInvoice::query()->findOrFail($this->store($this->owner)->json('invoice.id'));

        $this->assertSame(CfdiInvoiceType::Income, $invoice->type);
        $this->assertSame(self::UUID, $invoice->uuid);
        $this->assertSame('A', $invoice->serie);
        $this->assertSame('1024', $invoice->folio);
        $this->assertSame('POS010101AB1', $invoice->emisor_rfc);
        $this->assertSame('POSADA LOS ARCOS SA DE CV', $invoice->emisor_name);
        $this->assertSame('XAXX010101000', $invoice->receptor_rfc);
        $this->assertSame('PUBLICO EN GENERAL', $invoice->receptor_name);
        $this->assertSame('3000.00', $invoice->subtotal);
        $this->assertSame('3360.00', $invoice->total);
        $this->assertSame('MXN', $invoice->currency);
        // 14:30 in Mexico City (UTC-6) is 20:30 UTC.
        $this->assertSame('2026-12-10 20:30:00', $invoice->issued_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_the_uuid_is_kept_in_uppercase(): void
    {
        $invoice = CfdiInvoice::query()->findOrFail($this->store($this->owner, 'income', str_replace(self::UUID, strtolower(self::UUID), $this->xml()))->json('invoice.id'));

        $this->assertSame(self::UUID, $invoice->uuid);
    }

    public function test_the_xml_is_returned_byte_for_byte_even_with_a_bom_and_windows_line_breaks(): void
    {
        $original = "\xEF\xBB\xBF".str_replace("\n", "\r\n", $this->xml())."\r\n\r\n";

        $invoice = CfdiInvoice::query()->findOrFail($this->store($this->owner, 'income', $original)->assertCreated()->json('invoice.id'));

        $this->assertSame($original, $this->actingAs($this->owner->fresh())->get(route('app.invoices.download-xml', $invoice))->getContent());
    }

    public function test_the_pdf_opens_in_the_browser_and_the_xml_is_still_saved_as_a_file(): void
    {
        $invoice = CfdiInvoice::query()->findOrFail($this->store($this->owner)->assertCreated()->json('invoice.id'));

        $pdf = $this->actingAs($this->owner->fresh())->get(route('app.invoices.download-pdf', $invoice))->assertOk();
        $xml = $this->actingAs($this->owner->fresh())->get(route('app.invoices.download-xml', $invoice))->assertOk();

        $this->assertInlinePdf($pdf, 'XAXX010101000_A1024.pdf');
        $this->assertSame('no-store, private', $pdf->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $pdf->headers->get('X-Content-Type-Options'));

        // The XML does not change: it is downloaded.
        $this->assertSame('attachment; filename=XAXX010101000_A1024.xml', $xml->headers->get('Content-Disposition'));
        $this->assertSame('application/xml; charset=UTF-8', $xml->headers->get('Content-Type'));
    }

    public function test_the_pdf_of_every_role_that_can_see_it_opens_inline_and_an_expense_one_too(): void
    {
        $income = CfdiInvoice::query()->findOrFail($this->store($this->owner)->assertCreated()->json('invoice.id'));
        $expenseXml = str_replace(['Rfc="POS010101AB1"', self::UUID, 'Folio="1024"'], ['Rfc="BCE010101AA1"', 'FFFFFFFF-1111-4222-8333-444444444444', 'Folio="55"'], $this->xml());
        $expense = CfdiInvoice::query()->findOrFail($this->store($this->owner, 'expense', $expenseXml)->assertCreated()->json('invoice.id'));

        foreach ([$this->owner, $this->manager, $this->accountant, $this->receptionist] as $user) {
            $this->assertInlinePdf($this->actingAs($user->fresh())->get(route('app.invoices.download-pdf', $income))->assertOk(), 'XAXX010101000_A1024.pdf');
        }

        // An expense invoice is named after its supplier.
        foreach ([$this->owner, $this->manager, $this->accountant] as $user) {
            $this->assertInlinePdf($this->actingAs($user->fresh())->get(route('app.invoices.download-pdf', $expense))->assertOk(), 'BCE010101AA1_A55.pdf');
        }
    }

    public function test_the_download_names_use_the_rfc_of_the_other_side_and_the_folio_or_the_uuid(): void
    {
        $income = $this->invoiceOf($this->hotelA, attributes: ['receptor_rfc' => 'GOMA800101AB2', 'serie' => 'B', 'folio' => '77']);
        $expense = $this->invoiceOf($this->hotelA, CfdiInvoiceType::Expense, ['emisor_rfc' => 'PRO010101XX1', 'serie' => null, 'folio' => null, 'uuid' => self::UUID]);

        $this->assertStringContainsString('filename=GOMA800101AB2_B77.xml', (string) $this->actingAs($this->owner->fresh())->get(route('app.invoices.download-xml', $income))->headers->get('Content-Disposition'));
        $this->assertStringContainsString('filename=PRO010101XX1_'.self::UUID.'.xml', (string) $this->actingAs($this->owner->fresh())->get(route('app.invoices.download-xml', $expense))->headers->get('Content-Disposition'));
    }

    public function test_a_file_that_is_not_a_valid_cfdi_is_refused_with_a_clear_message(): void
    {
        $cases = [
            ['<?xml version="1.0"?><nota>hola</nota>', 'no es una factura CFDI'],
            ['no es xml', 'no es un XML válido'],
            [preg_replace('#<tfd:TimbreFiscalDigital.*?/>#s', '', $this->xml()), 'no está timbrada'],
            ['<?xml version="1.0"?><!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd">]><a>&x;</a>', 'por seguridad'],
            [str_replace('Total="3360.00"', 'Total="1e9999"', $this->xml()), 'Total válido'],
        ];

        foreach ($cases as [$xml, $message]) {
            $this->store($this->owner, 'income', $xml)
                ->assertUnprocessable()
                ->assertJsonPath('errors.xml.0', fn (string $text): bool => str_contains($text, $message));
        }

        $this->assertSame(0, CfdiInvoice::query()->count());
    }

    public function test_an_xml_that_is_not_utf8_is_refused_because_it_could_not_be_kept_intact(): void
    {
        $latin1 = mb_convert_encoding(str_replace('encoding="UTF-8"', 'encoding="ISO-8859-1"', $this->xml()), 'ISO-8859-1', 'UTF-8');

        $this->store($this->owner, 'income', $latin1)
            ->assertUnprocessable()
            ->assertJsonPath('errors.xml.0', fn (string $text): bool => str_contains($text, 'UTF-8'));

        $this->assertSame(0, CfdiInvoice::query()->count());
    }

    public function test_the_upload_is_validated(): void
    {
        $this->actingAs($this->owner)->postJson(route('app.invoices.store'), [])->assertUnprocessable()->assertJsonValidationErrors(['xml', 'type']);
        $this->actingAs($this->owner)->postJson(route('app.invoices.store'), ['xml' => $this->upload(), 'type' => 'otro'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->actingAs($this->owner)->postJson(route('app.invoices.store'), ['xml' => $this->upload($this->xml(), 'factura.pdf'), 'type' => 'income'])->assertUnprocessable()->assertJsonValidationErrors('xml');
        $this->actingAs($this->owner)->postJson(route('app.invoices.store'), ['xml' => UploadedFile::fake()->create('grande.xml', 2049), 'type' => 'income'])->assertUnprocessable()->assertJsonValidationErrors('xml');
        $this->actingAs($this->owner)->postJson(route('app.invoices.store'), ['xml' => $this->upload(), 'type' => 'income', 'notes' => str_repeat('a', 301)])->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->actingAs($this->owner)->postJson(route('app.invoices.store'), ['xml' => $this->upload(), 'type' => 'income', 'reservation_id' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('reservation_id');

        $this->assertSame(0, CfdiInvoice::query()->count());
    }

    public function test_the_note_is_saved_and_trimmed(): void
    {
        $this->store($this->owner, 'income', null, ['notes' => '  Evento de los López  '])->assertCreated();
        $this->assertSame('Evento de los López', CfdiInvoice::query()->firstOrFail()->notes);
    }

    // ----------------------------------------------------------------------------------------------------
    // Reservations
    // ----------------------------------------------------------------------------------------------------

    /**
     * @return array<string, array{string, string}>
     */
    public static function reservationDates(): array
    {
        return [
            'a recent reservation' => ['2026-12-20', '2026-12-22'],
            'a past reservation' => ['2026-06-01', '2026-06-04'],
        ];
    }

    #[DataProvider('reservationDates')]
    public function test_an_xml_attached_to_a_reservation_marks_it_as_invoiced(string $checkIn, string $checkOut): void
    {
        $reservation = $this->reservation($checkIn, $checkOut);

        $response = $this->store($this->receptionist, 'income', null, ['reservation_id' => $reservation->id])
            ->assertCreated()
            ->assertJsonPath('invoice.reservation_id', $reservation->id)
            ->assertJsonPath('invoice.reservation_code', $reservation->code);

        $this->assertStringContainsString($reservation->code, $response->json('message'));

        $invoice = CfdiInvoice::query()->firstOrFail();
        $this->assertSame(CfdiInvoiceType::Income, $invoice->type);
        $this->assertSame($reservation->id, $invoice->reservation_id);

        $reservation->refresh();
        $this->assertTrue($reservation->requires_invoice);
        $this->assertSame(InvoiceStatus::Invoiced, $reservation->invoice_status);
        $this->assertSame('A 1024', $reservation->invoice_folio);
        $this->assertNotNull($reservation->invoiced_at);
        $this->assertSame($invoice->id, $reservation->cfdiInvoice->id);
    }

    public function test_the_reservation_keeps_the_moment_it_was_first_invoiced(): void
    {
        $reservation = $this->reservation(attributes: ['requires_invoice' => true, 'invoice_status' => InvoiceStatus::Pending, 'invoiced_at' => '2026-12-01 09:00:00']);

        $this->store($this->owner, 'income', null, ['reservation_id' => $reservation->id])->assertCreated();

        $this->assertSame('2026-12-01 09:00:00', $reservation->fresh()->invoiced_at->format('Y-m-d H:i:s'));
        $this->assertSame(InvoiceStatus::Invoiced, $reservation->fresh()->invoice_status);
    }

    public function test_the_folio_of_the_reservation_is_the_uuid_when_the_invoice_has_no_folio(): void
    {
        $reservation = $this->reservation();
        $xml = str_replace([' Serie="A"', ' Folio="1024"'], '', $this->xml());

        $this->store($this->owner, 'income', $xml, ['reservation_id' => $reservation->id])->assertCreated();

        $this->assertSame(self::UUID, $reservation->fresh()->invoice_folio);
    }

    public function test_a_reservation_of_another_hotel_cannot_receive_an_invoice(): void
    {
        $roomType = RoomType::factory()->for($this->hotelB)->create();
        $room = Room::factory()->for($this->hotelB)->create(['room_type_id' => $roomType->id]);
        $foreign = Reservation::factory()->for($this->hotelB)->between('2026-12-20', '2026-12-22')->create(['room_id' => $room->id, 'guest_id' => Guest::factory()->for($this->hotelB)->create()->id]);

        $this->store($this->owner, 'income', null, ['reservation_id' => $foreign->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reservation_id');

        $this->assertSame(0, CfdiInvoice::query()->withoutGlobalScopes()->count());
        $this->assertFalse($foreign->fresh()->requires_invoice);
    }

    public function test_only_an_income_invoice_can_be_attached_to_a_reservation_and_only_one(): void
    {
        $reservation = $this->reservation();

        $this->store($this->owner, 'expense', null, ['reservation_id' => $reservation->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reservation_id');

        $this->store($this->owner, 'income', null, ['reservation_id' => $reservation->id])->assertCreated();

        $this->store($this->owner, 'income', $this->otherXml('BBBBBBBB-1111-4222-8333-444444444444'), ['reservation_id' => $reservation->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reservation_id');

        $this->assertSame(1, CfdiInvoice::query()->count());
    }

    public function test_a_refused_xml_leaves_the_reservation_untouched(): void
    {
        $reservation = $this->reservation();

        $this->store($this->owner, 'income', 'no es xml', ['reservation_id' => $reservation->id])->assertUnprocessable();

        $reservation->refresh();
        $this->assertFalse($reservation->requires_invoice);
        $this->assertSame(InvoiceStatus::NotRequired, $reservation->invoice_status);
    }

    public function test_the_reservations_list_gives_the_invoice_data_but_never_the_xml(): void
    {
        $with = $this->reservation('2026-12-20', '2026-12-22');
        $without = $this->reservation('2026-12-24', '2026-12-26');
        $this->store($this->receptionist, 'income', null, ['reservation_id' => $with->id])->assertCreated();

        $response = $this->actingAs($this->receptionist->fresh())->get(route('app.reservations.index', ['view' => 'list']))->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->where('reservations', fn ($reservations): bool => collect($reservations)->firstWhere('id', $with->id)['cfdi_invoice'] == [
                'id' => CfdiInvoice::query()->firstOrFail()->id,
                'uuid' => self::UUID,
                'uuid_short' => '6128396F',
                'reference' => 'A 1024',
                'receptor_rfc' => 'XAXX010101000',
                'receptor_name' => 'PUBLICO EN GENERAL',
                'total' => 3360.0,
                'currency' => 'MXN',
            ] && collect($reservations)->firstWhere('id', $without->id)['cfdi_invoice'] === null));

        $this->assertStringNotContainsString('TimbreFiscalDigital', $response->getContent());
        $this->assertStringNotContainsString('xml_content', $response->getContent());
    }

    public function test_a_reservation_never_loads_the_xml_of_its_invoice(): void
    {
        $reservation = $this->reservation();
        $this->store($this->owner, 'income', null, ['reservation_id' => $reservation->id])->assertCreated();

        $loaded = Reservation::query()->with('cfdiInvoice')->findOrFail($reservation->id)->cfdiInvoice;

        $this->assertNotNull($loaded);
        $this->assertArrayNotHasKey('xml_content', $loaded->getAttributes());
        $this->assertArrayNotHasKey('xml_content', $loaded->toArray());
        // Even when the model is fully loaded, the XML is hidden from JSON.
        $this->assertArrayNotHasKey('xml_content', CfdiInvoice::query()->firstOrFail()->toArray());
    }

    public function test_removing_the_xml_returns_the_reservation_to_pending(): void
    {
        $reservation = $this->reservation();
        $this->store($this->manager, 'income', null, ['reservation_id' => $reservation->id])->assertCreated();
        $invoice = CfdiInvoice::query()->firstOrFail();

        $this->actingAs($this->manager->fresh())
            ->delete(route('app.invoices.destroy', $invoice))
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $text): bool => str_contains($text, $reservation->code) && str_contains($text, 'pendiente'));

        $this->assertModelMissing($invoice);

        $reservation->refresh();
        $this->assertTrue($reservation->requires_invoice);
        $this->assertSame(InvoiceStatus::Pending, $reservation->invoice_status);
        $this->assertNull($reservation->invoice_folio);
        $this->assertNull($reservation->invoiced_at);
        $this->assertNull($reservation->fresh()->cfdiInvoice);
    }

    public function test_removing_an_invoice_that_is_not_for_a_reservation_that_requires_one_leaves_the_reservation_alone(): void
    {
        $reservation = $this->reservation();
        $invoice = $this->invoiceOf($this->hotelA, attributes: ['reservation_id' => $reservation->id]);

        $this->actingAs($this->owner)->delete(route('app.invoices.destroy', $invoice))->assertRedirect();

        $this->assertFalse($reservation->fresh()->requires_invoice);
        $this->assertSame(InvoiceStatus::NotRequired, $reservation->fresh()->invoice_status);
    }

    public function test_deleting_a_reservation_keeps_its_invoice(): void
    {
        $reservation = $this->reservation();
        $this->store($this->owner, 'income', null, ['reservation_id' => $reservation->id])->assertCreated();

        $reservation->delete();

        $this->assertNull(CfdiInvoice::query()->firstOrFail()->reservation_id);
    }

    // ----------------------------------------------------------------------------------------------------
    // Permissions by role
    // ----------------------------------------------------------------------------------------------------

    public function test_the_receptionist_handles_income_but_not_expenses_or_deleting(): void
    {
        $this->actingAs($this->receptionist)->get(route('app.invoices.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'income')->where('canManage', false));
        $this->actingAs($this->receptionist->fresh())->get(route('app.invoices.index', ['tab' => 'converter']))->assertOk();

        $income = $this->store($this->receptionist)->assertCreated();
        $invoice = CfdiInvoice::query()->findOrFail($income->json('invoice.id'));

        $this->assertSame($this->xml(), $this->actingAs($this->receptionist->fresh())->get(route('app.invoices.download-xml', $invoice))->assertOk()->getContent());
        $this->assertInlinePdf($this->actingAs($this->receptionist->fresh())->get(route('app.invoices.download-pdf', $invoice))->assertOk(), 'XAXX010101000_A1024.pdf');

        // Not the expense tab, not uploading an expense, not seeing or deleting anything of that type or any other.
        $this->actingAs($this->receptionist->fresh())->get(route('app.invoices.index', ['tab' => 'expense']))->assertForbidden();
        $this->store($this->receptionist, 'expense', $this->otherXml('CCCCCCCC-1111-4222-8333-444444444444'))->assertForbidden();
        $expense = $this->invoiceOf($this->hotelA, CfdiInvoiceType::Expense);
        $this->actingAs($this->receptionist->fresh())->get(route('app.invoices.download-xml', $expense))->assertForbidden();
        $this->actingAs($this->receptionist->fresh())->get(route('app.invoices.download-pdf', $expense))->assertForbidden();
        $this->actingAs($this->receptionist->fresh())->delete(route('app.invoices.destroy', $expense))->assertForbidden();
        $this->actingAs($this->receptionist->fresh())->delete(route('app.invoices.destroy', $invoice))->assertForbidden();

        $this->assertModelExists($invoice);
        $this->assertModelExists($expense);
        $this->assertSame(0, CfdiInvoice::query()->where('uuid', 'CCCCCCCC-1111-4222-8333-444444444444')->count());
    }

    public function test_the_receptionist_can_attach_an_xml_from_a_reservation(): void
    {
        $reservation = $this->reservation();

        $this->store($this->receptionist, 'income', null, ['reservation_id' => $reservation->id])->assertCreated();

        $this->assertSame(InvoiceStatus::Invoiced, $reservation->fresh()->invoice_status);
    }

    public function test_housekeeping_gets_403_in_the_whole_module(): void
    {
        $invoice = $this->invoiceOf($this->hotelA);

        $this->actingAs($this->housekeeper)->get(route('app.invoices.index'))->assertForbidden();
        $this->actingAs($this->housekeeper)->get(route('app.invoices.index', ['tab' => 'expense']))->assertForbidden();
        $this->actingAs($this->housekeeper)->get(route('app.invoices.index', ['tab' => 'converter']))->assertForbidden();
        $this->actingAs($this->housekeeper)->get(route('app.cfdi-pdf.index'))->assertForbidden();
        $this->actingAs($this->housekeeper)->post(route('app.invoices.store'), ['xml' => $this->upload(), 'type' => 'income'], ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs($this->housekeeper)->get(route('app.invoices.download-xml', $invoice))->assertForbidden();
        $this->actingAs($this->housekeeper)->get(route('app.invoices.download-pdf', $invoice))->assertForbidden();
        $this->actingAs($this->housekeeper)->delete(route('app.invoices.destroy', $invoice))->assertForbidden();
        $this->actingAs($this->housekeeper)->postJson(route('app.cfdi-pdf.preview'), ['xml' => $this->upload()])->assertForbidden();
        $this->actingAs($this->housekeeper)->postJson(route('app.cfdi-pdf.generate'), ['xml' => $this->upload()])->assertForbidden();

        $this->assertModelExists($invoice);
    }

    public function test_owners_and_managers_have_full_access_to_income_and_expenses(): void
    {
        foreach ([$this->owner, $this->manager] as $user) {
            foreach (['income', 'expense', 'converter'] as $tab) {
                $this->actingAs($user->fresh())->get(route('app.invoices.index', ['tab' => $tab]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', true));
            }
        }

        $this->store($this->owner, 'expense')->assertCreated();
        $this->store($this->manager, 'income', $this->otherXml('DDDDDDDD-1111-4222-8333-444444444444'))->assertCreated();
    }

    public function test_a_visitor_who_is_not_signed_in_is_sent_to_the_login(): void
    {
        $invoice = $this->invoiceOf($this->hotelA);

        $this->get(route('app.invoices.index'))->assertRedirect(route('login'));
        $this->post(route('app.invoices.store'), [])->assertRedirect(route('login'));
        $this->get(route('app.invoices.download-xml', $invoice))->assertRedirect(route('login'));
        $this->delete(route('app.invoices.destroy', $invoice))->assertRedirect(route('login'));
    }

    // ----------------------------------------------------------------------------------------------------
    // Lists, filters and totals
    // ----------------------------------------------------------------------------------------------------

    private function list(User $user, array $query = []): TestResponse
    {
        return $this->actingAs($user->fresh())->get(route('app.invoices.index', $query))->assertOk();
    }

    public function test_the_income_list_filters_by_date_in_the_hotel_time_zone(): void
    {
        // 23:30 on 10/12 in Mexico City is already 11/12 in UTC.
        $this->invoiceOf($this->hotelA, attributes: ['folio' => '1', 'issued_at' => CarbonImmutable::parse('2026-12-10 23:30:00', 'America/Mexico_City')->utc()]);
        $this->invoiceOf($this->hotelA, attributes: ['folio' => '2', 'issued_at' => CarbonImmutable::parse('2026-12-11 08:00:00', 'America/Mexico_City')->utc()]);
        $this->invoiceOf($this->hotelA, attributes: ['folio' => '3', 'issued_at' => CarbonImmutable::parse('2026-11-20 12:00:00', 'America/Mexico_City')->utc()]);

        $folios = fn (array $query) => collect($this->list($this->owner, $query)->viewData('page')['props']['invoices'])->pluck('folio')->sort()->values()->all();

        $this->assertSame(['1', '2', '3'], $folios([]));
        $this->assertSame(['1'], $folios(['date_from' => '2026-12-10', 'date_to' => '2026-12-10']));
        $this->assertSame(['1', '2'], $folios(['date_from' => '2026-12-01']));
        $this->assertSame(['3'], $folios(['date_to' => '2026-11-30']));
        $this->assertSame(['2'], $folios(['date_from' => '2026-12-11', 'date_to' => '2026-12-31']));
        $this->assertSame([], $folios(['date_from' => '2027-01-01']));
    }

    public function test_the_income_list_searches_by_client_rfc_folio_uuid_and_serie(): void
    {
        $this->invoiceOf($this->hotelA, attributes: ['receptor_name' => 'Ana Gómez Martínez', 'receptor_rfc' => 'GOMA800101AB2', 'serie' => 'B', 'folio' => '77', 'uuid' => 'ABC12345-0000-4000-8000-000000000001']);
        $this->invoiceOf($this->hotelA, attributes: ['receptor_name' => 'Luis Pérez', 'receptor_rfc' => 'PELL750505XY3', 'serie' => 'C', 'folio' => '88', 'uuid' => 'FFF99999-0000-4000-8000-000000000002']);

        $names = fn (string $search) => collect($this->list($this->owner, ['search' => $search])->viewData('page')['props']['invoices'])->pluck('receptor_name')->all();

        $this->assertSame(['Ana Gómez Martínez'], $names('gómez'));
        $this->assertSame(['Ana Gómez Martínez'], $names('GOMA800101'));
        $this->assertSame(['Luis Pérez'], $names('88'));
        $this->assertSame(['Luis Pérez'], $names('fff99999'));
        $this->assertSame(['Ana Gómez Martínez'], $names('B 77'));
        $this->assertSame(['Luis Pérez'], $names('luis c'));
        $this->assertSame([], $names('nadie'));
        $this->assertCount(2, $names('  '));
    }

    public function test_the_expense_list_searches_by_supplier_not_by_client(): void
    {
        $this->invoiceOf($this->hotelA, CfdiInvoiceType::Expense, ['emisor_name' => 'Blancos del Centro SA', 'emisor_rfc' => 'BCE010101AA1', 'receptor_name' => 'POSADA LOS ARCOS']);
        $this->invoiceOf($this->hotelA, CfdiInvoiceType::Expense, ['emisor_name' => 'Gas Natural SA', 'emisor_rfc' => 'GNA020202BB2', 'receptor_name' => 'POSADA LOS ARCOS']);

        $names = fn (string $search) => collect($this->list($this->accountant, ['tab' => 'expense', 'search' => $search])->viewData('page')['props']['invoices'])->pluck('emisor_name')->all();

        $this->assertSame(['Blancos del Centro SA'], $names('blancos'));
        $this->assertSame(['Gas Natural SA'], $names('GNA020202'));
        $this->assertCount(2, $names('arcos'));
    }

    public function test_each_tab_only_lists_its_own_type_with_the_other_side_as_counterparty(): void
    {
        $this->invoiceOf($this->hotelA, attributes: ['receptor_name' => 'Cliente Uno', 'receptor_rfc' => 'CLI010101AA1']);
        $this->invoiceOf($this->hotelA, CfdiInvoiceType::Expense, ['emisor_name' => 'Proveedor Dos', 'emisor_rfc' => 'PRO020202BB2']);

        $this->list($this->owner, ['tab' => 'income'])->assertInertia(fn (Assert $page) => $page
            ->has('invoices', 1)
            ->where('invoices.0.counterparty_name', 'Cliente Uno')
            ->where('invoices.0.counterparty_rfc', 'CLI010101AA1')
            ->where('invoices.0.type', 'income'));

        $this->list($this->owner, ['tab' => 'expense'])->assertInertia(fn (Assert $page) => $page
            ->has('invoices', 1)
            ->where('invoices.0.counterparty_name', 'Proveedor Dos')
            ->where('invoices.0.counterparty_rfc', 'PRO020202BB2')
            ->where('invoices.0.type_label', 'Egreso'));
    }

    public function test_the_list_gives_the_totals_of_what_the_filters_match(): void
    {
        $this->invoiceOf($this->hotelA, attributes: ['total' => 1160, 'folio' => 'UNO']);
        $this->invoiceOf($this->hotelA, attributes: ['total' => 2320.50, 'folio' => 'DOS']);
        $this->invoiceOf($this->hotelA, CfdiInvoiceType::Expense, ['total' => 99999]);

        $this->list($this->owner)->assertInertia(fn (Assert $page) => $page
            ->where('totals.count', 2)
            ->where('totals.total', 3480.5)
            ->where('totals.mixed_currencies', false)
            ->where('totals.by_currency', [['currency' => 'MXN', 'count' => 2, 'total' => 3480.5]]));

        $this->list($this->owner, ['search' => 'DOS'])->assertInertia(fn (Assert $page) => $page->where('totals.count', 1)->where('totals.total', 2320.5));
        $this->list($this->owner, ['search' => 'nadie'])->assertInertia(fn (Assert $page) => $page->where('totals.count', 0)->where('totals.total', 0)->where('totals.by_currency', []));
    }

    public function test_amounts_in_different_currencies_are_not_added_together(): void
    {
        $this->invoiceOf($this->hotelA, attributes: ['total' => 1000, 'currency' => 'MXN']);
        $this->invoiceOf($this->hotelA, attributes: ['total' => 100, 'currency' => 'USD']);

        $this->list($this->owner)->assertInertia(fn (Assert $page) => $page
            ->where('totals.count', 2)
            ->where('totals.mixed_currencies', true)
            ->where('totals.by_currency', [['currency' => 'MXN', 'count' => 1, 'total' => 1000], ['currency' => 'USD', 'count' => 1, 'total' => 100]]));
    }

    public function test_the_list_is_paginated_newest_first(): void
    {
        foreach (range(1, 17) as $day) {
            $this->invoiceOf($this->hotelA, attributes: ['folio' => (string) $day, 'issued_at' => CarbonImmutable::parse('2026-11-01', 'UTC')->addDays($day)]);
        }

        $first = $this->list($this->owner)->assertInertia(fn (Assert $page) => $page
            ->has('invoices', 15)
            ->where('pagination.total', 17)
            ->where('pagination.last_page', 2)
            ->where('invoices.0.folio', '17'));

        $this->list($this->owner, ['page' => 2])->assertInertia(fn (Assert $page) => $page->has('invoices', 2)->where('invoices.1.folio', '1'));
        $this->assertNotNull($first);
    }

    public function test_the_list_never_reads_or_sends_the_xml(): void
    {
        $this->invoiceOf($this->hotelA, attributes: ['xml_content' => 'CONTENIDO-SECRETO-DEL-XML']);
        $this->invoiceOf($this->hotelA, CfdiInvoiceType::Expense, ['xml_content' => 'CONTENIDO-SECRETO-DEL-XML-2']);

        foreach (['income', 'expense'] as $tab) {
            $response = $this->list($this->owner, ['tab' => $tab]);

            $this->assertStringNotContainsString('CONTENIDO-SECRETO', $response->getContent());
            $this->assertStringNotContainsString('xml_content', $response->getContent());
        }

        // The query itself selects only the metadata columns.
        $queries = [];
        \DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $this->list($this->owner);

        $listing = collect($queries)->filter(fn (string $sql): bool => str_contains($sql, 'from "cfdi_invoices"') && ! str_contains($sql, 'count(*)'));
        $this->assertNotEmpty($listing);
        $listing->each(fn (string $sql) => $this->assertStringNotContainsString('xml_content', $sql));
        $listing->each(fn (string $sql) => $this->assertStringNotContainsString('*', $sql));
    }

    public function test_the_filters_are_validated(): void
    {
        $this->actingAs($this->owner)->getJson(route('app.invoices.index', ['date_from' => 'ayer']))->assertUnprocessable()->assertJsonValidationErrors('date_from');
        $this->actingAs($this->owner)->getJson(route('app.invoices.index', ['date_to' => '31/12/2026']))->assertUnprocessable()->assertJsonValidationErrors('date_to');
        $this->actingAs($this->owner)->getJson(route('app.invoices.index', ['tab' => 'otra']))->assertUnprocessable()->assertJsonValidationErrors('tab');
        $this->actingAs($this->owner)->getJson(route('app.invoices.index', ['search' => str_repeat('a', 101)]))->assertUnprocessable()->assertJsonValidationErrors('search');
    }

    // ----------------------------------------------------------------------------------------------------
    // The PDF of a stored invoice
    // ----------------------------------------------------------------------------------------------------

    public function test_the_pdf_of_a_stored_invoice_is_made_with_the_logo_of_the_hotel(): void
    {
        $invoice = CfdiInvoice::query()->findOrFail($this->store($this->owner)->json('invoice.id'));

        $without = $this->actingAs($this->owner->fresh())->get(route('app.invoices.download-pdf', $invoice))->assertOk()->getContent();

        $path = Storage::disk('public')->putFileAs("hotels/{$this->hotelA->id}", UploadedFile::fake()->image('logo.png', 400, 150), 'logo_1.png');
        $this->hotelA->update(['logo_path' => $path]);

        $with = $this->actingAs($this->owner->fresh())->get(route('app.invoices.download-pdf', $invoice))->assertOk()->getContent();

        $this->assertStringStartsWith('%PDF-', $with);
        // The logo is an image inside the document.
        $this->assertGreaterThan(strlen($without), strlen($with));
    }

    /**
     * Replaces the PDF service by one that also keeps the HTML it is about to print, to see what each invoice carries.
     *
     * @return object{html: list<string>}
     */
    private function recordThePrintedHtml(): object
    {
        $recorder = new class
        {
            /** @var list<string> */
            public array $html = [];
        };

        $this->app->bind(CfdiPdfService::class, fn () => new class($recorder) extends CfdiPdfService
        {
            public function __construct(private object $recorder) {}

            public function render(array $cfdi, Hotel $hotel, bool $includeLogo, ?string $accentColor, ?string $note): string
            {
                $this->recorder->html[] = view('pdf.cfdi-invoice', $this->viewData($cfdi, $hotel, $includeLogo, $accentColor, $note))->render();

                return parent::render($cfdi, $hotel, $includeLogo, $accentColor, $note);
            }
        });

        return $recorder;
    }

    private function giveTheHotelALogo(): void
    {
        $path = Storage::disk('public')->putFileAs("hotels/{$this->hotelA->id}", UploadedFile::fake()->image('logo.png', 400, 150), 'logo_1.png');
        $this->hotelA->update(['logo_path' => $path]);
    }

    public function test_the_pdf_of_an_expense_invoice_never_carries_the_logo_of_the_hotel_but_the_issuer_of_the_xml(): void
    {
        $this->giveTheHotelALogo();
        $recorder = $this->recordThePrintedHtml();

        $supplierXml = str_replace(['Rfc="POS010101AB1"', 'Nombre="POSADA LOS ARCOS SA DE CV"'], ['Rfc="BCE010101AA1"', 'Nombre="BLANCOS DEL CENTRO SA DE CV"'], $this->xml());
        $expense = CfdiInvoice::query()->findOrFail($this->store($this->accountant, 'expense', $supplierXml)->assertCreated()->json('invoice.id'));

        $pdf = $this->actingAs($this->accountant->fresh())->get(route('app.invoices.download-pdf', $expense))->assertOk();

        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertCount(1, $recorder->html);

        $html = $recorder->html[0];
        // No picture of the hotel (the only image left is the SAT QR, an SVG).
        $this->assertStringNotContainsString('data:image/png', $html);
        $this->assertDoesNotMatchRegularExpression('#<img[^>]+alt="Posada Los Arcos"#', $html);
        // The header is the supplier written in the XML, and the hotel is not printed anywhere.
        $this->assertStringContainsString('class="issuer-name">BLANCOS DEL CENTRO SA DE CV</div>', $html);
        $this->assertStringContainsString('BCE010101AA1', $html);
        $this->assertStringNotContainsString('Posada Los Arcos', $html);
        // Neither the name of the hotel nor its legal name appears: the supplier is the issuer.
        $this->assertStringNotContainsString('POSADA LOS ARCOS', $html);
    }

    public function test_the_pdf_of_an_income_invoice_carries_the_logo_of_the_hotel(): void
    {
        $this->giveTheHotelALogo();
        $recorder = $this->recordThePrintedHtml();

        $income = CfdiInvoice::query()->findOrFail($this->store($this->owner, 'income')->assertCreated()->json('invoice.id'));

        $this->actingAs($this->owner->fresh())->get(route('app.invoices.download-pdf', $income))->assertOk();

        $this->assertCount(1, $recorder->html);
        $html = $recorder->html[0];

        $this->assertMatchesRegularExpression('#<img src="data:image/png;base64,[A-Za-z0-9+/=]+" alt="Posada Los Arcos"#', $html);
        // With the logo, the issuer of the XML is still written under it.
        $this->assertStringContainsString('POSADA LOS ARCOS SA DE CV', $html);
        $this->assertStringNotContainsString('class="issuer-name"', $html);
    }

    public function test_an_income_invoice_of_a_hotel_without_a_logo_shows_the_issuer_of_the_xml(): void
    {
        $recorder = $this->recordThePrintedHtml();

        $income = CfdiInvoice::query()->findOrFail($this->store($this->owner, 'income')->assertCreated()->json('invoice.id'));

        $this->actingAs($this->owner->fresh())->get(route('app.invoices.download-pdf', $income))->assertOk();

        $this->assertStringContainsString('class="issuer-name">POSADA LOS ARCOS SA DE CV</div>', $recorder->html[0]);
        $this->assertStringNotContainsString('data:image/png', $recorder->html[0]);
    }

    public function test_the_expense_pdf_has_no_logo_for_any_role_that_can_download_it(): void
    {
        $this->giveTheHotelALogo();
        $recorder = $this->recordThePrintedHtml();
        $expense = CfdiInvoice::query()->findOrFail($this->store($this->owner, 'expense', $this->otherXml('EEEEEEEE-1111-4222-8333-444444444444'))->assertCreated()->json('invoice.id'));

        foreach ([$this->owner, $this->manager, $this->accountant] as $user) {
            $this->actingAs($user->fresh())->get(route('app.invoices.download-pdf', $expense))->assertOk();
        }

        $this->assertCount(3, $recorder->html);
        foreach ($recorder->html as $html) {
            $this->assertStringNotContainsString('data:image/png', $html);
        }
    }

    public function test_an_invoice_with_too_many_concepts_sends_the_person_back_with_a_message_instead_of_failing(): void
    {
        preg_match('#<cfdi:Concepto .*?</cfdi:Concepto>#s', $this->xml(), $concept);
        $invoice = $this->invoiceOf($this->hotelA, attributes: ['xml_content' => str_replace($concept[0], str_repeat($concept[0], 151), $this->xml())]);

        $this->actingAs($this->owner)
            ->get(route('app.invoices.download-pdf', $invoice))
            ->assertRedirect(route('app.invoices.index'))
            ->assertSessionHas('error', fn (string $text): bool => str_contains($text, 'demasiados conceptos'));

        // The XML itself is always available.
        $this->actingAs($this->owner->fresh())->get(route('app.invoices.download-xml', $invoice))->assertOk();
    }

    public function test_an_unreadable_stored_xml_does_not_break_the_pdf_download(): void
    {
        $invoice = $this->invoiceOf($this->hotelA);

        $this->actingAs($this->owner)
            ->get(route('app.invoices.download-pdf', $invoice))
            ->assertRedirect(route('app.invoices.index'))
            ->assertSessionHas('error');
    }
}
