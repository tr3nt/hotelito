<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PayFrequency;
use App\Enums\PaymentMethod;
use App\Enums\StaffPaymentType;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\Hotel;
use App\Models\StaffPayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotelA;

    private Hotel $hotelB;

    private User $owner;

    private User $manager;

    private User $receptionist;

    private User $ownerB;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        // Saturday 28/11/2026, 10:00 in Mexico City.
        $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia']);

        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create(['name' => 'María Hernández']);
        $this->manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create(['name' => 'Luisa Soto']);
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create(['name' => 'Diego Ríos']);
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();

        $this->employee = Employee::factory()->for($this->hotelA)->create([
            'full_name' => 'Rosa Martínez',
            'position' => 'Recamarera',
            'pay_frequency' => PayFrequency::Weekly,
            'base_pay' => 1400,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function employeePayload(array $overrides = []): array
    {
        return [
            'full_name' => 'Pedro Salazar',
            'position' => 'Mantenimiento',
            'phone' => '488 204 5566',
            'pay_frequency' => PayFrequency::Biweekly->value,
            'base_pay' => '3600.50',
            'hired_at' => '2025-06-01',
            'notes' => 'Disponible para urgencias.',
            'user_id' => null,
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function paymentPayload(array $overrides = []): array
    {
        return [
            'type' => StaffPaymentType::Salary->value,
            'method' => PaymentMethod::Cash->value,
            'amount' => '1400',
            'paid_at' => '2026-11-27',
            'period_label' => 'Semana 47',
            'notes' => null,
            ...$overrides,
        ];
    }

    private function staffPayment(StaffPaymentType $type, float $amount, string $paidAt, ?Employee $employee = null, ?Hotel $hotel = null): StaffPayment
    {
        $hotel ??= $this->hotelA;

        return StaffPayment::factory()->for($hotel)->ofType($type)->create([
            'employee_id' => ($employee ?? $this->employee)->id,
            'amount' => $amount,
            'paid_at' => $paidAt,
        ]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function rolesWithStaffAccess(): array
    {
        return ['owner' => ['owner'], 'manager' => ['manager']];
    }

    private function userWithRole(string $role): User
    {
        return $role === 'owner' ? $this->owner : $this->manager;
    }

    // Owner and manager

    #[DataProvider('rolesWithStaffAccess')]
    public function test_owners_and_managers_create_edit_and_deactivate_employees(string $role): void
    {
        $this->actingAs($this->userWithRole($role))
            ->from(route('app.staff.index'))
            ->post(route('app.staff.store'), $this->employeePayload(['hotel_id' => $this->hotelB->id, 'is_active' => false]))
            ->assertRedirect(route('app.staff.index'))
            ->assertSessionHas('success', 'Listo, agregamos a «Pedro Salazar» al personal.');

        $created = Employee::query()->where('full_name', 'Pedro Salazar')->firstOrFail();

        $this->assertSame($this->hotelA->id, $created->hotel_id);
        $this->assertTrue($created->is_active);
        $this->assertSame(PayFrequency::Biweekly, $created->pay_frequency);
        $this->assertSame('3600.50', $created->base_pay);
        $this->assertSame('2025-06-01', $created->hired_at->toDateString());

        $this->put(route('app.staff.update', $created), $this->employeePayload([
            'position' => 'Jardinería',
            'base_pay' => '4000',
            'pay_frequency' => PayFrequency::Monthly->value,
        ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Guardamos los cambios de «Pedro Salazar».');

        $this->assertDatabaseHas('employees', ['id' => $created->id, 'position' => 'Jardinería', 'base_pay' => '4000.00', 'pay_frequency' => 'monthly']);

        $this->patch(route('app.staff.toggle-active', $created))
            ->assertSessionHas('success', '«Pedro Salazar» quedó inactivo. Su historial de pagos se conserva.');
        $this->assertFalse($created->fresh()->is_active);

        $this->patch(route('app.staff.toggle-active', $created))
            ->assertSessionHas('success', '«Pedro Salazar» volvió a quedar activo en el personal.');
        $this->assertTrue($created->fresh()->is_active);
    }

    #[DataProvider('rolesWithStaffAccess')]
    public function test_owners_and_managers_record_and_delete_payments(string $role): void
    {
        $user = $this->userWithRole($role);

        $this->actingAs($user)
            ->from(route('app.staff.index'))
            ->post(route('app.staff.payments.store', $this->employee), $this->paymentPayload([
                'hotel_id' => $this->hotelB->id,
                'user_id' => $this->ownerB->id,
                'employee_id' => 999,
            ]))
            ->assertRedirect(route('app.staff.index'))
            ->assertSessionHas('success', 'Registramos sueldo de $1,400.00 MXN para «Rosa Martínez».');

        $payment = StaffPayment::query()->firstOrFail();

        $this->assertSame($this->hotelA->id, $payment->hotel_id);
        $this->assertSame($user->id, $payment->user_id);
        $this->assertSame($this->employee->id, $payment->employee_id);
        $this->assertSame(StaffPaymentType::Salary, $payment->type);
        $this->assertSame(PaymentMethod::Cash, $payment->method);
        $this->assertSame('1400.00', $payment->amount);
        $this->assertSame('2026-11-27', $payment->paid_at->toDateString());
        $this->assertSame('Semana 47', $payment->period_label);

        $this->delete(route('app.staff.payments.destroy', $payment))
            ->assertSessionHas('success', 'Eliminamos el pago de $1,400.00 MXN de «Rosa Martínez».');

        $this->assertDatabaseMissing('staff_payments', ['id' => $payment->id]);
    }

    public function test_a_payment_without_a_date_is_dated_today_in_the_hotel_time_zone(): void
    {
        // 03:00 UTC on the 29th is still the 28th at night in Mexico City.
        $this->travelTo(CarbonImmutable::parse('2026-11-29 03:00:00', 'UTC'));

        $this->actingAs($this->owner)
            ->post(route('app.staff.payments.store', $this->employee), $this->paymentPayload(['paid_at' => null]))
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-11-28', StaffPayment::query()->firstOrFail()->paid_at->toDateString());
    }

    public function test_every_type_and_method_can_be_recorded(): void
    {
        $this->actingAs($this->owner);

        foreach (StaffPaymentType::cases() as $type) {
            foreach (PaymentMethod::cases() as $method) {
                $this->post(route('app.staff.payments.store', $this->employee), $this->paymentPayload([
                    'type' => $type->value,
                    'method' => $method->value,
                    'amount' => '100',
                ]))->assertSessionHasNoErrors();
            }
        }

        $this->assertDatabaseCount('staff_payments', 16);
    }

    public function test_an_inactive_employee_keeps_their_history_and_can_still_be_paid(): void
    {
        $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-11-20');

        $this->actingAs($this->owner)->patch(route('app.staff.toggle-active', $this->employee));
        $this->assertFalse($this->employee->fresh()->is_active);

        $this->post(route('app.staff.payments.store', $this->employee), $this->paymentPayload(['type' => 'bonus', 'amount' => '200']))
            ->assertSessionHasNoErrors();

        $this->get(route('app.staff.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('employees.0.is_active', false)
                ->has('payments', 2)
                ->where('summary.total', 1600));
    }

    // Employee with a login

    public function test_an_employee_can_be_linked_to_a_user_of_the_same_hotel(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.staff.store'), $this->employeePayload(['full_name' => 'Diego Ríos', 'position' => 'Recepción', 'user_id' => $this->receptionist->id]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', ['full_name' => 'Diego Ríos', 'user_id' => $this->receptionist->id]);

        $this->get(route('app.staff.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('employees.0.user_name', 'Diego Ríos')
                ->has('linkableUsers', 3));
    }

    public function test_an_employee_cannot_be_linked_to_a_user_of_another_hotel(): void
    {
        $this->actingAs($this->owner)
            ->postJson(route('app.staff.store'), $this->employeePayload(['user_id' => $this->ownerB->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id' => 'La cuenta elegida no pertenece a tu hotel. Elige una de la lista.']);

        $this->assertDatabaseCount('employees', 1);
    }

    public function test_a_user_cannot_be_linked_to_two_employees_but_an_employee_keeps_their_own_link(): void
    {
        $linked = Employee::factory()->for($this->hotelA)->create(['user_id' => $this->receptionist->id]);

        $this->actingAs($this->owner)
            ->postJson(route('app.staff.store'), $this->employeePayload(['user_id' => $this->receptionist->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id' => 'Esa cuenta ya está vinculada a otro empleado.']);

        $this->put(route('app.staff.update', $linked), $this->employeePayload(['user_id' => $this->receptionist->id]))
            ->assertSessionHasNoErrors();
    }

    // Receptionist

    public function test_a_receptionist_gets_403_on_every_staff_route(): void
    {
        $payment = $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-11-20');

        $this->actingAs($this->receptionist);

        $this->get(route('app.staff.index'))->assertForbidden();
        $this->post(route('app.staff.store'), $this->employeePayload())->assertForbidden();
        $this->put(route('app.staff.update', $this->employee), $this->employeePayload())->assertForbidden();
        $this->patch(route('app.staff.toggle-active', $this->employee))->assertForbidden();
        $this->post(route('app.staff.payments.store', $this->employee), $this->paymentPayload())->assertForbidden();
        $this->delete(route('app.staff.payments.destroy', $payment))->assertForbidden();

        $this->assertDatabaseCount('employees', 1);
        $this->assertDatabaseCount('staff_payments', 1);
        $this->assertTrue($this->employee->fresh()->is_active);
    }

    public function test_the_staff_permission_is_shared_for_every_role(): void
    {
        foreach ([[$this->owner, true], [$this->manager, true], [$this->receptionist, false]] as [$user, $expected]) {
            $this->actingAs($user)
                ->get(route('app.dashboard'))
                ->assertInertia(fn (Assert $page) => $page->where('auth.can.manage_staff', $expected));
        }
    }

    public function test_guests_are_redirected_to_login_from_the_staff_routes(): void
    {
        $this->get(route('app.staff.index'))->assertRedirect(route('login'));
        $this->post(route('app.staff.store'), [])->assertRedirect(route('login'));
        $this->post(route('app.staff.payments.store', $this->employee), [])->assertRedirect(route('login'));
    }

    // Validation

    public function test_registering_an_employee_without_data_shows_each_required_message(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.staff.store'), [])
            ->assertSessionHasErrors([
                'full_name' => 'Escribe el nombre completo del empleado.',
                'position' => 'Escribe el puesto, por ejemplo «Recamarera».',
                'pay_frequency' => 'Elige cada cuándo se le paga.',
                'base_pay' => 'Escribe el sueldo base. Si no tiene sueldo fijo, escribe 0.',
            ]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidEmployeeInputs(): array
    {
        return [
            'negative base pay' => [['base_pay' => -1], 'base_pay', 'El sueldo base no puede ser negativo.'],
            'base pay with three decimals' => [['base_pay' => '10.555'], 'base_pay', 'El sueldo base solo puede tener hasta 2 decimales.'],
            'base pay that is not a number' => [['base_pay' => 'mucho'], 'base_pay', 'El sueldo base debe ser un número, por ejemplo 1500 o 1500.50.'],
            'phone with letters' => [['phone' => '55-ABCD'], 'phone', 'El teléfono solo puede llevar números, espacios y los signos + - ( ).'],
            'unknown frequency' => [['pay_frequency' => 'anual'], 'pay_frequency', 'La frecuencia de pago no es válida. Elige una de la lista.'],
            'malformed hire date' => [['hired_at' => '01/06/2025'], 'hired_at', 'La fecha de ingreso no es válida.'],
            'position too long' => [['position' => str_repeat('a', 101)], 'position', 'El puesto es muy largo, usa máximo 100 caracteres.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidEmployeeInputs')]
    public function test_invalid_employee_values_are_rejected_with_a_friendly_message(array $input, string $field, string $message): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.staff.store'), $this->employeePayload($input))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('employees', 1);
    }

    public function test_a_base_pay_of_zero_is_valid_for_staff_paid_only_with_tips(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.staff.store'), $this->employeePayload(['base_pay' => 0]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', ['full_name' => 'Pedro Salazar', 'base_pay' => '0.00']);
    }

    public function test_recording_a_payment_without_data_shows_each_required_message(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.staff.payments.store', $this->employee), [])
            ->assertSessionHasErrors([
                'type' => 'Elige qué tipo de pago es: sueldo, propina, bono o adelanto.',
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
            'negative amount' => [['amount' => -100], 'amount', 'El monto debe ser mayor a $0.00.'],
            'amount that is not a number' => [['amount' => 'mil'], 'amount', 'El monto debe ser un número, por ejemplo 500 o 500.50.'],
            'amount with three decimals' => [['amount' => '10.555'], 'amount', 'El monto solo puede tener hasta 2 decimales.'],
            'unknown type' => [['type' => 'aguinaldo'], 'type', 'El tipo de pago no es válido. Elige uno de la lista.'],
            'unknown method' => [['method' => 'bitcoin'], 'method', 'La forma de pago no es válida. Elige una de la lista.'],
            'malformed date' => [['paid_at' => '27/11/2026'], 'paid_at', 'La fecha del pago no es válida.'],
            'future date' => [['paid_at' => '2026-11-29'], 'paid_at', 'La fecha del pago no puede ser futura.'],
            'period too long' => [['period_label' => str_repeat('a', 101)], 'period_label', 'El periodo es muy largo, usa máximo 100 caracteres.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidPaymentInputs')]
    public function test_invalid_payment_values_are_rejected_with_a_friendly_message(array $input, string $field, string $message): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.staff.payments.store', $this->employee), $this->paymentPayload($input))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('staff_payments', 0);
    }

    public function test_a_payment_dated_today_is_accepted(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.staff.payments.store', $this->employee), $this->paymentPayload(['paid_at' => '2026-11-28']))
            ->assertSessionHasNoErrors();
    }

    // Listing and period summary

    public function test_the_staff_page_lists_employees_and_defaults_to_the_current_month(): void
    {
        Employee::factory()->for($this->hotelA)->inactive()->create(['full_name' => 'Anselmo Cruz']);
        $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-11-03');
        $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-10-30');
        $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-12-01');

        $this->actingAs($this->owner)
            ->get(route('app.staff.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Staff/Index')
                ->where('today', '2026-11-28')
                ->where('filters.date_from', '2026-11-01')
                ->where('filters.date_to', '2026-11-30')
                ->where('filters.tab', 'employees')
                ->has('employees', 2)
                ->where('employees.0.full_name', 'Rosa Martínez')
                ->where('employees.0.pay_frequency_label', 'Semanal')
                ->where('employees.0.base_pay', 1400)
                ->where('employees.1.is_active', false)
                ->has('payments', 1)
                ->has('frequencies', 4)
                ->has('paymentTypes', 4)
                ->has('methods', 4));
    }

    public function test_the_summary_adds_up_each_type_inside_the_chosen_dates(): void
    {
        $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-11-06');
        $this->staffPayment(StaffPaymentType::Salary, 1400.50, '2026-11-13');
        $this->staffPayment(StaffPaymentType::Tip, 300, '2026-11-14');
        $this->staffPayment(StaffPaymentType::Tip, 120.25, '2026-11-20');
        $this->staffPayment(StaffPaymentType::Bonus, 500, '2026-11-21');
        $this->staffPayment(StaffPaymentType::Advance, 800, '2026-11-25');
        // Outside the month.
        $this->staffPayment(StaffPaymentType::Salary, 9999, '2026-10-31');
        $this->staffPayment(StaffPaymentType::Tip, 8888, '2026-12-01');

        $this->actingAs($this->owner)
            ->get(route('app.staff.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.salaries', 2800.5)
                ->where('summary.tips_and_bonuses', 920.25)
                ->where('summary.advances', 800)
                ->where('summary.total', 4520.75)
                ->where('summary.by_type.salary', 2800.5)
                ->where('summary.by_type.tip', 420.25)
                ->where('summary.by_type.bonus', 500)
                ->where('summary.by_type.advance', 800)
                ->has('payments', 6)
                ->where('pagination.total', 6));
    }

    public function test_the_summary_follows_a_custom_range_including_both_end_dates(): void
    {
        $this->staffPayment(StaffPaymentType::Salary, 1000, '2026-11-09');
        $this->staffPayment(StaffPaymentType::Tip, 200, '2026-11-10');
        $this->staffPayment(StaffPaymentType::Tip, 300, '2026-11-16');
        $this->staffPayment(StaffPaymentType::Advance, 400, '2026-11-17');

        $this->actingAs($this->owner)
            ->get(route('app.staff.index', ['date_from' => '2026-11-10', 'date_to' => '2026-11-16']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.date_from', '2026-11-10')
                ->where('filters.date_to', '2026-11-16')
                ->where('summary.total', 500)
                ->where('summary.salaries', 0)
                ->where('summary.tips_and_bonuses', 500)
                ->where('summary.advances', 0)
                ->has('payments', 2));
    }

    public function test_the_previous_month_can_be_reviewed(): void
    {
        $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-10-15');
        $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-11-15');

        $this->actingAs($this->owner)
            ->get(route('app.staff.index', ['date_from' => '2026-10-01', 'date_to' => '2026-10-31']))
            ->assertInertia(fn (Assert $page) => $page->where('summary.total', 1400)->has('payments', 1)->where('payments.0.paid_at', '2026-10-15'));
    }

    public function test_the_payments_can_be_filtered_by_employee_and_type(): void
    {
        $other = Employee::factory()->for($this->hotelA)->create(['full_name' => 'Pedro Salazar']);
        $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-11-06');
        $this->staffPayment(StaffPaymentType::Tip, 200, '2026-11-07');
        $this->staffPayment(StaffPaymentType::Salary, 1800, '2026-11-08', $other);

        $this->actingAs($this->owner);

        $this->get(route('app.staff.index', ['employee_id' => $other->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('payments', 1)
                ->where('payments.0.employee.full_name', 'Pedro Salazar')
                ->where('summary.total', 1800)
                ->where('filters.employee_id', $other->id));

        // The type only narrows the table: the summary keeps showing every type.
        $this->get(route('app.staff.index', ['type' => 'tip']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('payments', 1)
                ->where('payments.0.type', 'tip')
                ->where('summary.total', 3400)
                ->where('filters.type', 'tip'));
    }

    public function test_payments_show_their_details_newest_first_with_who_recorded_them(): void
    {
        $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-11-06');
        StaffPayment::factory()->for($this->hotelA)->ofType(StaffPaymentType::Tip)->create([
            'employee_id' => $this->employee->id,
            'user_id' => $this->manager->id,
            'method' => PaymentMethod::Transfer,
            'amount' => 250,
            'paid_at' => '2026-11-20',
            'period_label' => 'Fin de semana',
        ]);

        $this->actingAs($this->owner)
            ->get(route('app.staff.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('payments.0.paid_at', '2026-11-20')
                ->where('payments.0.type_label', 'Propina')
                ->where('payments.0.type_color', 'success')
                ->where('payments.0.method_label', 'Transferencia (SPEI)')
                ->where('payments.0.period_label', 'Fin de semana')
                ->where('payments.0.user.name', 'Luisa Soto')
                ->where('payments.0.employee.position', 'Recamarera')
                ->where('payments.1.paid_at', '2026-11-06'));
    }

    public function test_the_payments_are_paginated_by_fifteen(): void
    {
        StaffPayment::factory()->count(17)->for($this->hotelA)->create(['employee_id' => $this->employee->id, 'paid_at' => '2026-11-10']);

        $this->actingAs($this->owner)
            ->get(route('app.staff.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('payments', 15)
                ->where('pagination.total', 17)
                ->where('pagination.last_page', 2));
    }

    public function test_invalid_dates_fall_back_to_the_current_month_and_a_reversed_range_is_fixed(): void
    {
        $this->actingAs($this->owner);

        $this->get(route('app.staff.index', ['date_from' => 'ayer', 'date_to' => '2026-13-45']))
            ->assertInertia(fn (Assert $page) => $page->where('filters.date_from', '2026-11-01')->where('filters.date_to', '2026-11-30'));

        $this->get(route('app.staff.index', ['date_from' => '2026-11-20', 'date_to' => '2026-11-10']))
            ->assertInertia(fn (Assert $page) => $page->where('filters.date_from', '2026-11-10')->where('filters.date_to', '2026-11-20'));
    }

    public function test_an_archived_employee_keeps_their_payments_visible(): void
    {
        $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-11-06');
        $this->employee->delete();

        $this->actingAs($this->owner)
            ->get(route('app.staff.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('employees', 0)
                ->has('payments', 1)
                ->where('payments.0.employee.full_name', 'Rosa Martínez'));
    }

    // Tenant isolation

    public function test_a_hotel_does_not_see_the_employees_or_payments_of_another_hotel(): void
    {
        $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-11-06');
        $this->staffPayment(StaffPaymentType::Tip, 300, '2026-11-07');

        $this->actingAs($this->ownerB)
            ->get(route('app.staff.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('employees', 0)
                ->has('payments', 0)
                ->where('pagination.total', 0)
                ->where('summary.total', 0)
                ->where('summary.salaries', 0)
                ->where('summary.tips_and_bonuses', 0)
                ->has('linkableUsers', 1));
    }

    public function test_filtering_by_an_employee_of_another_hotel_shows_nothing(): void
    {
        $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-11-06');

        $this->actingAs($this->ownerB)
            ->get(route('app.staff.index', ['employee_id' => $this->employee->id]))
            ->assertInertia(fn (Assert $page) => $page->has('payments', 0)->where('summary.total', 0));
    }

    public function test_each_hotel_keeps_its_own_totals_on_the_same_dates(): void
    {
        $employeeB = Employee::factory()->for($this->hotelB)->create();
        $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-11-06');
        $this->staffPayment(StaffPaymentType::Salary, 2500, '2026-11-06', $employeeB, $this->hotelB);

        $this->actingAs($this->owner)
            ->get(route('app.staff.index'))
            ->assertInertia(fn (Assert $page) => $page->where('summary.total', 1400)->has('payments', 1));

        $this->actingAs($this->ownerB)
            ->get(route('app.staff.index'))
            ->assertInertia(fn (Assert $page) => $page->where('summary.total', 2500)->has('payments', 1));
    }

    public function test_a_hotel_gets_404_on_the_employees_and_payments_of_another_hotel(): void
    {
        $payment = $this->staffPayment(StaffPaymentType::Salary, 1400, '2026-11-06');

        $this->actingAs($this->ownerB);

        $this->put(route('app.staff.update', $this->employee), $this->employeePayload(['full_name' => 'Hackeada']))->assertNotFound();
        $this->patch(route('app.staff.toggle-active', $this->employee))->assertNotFound();
        $this->post(route('app.staff.payments.store', $this->employee), $this->paymentPayload())->assertNotFound();
        $this->delete(route('app.staff.payments.destroy', $payment))->assertNotFound();

        $this->assertDatabaseHas('employees', ['id' => $this->employee->id, 'full_name' => 'Rosa Martínez', 'is_active' => true]);
        $this->assertDatabaseHas('staff_payments', ['id' => $payment->id]);
        $this->assertDatabaseCount('staff_payments', 1);
    }

    // Enums and model

    public function test_staff_enums_expose_label_color_and_options(): void
    {
        $this->assertSame(
            [
                ['value' => 'daily', 'label' => 'Diario'],
                ['value' => 'weekly', 'label' => 'Semanal'],
                ['value' => 'biweekly', 'label' => 'Quincenal'],
                ['value' => 'monthly', 'label' => 'Mensual'],
            ],
            PayFrequency::options(),
        );
        $this->assertSame(
            [
                ['value' => 'salary', 'label' => 'Sueldo', 'color' => 'primary'],
                ['value' => 'tip', 'label' => 'Propina', 'color' => 'success'],
                ['value' => 'bonus', 'label' => 'Bono / Extra', 'color' => 'info'],
                ['value' => 'advance', 'label' => 'Adelanto', 'color' => 'warning'],
            ],
            StaffPaymentType::options(),
        );
    }

    public function test_an_employee_defaults_to_active_and_weekly_pay(): void
    {
        $employee = new Employee(['full_name' => 'Nuevo', 'position' => 'Velador']);

        $this->assertTrue($employee->is_active);
        $this->assertSame(PayFrequency::Weekly, $employee->pay_frequency);
    }

    public function test_the_factories_keep_everything_in_the_same_hotel(): void
    {
        $payment = StaffPayment::factory()->for($this->hotelA)->create();

        $this->assertSame($this->hotelA->id, $payment->hotel_id);
        $this->assertSame($this->hotelA->id, Employee::query()->withoutGlobalScopes()->findOrFail($payment->employee_id)->hotel_id);
        $this->assertSame($this->hotelA->id, User::query()->findOrFail($payment->user_id)->hotel_id);
    }
}
