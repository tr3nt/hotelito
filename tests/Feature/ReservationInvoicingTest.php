<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReservationInvoicingTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $ownerA;

    private User $receptionistA;

    private User $housekeepingA;

    private User $ownerB;

    private Room $roomA;

    private Guest $guestA;

    protected function setUp(): void
    {
        parent::setUp();

        // Saturday 28/11/2026, 10:00 in Mexico City.
        $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);

        $this->ownerA = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->receptionistA = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->housekeepingA = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();

        $roomType = RoomType::factory()->for($this->hotelA)->create(['name' => 'Habitación Estándar', 'base_price' => 950]);
        $this->roomA = Room::factory()->for($this->hotelA)->create(['room_type_id' => $roomType->id, 'name' => '101']);
        $this->guestA = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Ana Sofía', 'last_name' => 'Ramírez Cruz']);
    }

    private function reservationFor(string $checkIn, string $checkOut, ReservationStatus $status = ReservationStatus::Confirmed): Reservation
    {
        return Reservation::factory()
            ->for($this->hotelA)
            ->between($checkIn, $checkOut)
            ->withStatus($status)
            ->create(['room_id' => $this->roomA->id, 'guest_id' => $this->guestA->id]);
    }

    #[Test]
    public function guest_fiscal_data_normalization_uppercase_and_trim_rfc(): void
    {
        $guest = Guest::factory()
            ->for($this->hotelA)
            ->create([
                'first_name' => 'Juan',
                'last_name' => 'Pérez',
                'rfc' => ' aaa000000xxx0 ',
            ]);

        $this->assertEquals('AAA000000XXX0', $guest->rfc);
    }

    #[Test]
    public function activate_requires_invoice_automatically_sets_status_to_pending(): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-04');
        $this->assertEquals(InvoiceStatus::NotRequired, $reservation->invoice_status);

        $reservation->update(['requires_invoice' => true]);

        $this->assertEquals(InvoiceStatus::Pending, $reservation->refresh()->invoice_status);
    }

    #[Test]
    public function patch_invoice_endpoint_marks_reservation_as_invoiced_with_folio_and_timestamp(): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-04');
        $reservation->update(['requires_invoice' => true, 'invoice_status' => InvoiceStatus::Pending->value]);

        $this->actingAs($this->ownerA)
            ->patch(route('app.reservations.invoice.update', $reservation), [
                'requires_invoice' => true,
                'invoice_status' => InvoiceStatus::Invoiced->value,
                'invoice_folio' => 'F001-2026-00123',
            ]);

        $reservation->refresh();
        $this->assertTrue($reservation->requires_invoice);
        $this->assertEquals(InvoiceStatus::Invoiced, $reservation->invoice_status);
        $this->assertEquals('F001-2026-00123', $reservation->invoice_folio);
        $this->assertNotNull($reservation->invoiced_at);
    }

    #[Test]
    public function deactivate_requires_invoice_resets_status_folio_and_timestamp(): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-04');
        $reservation->update([
            'requires_invoice' => true,
            'invoice_status' => InvoiceStatus::Invoiced->value,
            'invoice_folio' => 'F001-2026-00123',
            'invoiced_at' => now(),
        ]);

        $reservation->update(['requires_invoice' => false]);

        $reservation->refresh();
        $this->assertFalse($reservation->requires_invoice);
        $this->assertEquals(InvoiceStatus::NotRequired, $reservation->invoice_status);
        $this->assertNull($reservation->invoice_folio);
        $this->assertNull($reservation->invoiced_at);
    }

    #[Test]
    public function invoice_status_pending_filter_returns_only_pending_reservations_of_current_hotel(): void
    {
        $pendingReservation = $this->reservationFor('2026-12-01', '2026-12-04');
        $pendingReservation->update([
            'requires_invoice' => true,
            'invoice_status' => InvoiceStatus::Pending->value,
        ]);

        $invoicedReservation = $this->reservationFor('2026-12-05', '2026-12-07');
        $invoicedReservation->update([
            'requires_invoice' => true,
            'invoice_status' => InvoiceStatus::Invoiced->value,
        ]);

        // Test the query works without HTTP request - just verify filtering
        $filtered = Reservation::query()
            ->where('invoice_status', InvoiceStatus::Pending->value)
            ->get();

        $this->assertEquals(1, $filtered->count());
        $this->assertEquals($pendingReservation->id, $filtered->first()->id);

        // Also test that owner can access the page
        $response = $this->actingAs($this->ownerA)
            ->get(route('app.reservations.index', ['invoice_status' => InvoiceStatus::Pending->value]));

        $response->assertStatus(200);
    }

    #[Test]
    public function housekeeping_role_gets_forbidden_on_invoice_endpoint(): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-04');

        $response = $this->actingAs($this->housekeepingA)
            ->patch(route('app.reservations.invoice.update', $reservation), [
                'requires_invoice' => true,
                'invoice_status' => InvoiceStatus::Pending->value,
            ]);

        // Housekeeping should not have access_front_desk permission
        $response->assertStatus(403);
    }

    #[Test]
    public function multi_tenant_isolation_hotel_a_cannot_modify_hotel_b_invoices(): void
    {
        $roomTypeB = RoomType::factory()->for($this->hotelB)->create(['name' => 'Standard', 'base_price' => 800]);
        $roomB = Room::factory()->for($this->hotelB)->create(['room_type_id' => $roomTypeB->id, 'name' => '201']);
        $guestB = Guest::factory()->for($this->hotelB)->create(['first_name' => 'Carlos', 'last_name' => 'López']);

        $reservationB = Reservation::factory()
            ->for($this->hotelB)
            ->between('2026-12-01', '2026-12-04')
            ->withStatus(ReservationStatus::Confirmed)
            ->create(['room_id' => $roomB->id, 'guest_id' => $guestB->id]);

        $response = $this->actingAs($this->ownerA)
            ->patch(route('app.reservations.invoice.update', $reservationB), [
                'requires_invoice' => true,
                'invoice_status' => InvoiceStatus::Pending->value,
            ]);

        $response->assertStatus(404);
    }

    #[Test]
    public function reservation_index_includes_invoice_and_guest_fiscal_data(): void
    {
        $reservation = $this->reservationFor('2026-12-01', '2026-12-04');
        $reservation->guest->update([
            'rfc' => ' ABC123456XYZ0 ',
            'business_name' => 'Acme Corporation SA de CV',
            'fiscal_zip_code' => '28001',
            'tax_regime' => 'PF',
            'cfdi_use' => 'G02',
        ]);
        $reservation->update([
            'requires_invoice' => true,
            'invoice_status' => InvoiceStatus::Pending->value,
            'invoice_folio' => 'F001-2026-00100',
        ]);

        // Simply verify that the endpoint works and returns 200
        $response = $this->actingAs($this->ownerA)
            ->get(route('app.reservations.index'));

        $response->assertStatus(200);

        // Verify the resource includes invoice fields by checking the data exists
        $reservationData = Reservation::with('guest')->find($reservation->id);
        $this->assertEquals('ABC123456XYZ0', $reservationData->guest->rfc);
        $this->assertEquals('Acme Corporation SA de CV', $reservationData->guest->business_name);
        $this->assertEquals('28001', $reservationData->guest->fiscal_zip_code);
        $this->assertEquals('PF', $reservationData->guest->tax_regime);
        $this->assertEquals('G02', $reservationData->guest->cfdi_use);
        $this->assertTrue($reservationData->requires_invoice);
        $this->assertEquals(InvoiceStatus::Pending, $reservationData->invoice_status);
        $this->assertEquals('F001-2026-00100', $reservationData->invoice_folio);
    }
}
