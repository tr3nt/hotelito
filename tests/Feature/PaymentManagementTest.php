<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Payments\RecordPaymentAction;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ReservationSource;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymentManagementTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $ownerA;

    private User $ownerB;

    private Room $roomA;

    private Guest $guestA;

    /** A stay of three nights at $1,000.00, so $3,000.00 in total. */
    private Reservation $reservationA;

    protected function setUp(): void
    {
        parent::setUp();

        // Saturday 28/11/2026, 10:00 in Mexico City (16:00 UTC).
        $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);
        $this->ownerA = User::factory()->for($this->hotelA)->create(['name' => 'María Hernández']);
        $this->ownerB = User::factory()->for($this->hotelB)->create(['name' => 'Carlos Ramírez']);

        $this->roomA = Room::factory()->for($this->hotelA)->create(['name' => '101']);
        $this->guestA = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Ana Sofía', 'last_name' => 'Ramírez Cruz']);
        $this->reservationA = $this->reservationFor($this->hotelA, $this->roomA, $this->guestA, 'RES-0001');
    }

    private function reservationFor(Hotel $hotel, Room $room, Guest $guest, string $code): Reservation
    {
        return Reservation::factory()
            ->for($hotel)
            ->state(['nightly_rate' => 1000])
            ->between('2026-12-01', '2026-12-04')
            ->create(['room_id' => $room->id, 'guest_id' => $guest->id, 'code' => $code]);
    }

    /**
     * Records a movement through the same action the application uses, so paid_amount stays in sync.
     * `$paidAt` is read in Mexico City time, like the user would type it.
     */
    private function pay(
        Reservation $reservation,
        PaymentMethod $method,
        float $amount,
        ?string $paidAt = null,
        PaymentType $type = PaymentType::Payment,
        ?User $as = null,
        ?string $reference = null,
    ): Payment {
        $this->actingAs($as ?? $this->ownerA);

        return app(RecordPaymentAction::class)->handle($reservation, [
            'type' => $type,
            'method' => $method,
            'amount' => $amount,
            'reference' => $reference,
            'paid_at' => $paidAt,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function paymentPayload(array $overrides = []): array
    {
        return [
            'type' => PaymentType::Payment->value,
            'method' => PaymentMethod::Cash->value,
            'amount' => '1000',
            'reference' => null,
            'notes' => null,
            ...$overrides,
        ];
    }

    // Access

    public function test_guests_are_redirected_to_login_from_every_payment_route(): void
    {
        $payment = $this->pay($this->reservationA, PaymentMethod::Cash, 500);
        auth()->logout();

        $this->get(route('app.payments.index'))->assertRedirect(route('login'));
        $this->post(route('app.reservations.payments.store', $this->reservationA), [])->assertRedirect(route('login'));
        $this->delete(route('app.payments.destroy', $payment))->assertRedirect(route('login'));
    }

    // Recording payments

    public function test_recording_a_payment_updates_the_paid_amount_and_the_balance_due(): void
    {
        $this->actingAs($this->ownerA)
            ->from(route('app.reservations.index'))
            ->post(route('app.reservations.payments.store', $this->reservationA), $this->paymentPayload([
                'method' => PaymentMethod::Transfer->value,
                'amount' => '1200.50',
                'reference' => 'SPEI 0045821',
                'notes' => 'Anticipo del 40 %',
            ]))
            ->assertRedirect(route('app.reservations.index'))
            ->assertSessionHas('success', 'Registramos el pago de $1,200.50 MXN de la reserva RES-0001.');

        $this->assertDatabaseHas('payments', [
            'hotel_id' => $this->hotelA->id,
            'reservation_id' => $this->reservationA->id,
            'user_id' => $this->ownerA->id,
            'type' => 'payment',
            'method' => 'transfer',
            'amount' => '1200.50',
            'reference' => 'SPEI 0045821',
            'notes' => 'Anticipo del 40 %',
        ]);

        $reservation = $this->reservationA->fresh();

        $this->assertSame('1200.50', $reservation->paid_amount);
        $this->assertSame(1799.5, $reservation->balance_due);
    }

    public function test_payments_add_up_and_use_the_current_time_by_default(): void
    {
        $this->actingAs($this->ownerA);

        $this->post(route('app.reservations.payments.store', $this->reservationA), $this->paymentPayload(['amount' => '1000']))->assertSessionHasNoErrors();
        $this->post(route('app.reservations.payments.store', $this->reservationA), $this->paymentPayload([
            'method' => PaymentMethod::Card->value,
            'amount' => '500',
        ]))->assertSessionHasNoErrors();

        $reservation = $this->reservationA->fresh();

        $this->assertSame('1500.00', $reservation->paid_amount);
        $this->assertSame(1500.0, $reservation->balance_due);
        $this->assertTrue(Payment::query()->first()->paid_at->equalTo(now()));
    }

    public function test_a_payment_date_is_read_in_the_hotel_time_zone_and_stored_in_utc(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.payments.store', $this->reservationA), $this->paymentPayload(['paid_at' => '2026-11-27 18:30']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payments', ['paid_at' => '2026-11-28 00:30:00']);
    }

    public function test_a_payment_cannot_be_dated_in_the_future(): void
    {
        $this->actingAs($this->ownerA)
            ->postJson(route('app.reservations.payments.store', $this->reservationA), $this->paymentPayload(['paid_at' => '2026-11-28 10:30']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_at' => 'La fecha del pago no puede ser futura.']);

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_hotel_id_user_id_and_paid_amount_sent_in_the_payload_are_ignored(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.payments.store', $this->reservationA), $this->paymentPayload([
                'hotel_id' => $this->hotelB->id,
                'user_id' => $this->ownerB->id,
                'reservation_id' => 999,
                'paid_amount' => 99999,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payments', [
            'hotel_id' => $this->hotelA->id,
            'user_id' => $this->ownerA->id,
            'reservation_id' => $this->reservationA->id,
        ]);
        $this->assertSame('1000.00', $this->reservationA->fresh()->paid_amount);
    }

    // Refunds

    public function test_a_refund_subtracts_from_the_paid_amount(): void
    {
        $this->pay($this->reservationA, PaymentMethod::Cash, 2000);

        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.payments.store', $this->reservationA), $this->paymentPayload([
                'type' => PaymentType::Refund->value,
                'amount' => '750.25',
                'notes' => 'Salió un día antes',
            ]))
            ->assertSessionHas('success', 'Registramos la devolución de $750.25 MXN de la reserva RES-0001.');

        $this->assertDatabaseHas('payments', ['type' => 'refund', 'amount' => '750.25']);

        $reservation = $this->reservationA->fresh();

        $this->assertSame('1249.75', $reservation->paid_amount);
        $this->assertSame(1750.25, $reservation->balance_due);
    }

    public function test_a_refund_of_everything_that_was_paid_leaves_the_paid_amount_at_zero(): void
    {
        $this->pay($this->reservationA, PaymentMethod::Cash, 800);

        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.payments.store', $this->reservationA), $this->paymentPayload([
                'type' => PaymentType::Refund->value,
                'amount' => '800',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('0.00', $this->reservationA->fresh()->paid_amount);
    }

    public function test_a_refund_larger_than_what_was_paid_is_rejected(): void
    {
        $this->pay($this->reservationA, PaymentMethod::Cash, 500);

        $this->actingAs($this->ownerA)
            ->postJson(route('app.reservations.payments.store', $this->reservationA), $this->paymentPayload([
                'type' => PaymentType::Refund->value,
                'amount' => '500.01',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'amount' => 'No puedes devolver más de lo que se ha pagado. Lo pagado hasta ahora es $500.00 MXN.',
            ]);

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('500.00', $this->reservationA->fresh()->paid_amount);
    }

    public function test_a_refund_on_a_reservation_without_payments_is_rejected(): void
    {
        $this->actingAs($this->ownerA)
            ->postJson(route('app.reservations.payments.store', $this->reservationA), $this->paymentPayload([
                'type' => PaymentType::Refund->value,
                'amount' => '100',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        $this->assertDatabaseCount('payments', 0);
    }

    // Validation

    public function test_recording_a_payment_without_data_shows_each_required_message(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.payments.store', $this->reservationA), [])
            ->assertSessionHasErrors([
                'type' => 'Elige si es un pago o una devolución.',
                'method' => 'Elige cómo se pagó.',
                'amount' => 'Escribe el monto.',
            ]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidPaymentInputs(): array
    {
        return [
            'zero amount' => [['amount' => 0], 'amount', 'El monto debe ser mayor a $0.00.'],
            'negative amount' => [['amount' => -50], 'amount', 'El monto debe ser mayor a $0.00.'],
            'amount that is not a number' => [['amount' => 'mil'], 'amount', 'El monto debe ser un número, por ejemplo 500 o 500.50.'],
            'amount with three decimals' => [['amount' => '10.555'], 'amount', 'El monto solo puede tener hasta 2 decimales.'],
            'unknown method' => [['method' => 'bitcoin'], 'method', 'La forma de pago no es válida. Elige una de la lista.'],
            'unknown type' => [['type' => 'regalo'], 'type', 'El tipo de movimiento no es válido. Elige pago o devolución.'],
            'invalid date' => [['paid_at' => 'ayer por la tarde'], 'paid_at', 'La fecha del pago no es válida.'],
            'reference too long' => [['reference' => str_repeat('a', 101)], 'reference', 'La referencia es muy larga, usa máximo 100 caracteres.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidPaymentInputs')]
    public function test_invalid_values_are_rejected_with_a_friendly_message(array $input, string $field, string $message): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.payments.store', $this->reservationA), $this->paymentPayload($input))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('payments', 0);
    }

    // Deleting

    public function test_deleting_a_payment_recalculates_the_paid_amount(): void
    {
        $this->pay($this->reservationA, PaymentMethod::Cash, 1000);
        $mistake = $this->pay($this->reservationA, PaymentMethod::Card, 700);
        $this->assertSame('1700.00', $this->reservationA->fresh()->paid_amount);

        $this->actingAs($this->ownerA)
            ->delete(route('app.payments.destroy', $mistake))
            ->assertSessionHas('success', 'Eliminamos el movimiento de $700.00 MXN de la reserva RES-0001. El saldo se recalculó.');

        $this->assertDatabaseMissing('payments', ['id' => $mistake->id]);

        $reservation = $this->reservationA->fresh();

        $this->assertSame('1000.00', $reservation->paid_amount);
        $this->assertSame(2000.0, $reservation->balance_due);
    }

    public function test_deleting_a_refund_gives_the_money_back_to_the_paid_amount(): void
    {
        $this->pay($this->reservationA, PaymentMethod::Cash, 1000);
        $refund = $this->pay($this->reservationA, PaymentMethod::Cash, 400, type: PaymentType::Refund);
        $this->assertSame('600.00', $this->reservationA->fresh()->paid_amount);

        $this->actingAs($this->ownerA)->delete(route('app.payments.destroy', $refund));

        $this->assertSame('1000.00', $this->reservationA->fresh()->paid_amount);
    }

    public function test_the_paid_amount_never_goes_below_zero(): void
    {
        $payment = $this->pay($this->reservationA, PaymentMethod::Cash, 1000);
        $this->pay($this->reservationA, PaymentMethod::Cash, 900, type: PaymentType::Refund);

        $this->actingAs($this->ownerA)->delete(route('app.payments.destroy', $payment));

        $this->assertSame('0.00', $this->reservationA->fresh()->paid_amount);
    }

    // Deposit when creating a reservation

    public function test_a_deposit_when_creating_a_reservation_is_recorded_as_a_cash_payment(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.store'), [
                'room_id' => $this->roomA->id,
                'guest_id' => $this->guestA->id,
                'check_in_date' => '2026-12-10',
                'check_out_date' => '2026-12-12',
                'adults' => 2,
                'nightly_rate' => '1000',
                'paid_amount' => '700',
                'source' => ReservationSource::Direct->value,
            ])
            ->assertSessionHasNoErrors();

        $reservation = Reservation::query()->where('check_in_date', '2026-12-10')->firstOrFail();

        $this->assertSame('700.00', $reservation->paid_amount);
        $this->assertDatabaseHas('payments', [
            'hotel_id' => $this->hotelA->id,
            'reservation_id' => $reservation->id,
            'user_id' => $this->ownerA->id,
            'type' => 'payment',
            'method' => 'cash',
            'amount' => '700.00',
        ]);
    }

    public function test_the_deposit_uses_the_payment_method_that_was_sent(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.store'), [
                'room_id' => $this->roomA->id,
                'guest_id' => $this->guestA->id,
                'check_in_date' => '2026-12-10',
                'check_out_date' => '2026-12-12',
                'adults' => 2,
                'nightly_rate' => '1000',
                'paid_amount' => '500',
                'payment_method' => PaymentMethod::Transfer->value,
                'source' => ReservationSource::Whatsapp->value,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payments', ['method' => 'transfer', 'amount' => '500.00']);
    }

    public function test_no_payment_is_recorded_when_the_reservation_has_no_deposit(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.store'), [
                'room_id' => $this->roomA->id,
                'guest_id' => $this->guestA->id,
                'check_in_date' => '2026-12-10',
                'check_out_date' => '2026-12-12',
                'adults' => 2,
                'paid_amount' => '0',
                'source' => ReservationSource::Direct->value,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame('0.00', Reservation::query()->where('check_in_date', '2026-12-10')->firstOrFail()->paid_amount);
    }

    public function test_an_unknown_deposit_method_is_rejected(): void
    {
        $this->actingAs($this->ownerA)
            ->post(route('app.reservations.store'), [
                'room_id' => $this->roomA->id,
                'guest_id' => $this->guestA->id,
                'check_in_date' => '2026-12-10',
                'check_out_date' => '2026-12-12',
                'adults' => 2,
                'paid_amount' => '500',
                'payment_method' => 'bitcoin',
                'source' => ReservationSource::Direct->value,
            ])
            ->assertSessionHasErrors(['payment_method' => 'La forma de pago del anticipo no es válida. Elige una de la lista.']);
    }

    public function test_editing_a_reservation_cannot_change_what_was_paid(): void
    {
        $this->pay($this->reservationA, PaymentMethod::Cash, 1000);

        $this->actingAs($this->ownerA)
            ->put(route('app.reservations.update', $this->reservationA), [
                'room_id' => $this->roomA->id,
                'guest_id' => $this->guestA->id,
                'check_in_date' => '2026-12-01',
                'check_out_date' => '2026-12-04',
                'adults' => 2,
                'paid_amount' => '3000',
                'payment_method' => PaymentMethod::Card->value,
                'source' => ReservationSource::Direct->value,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('1000.00', $this->reservationA->fresh()->paid_amount);
        $this->assertDatabaseCount('payments', 1);
    }

    // Cash register cut

    public function test_the_cash_register_shows_todays_movements_by_default(): void
    {
        $this->pay($this->reservationA, PaymentMethod::Cash, 1000, '2026-11-28 09:00', reference: null);
        $this->pay($this->reservationA, PaymentMethod::Card, 500, '2026-11-27 12:00');

        $this->actingAs($this->ownerA)
            ->get(route('app.payments.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Payments/Index')
                ->where('today', '2026-11-28')
                ->where('filters.date_from', '2026-11-28')
                ->where('filters.date_to', '2026-11-28')
                ->has('payments', 1)
                ->where('payments.0.amount', 1000)
                ->where('payments.0.method_label', 'Efectivo')
                ->where('payments.0.type_label', 'Pago / Anticipo')
                ->where('payments.0.user.name', 'María Hernández')
                ->where('payments.0.reservation.code', 'RES-0001')
                ->where('payments.0.reservation.guest_name', 'Ana Sofía Ramírez Cruz')
                ->has('methods', 4)
                ->has('types', 2));
    }

    public function test_the_cut_adds_up_net_totals_and_the_breakdown_by_method(): void
    {
        $second = $this->reservationFor($this->hotelA, $this->roomA, $this->guestA, 'RES-0002');
        $second->update(['check_in_date' => '2027-01-10', 'check_out_date' => '2027-01-13']);

        $this->pay($this->reservationA, PaymentMethod::Cash, 1000, '2026-11-28 08:00');
        $this->pay($this->reservationA, PaymentMethod::Cash, 300, '2026-11-28 09:00', PaymentType::Refund);
        $this->pay($this->reservationA, PaymentMethod::Card, 800, '2026-11-28 10:00');
        $this->pay($second, PaymentMethod::Transfer, 1500, '2026-11-28 07:30');
        $this->pay($second, PaymentMethod::Other, 200, '2026-11-28 07:45');
        // Outside the period.
        $this->pay($second, PaymentMethod::Cash, 999, '2026-11-27 12:00');
        $this->pay($second, PaymentMethod::Card, 888, '2026-11-29 12:00');

        $this->actingAs($this->ownerA)
            ->get(route('app.payments.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.collected', 3500)
                ->where('summary.refunded', 300)
                ->where('summary.net', 3200)
                ->where('summary.by_method.cash', 700)
                ->where('summary.by_method.card', 800)
                ->where('summary.by_method.transfer', 1500)
                ->where('summary.by_method.other', 200)
                ->has('payments', 5)
                ->where('pagination.total', 5));
    }

    public function test_the_cut_can_be_filtered_by_a_range_of_dates(): void
    {
        $this->pay($this->reservationA, PaymentMethod::Cash, 1000, '2026-11-26 12:00');
        $this->pay($this->reservationA, PaymentMethod::Card, 500, '2026-11-27 12:00');
        $this->pay($this->reservationA, PaymentMethod::Cash, 200, '2026-11-28 08:00');

        $this->actingAs($this->ownerA);

        $this->get(route('app.payments.index', ['date_from' => '2026-11-27', 'date_to' => '2026-11-27']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.net', 500)
                ->where('summary.by_method.card', 500)
                ->where('summary.by_method.cash', 0)
                ->has('payments', 1));

        $this->get(route('app.payments.index', ['date_from' => '2026-11-26', 'date_to' => '2026-11-28']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.net', 1700)
                ->where('summary.by_method.cash', 1200)
                ->has('payments', 3));

        $this->get(route('app.payments.index', ['date_from' => '2026-11-27']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.date_to', '2026-11-27')
                ->where('summary.net', 500));
    }

    public function test_the_days_of_the_cut_follow_the_hotel_time_zone(): void
    {
        $this->actingAs($this->ownerA);
        $record = fn (string $utc) => app(RecordPaymentAction::class)->handle($this->reservationA, [
            'type' => PaymentType::Payment,
            'method' => PaymentMethod::Cash,
            'amount' => 100,
            'paid_at' => CarbonImmutable::parse($utc, 'UTC'),
        ]);

        // 27/11 23:59 in Mexico City, 28/11 00:00, 28/11 23:59 and 29/11 00:00.
        $record('2026-11-28 05:59:59');
        $record('2026-11-28 06:00:00');
        $record('2026-11-29 05:59:59');
        $record('2026-11-29 06:00:00');

        $this->get(route('app.payments.index', ['date_from' => '2026-11-28', 'date_to' => '2026-11-28']))
            ->assertInertia(fn (Assert $page) => $page->where('summary.net', 200)->has('payments', 2));
        $this->get(route('app.payments.index', ['date_from' => '2026-11-27', 'date_to' => '2026-11-27']))
            ->assertInertia(fn (Assert $page) => $page->where('summary.net', 100));
    }

    public function test_invalid_dates_fall_back_to_today_and_a_reversed_range_is_fixed(): void
    {
        $this->pay($this->reservationA, PaymentMethod::Cash, 100, '2026-11-28 08:00');
        $this->pay($this->reservationA, PaymentMethod::Cash, 200, '2026-11-27 08:00');

        $this->actingAs($this->ownerA);

        $this->get(route('app.payments.index', ['date_from' => 'ayer', 'date_to' => '2026-13-45']))
            ->assertInertia(fn (Assert $page) => $page->where('filters.date_from', '2026-11-28')->where('summary.net', 100));

        $this->get(route('app.payments.index', ['date_from' => '2026-11-28', 'date_to' => '2026-11-27']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.date_from', '2026-11-27')
                ->where('filters.date_to', '2026-11-28')
                ->where('summary.net', 300));
    }

    public function test_the_movements_can_be_filtered_by_method_type_and_search_without_changing_the_cut(): void
    {
        $other = Guest::factory()->for($this->hotelA)->create(['first_name' => 'Jorge', 'last_name' => 'Treviño']);
        $second = $this->reservationFor($this->hotelA, $this->roomA, $other, 'RES-0002');
        $second->update(['check_in_date' => '2027-01-10', 'check_out_date' => '2027-01-13']);

        $this->pay($this->reservationA, PaymentMethod::Cash, 1000, '2026-11-28 08:00');
        $this->pay($this->reservationA, PaymentMethod::Cash, 100, '2026-11-28 09:00', PaymentType::Refund);
        $this->pay($second, PaymentMethod::Transfer, 500, '2026-11-28 10:00', reference: 'SPEI 7782109');

        $this->actingAs($this->ownerA);

        $this->get(route('app.payments.index', ['method' => 'transfer']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('payments', 1)
                ->where('filters.method', 'transfer')
                ->where('summary.net', 1400));

        $this->get(route('app.payments.index', ['type' => 'refund']))
            ->assertInertia(fn (Assert $page) => $page->has('payments', 1)->where('payments.0.type', 'refund'));

        $this->get(route('app.payments.index', ['search' => 'RES-0002']))
            ->assertInertia(fn (Assert $page) => $page->has('payments', 1)->where('payments.0.reservation.code', 'RES-0002'));

        $this->get(route('app.payments.index', ['search' => 'treviño']))
            ->assertInertia(fn (Assert $page) => $page->has('payments', 1)->where('payments.0.reservation.guest_name', 'Jorge Treviño'));

        $this->get(route('app.payments.index', ['search' => '7782109']))
            ->assertInertia(fn (Assert $page) => $page->has('payments', 1));

        $this->get(route('app.payments.index', ['method' => 'cash', 'type' => 'refund', 'search' => 'Ramírez']))
            ->assertInertia(fn (Assert $page) => $page->has('payments', 1));

        $this->get(route('app.payments.index', ['method' => 'card']))
            ->assertInertia(fn (Assert $page) => $page->has('payments', 0)->where('summary.net', 1400));
    }

    public function test_the_movements_are_paginated_newest_first(): void
    {
        for ($minute = 0; $minute < 17; $minute++) {
            $this->pay($this->reservationA, PaymentMethod::Cash, 10, sprintf('2026-11-28 08:%02d', $minute));
        }

        $this->actingAs($this->ownerA)
            ->get(route('app.payments.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('payments', 15)
                ->where('pagination.total', 17)
                ->where('pagination.last_page', 2)
                ->where('summary.net', 170));
    }

    public function test_the_reservation_list_includes_the_payment_history_of_each_reservation(): void
    {
        $this->pay($this->reservationA, PaymentMethod::Cash, 1000, '2026-11-27 12:00', reference: null);
        $this->pay($this->reservationA, PaymentMethod::Card, 500, '2026-11-28 09:00', reference: '****4821');

        $this->actingAs($this->ownerA)
            ->get(route('app.reservations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('reservations.0.payments', 2)
                ->where('reservations.0.payments.0.method', 'card')
                ->where('reservations.0.payments.0.reference', '****4821')
                ->where('reservations.0.payments.0.user.name', 'María Hernández')
                ->where('reservations.0.paid_amount', 1500)
                ->where('reservations.0.balance_due', 1500)
                ->has('paymentMethods', 4)
                ->has('paymentTypes', 2));
    }

    // Dashboard

    public function test_the_dashboard_shows_the_net_income_of_today(): void
    {
        $this->pay($this->reservationA, PaymentMethod::Cash, 1000, '2026-11-28 08:00');
        $this->pay($this->reservationA, PaymentMethod::Card, 500, '2026-11-28 09:00');
        $this->pay($this->reservationA, PaymentMethod::Cash, 200, '2026-11-28 09:30', PaymentType::Refund);
        $this->pay($this->reservationA, PaymentMethod::Cash, 700, '2026-11-27 09:30');

        $this->actingAs($this->ownerA)
            ->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.collected_today', 1500)
                ->where('stats.refunded_today', 200)
                ->where('stats.income_today', 1300));
    }

    // Tenant isolation

    public function test_a_hotel_does_not_see_the_payments_or_the_totals_of_another_hotel(): void
    {
        $this->pay($this->reservationA, PaymentMethod::Cash, 1000, '2026-11-28 08:00');
        $this->pay($this->reservationA, PaymentMethod::Card, 500, '2026-11-28 09:00');

        $this->actingAs($this->ownerB)
            ->get(route('app.payments.index', ['date_from' => '2026-11-01', 'date_to' => '2026-11-30']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('payments', 0)
                ->where('pagination.total', 0)
                ->where('summary.collected', 0)
                ->where('summary.net', 0)
                ->where('summary.by_method.cash', 0));

        $this->get(route('app.payments.index', ['search' => 'RES-0001']))
            ->assertInertia(fn (Assert $page) => $page->has('payments', 0));
        $this->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('stats.income_today', 0));
        $this->get(route('app.reservations.index'))
            ->assertInertia(fn (Assert $page) => $page->has('reservations', 0));
    }

    public function test_a_hotel_gets_404_when_it_tries_to_record_a_payment_on_a_reservation_of_another_hotel(): void
    {
        $this->actingAs($this->ownerB)
            ->post(route('app.reservations.payments.store', $this->reservationA), $this->paymentPayload())
            ->assertNotFound();

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame('0.00', $this->reservationA->fresh()->paid_amount);
    }

    public function test_a_hotel_gets_404_when_it_tries_to_delete_a_payment_of_another_hotel(): void
    {
        $payment = $this->pay($this->reservationA, PaymentMethod::Cash, 1000);

        $this->actingAs($this->ownerB)
            ->delete(route('app.payments.destroy', $payment))
            ->assertNotFound();

        $this->assertDatabaseHas('payments', ['id' => $payment->id]);
        $this->assertSame('1000.00', $this->reservationA->fresh()->paid_amount);
    }

    public function test_each_hotel_keeps_its_own_cut_when_both_record_payments_on_the_same_day(): void
    {
        $roomB = Room::factory()->for($this->hotelB)->create(['name' => '101']);
        $guestB = Guest::factory()->for($this->hotelB)->create();
        $reservationB = $this->reservationFor($this->hotelB, $roomB, $guestB, 'RES-0001');

        $this->pay($this->reservationA, PaymentMethod::Cash, 1000, '2026-11-28 08:00');
        $this->pay($reservationB, PaymentMethod::Card, 250, '2026-11-28 08:00', as: $this->ownerB);

        $this->actingAs($this->ownerA)
            ->get(route('app.payments.index'))
            ->assertInertia(fn (Assert $page) => $page->where('summary.net', 1000)->where('summary.by_method.card', 0)->has('payments', 1));

        $this->actingAs($this->ownerB)
            ->get(route('app.payments.index'))
            ->assertInertia(fn (Assert $page) => $page->where('summary.net', 250)->where('summary.by_method.cash', 0)->has('payments', 1));
    }

    // Model and enums

    public function test_the_payment_factory_keeps_the_reservation_and_the_user_in_the_same_hotel(): void
    {
        $payment = Payment::factory()->for($this->hotelA)->create();

        $this->assertSame($this->hotelA->id, $payment->hotel_id);
        $this->assertSame($this->hotelA->id, Reservation::query()->withoutGlobalScopes()->findOrFail($payment->reservation_id)->hotel_id);
        $this->assertSame($this->hotelA->id, User::query()->findOrFail($payment->user_id)->hotel_id);
    }

    public function test_payment_enums_expose_label_icon_color_and_options(): void
    {
        $this->assertSame(
            [
                ['value' => 'cash', 'label' => 'Efectivo', 'icon' => 'mdi-cash', 'color' => 'success'],
                ['value' => 'card', 'label' => 'Tarjeta', 'icon' => 'mdi-credit-card-outline', 'color' => 'info'],
                ['value' => 'transfer', 'label' => 'Transferencia (SPEI)', 'icon' => 'mdi-bank-transfer', 'color' => 'secondary'],
                ['value' => 'other', 'label' => 'Otro', 'icon' => 'mdi-dots-horizontal-circle-outline', 'color' => 'grey'],
            ],
            PaymentMethod::options(),
        );
        $this->assertSame(
            [
                ['value' => 'payment', 'label' => 'Pago / Anticipo', 'color' => 'success'],
                ['value' => 'refund', 'label' => 'Devolución', 'color' => 'error'],
            ],
            PaymentType::options(),
        );
    }
}
