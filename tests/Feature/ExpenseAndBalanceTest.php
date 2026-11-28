<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\StaffPaymentType;
use App\Enums\UserRole;
use App\Models\Expense;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\StaffPayment;
use App\Models\User;
use App\Services\Finance\HotelBalanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExpenseAndBalanceTest extends TestCase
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

        $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00:00', 'America/Mexico_City'));

        $this->hotelA = Hotel::factory()->create(['name' => 'Posada Los Arcos', 'timezone' => 'America/Mexico_City']);
        $this->hotelB = Hotel::factory()->create(['name' => 'Hotel Boutique Casa Bugambilia', 'timezone' => 'America/Mexico_City']);

        $this->owner = User::factory()->for($this->hotelA)->role(UserRole::Owner)->create();
        $this->manager = User::factory()->for($this->hotelA)->role(UserRole::Manager)->create();
        $this->receptionist = User::factory()->for($this->hotelA)->role(UserRole::Receptionist)->create();
        $this->housekeeper = User::factory()->for($this->hotelA)->role(UserRole::Housekeeping)->create();
        $this->ownerB = User::factory()->for($this->hotelB)->role(UserRole::Owner)->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'category' => 'utilities',
            'method' => 'transfer',
            'description' => 'Recibo CFE noviembre',
            'amount' => 3850.50,
            'expense_date' => '2026-11-20',
            'reference' => 'CFE-0045821',
            'notes' => 'Pagado en el banco.',
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function expense(array $attributes = [], ?Hotel $hotel = null): Expense
    {
        $hotel ??= $this->hotelA;

        return Expense::factory()->for($hotel)->create([
            'user_id' => ($hotel->is($this->hotelA) ? $this->owner : $this->ownerB)->id,
            ...$attributes,
        ]);
    }

    // Permissions

    /**
     * @return array<string, array{UserRole}>
     */
    public static function rolesThatManageExpenses(): array
    {
        return ['owner' => [UserRole::Owner], 'manager' => [UserRole::Manager]];
    }

    #[DataProvider('rolesThatManageExpenses')]
    public function test_owners_and_managers_can_record_edit_and_delete_expenses(UserRole $role): void
    {
        $user = User::factory()->for($this->hotelA)->role($role)->create();

        $this->actingAs($user)
            ->post(route('app.expenses.store'), $this->payload())
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Listo, registramos el gasto «Recibo CFE noviembre» por $3,850.50 MXN.');

        $expense = Expense::query()->firstOrFail();

        $this->assertSame($this->hotelA->id, $expense->hotel_id);
        $this->assertSame($user->id, $expense->user_id);
        $this->assertSame(ExpenseCategory::Utilities, $expense->category);
        $this->assertSame(PaymentMethod::Transfer, $expense->method);
        $this->assertSame('3850.50', $expense->amount);
        $this->assertSame('2026-11-20', $expense->expense_date->toDateString());
        $this->assertSame('CFE-0045821', $expense->reference);

        $this->put(route('app.expenses.update', $expense), $this->payload(['description' => 'Recibo CFE octubre', 'amount' => 1000, 'category' => 'supplies', 'method' => 'cash']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Guardamos los cambios del gasto «Recibo CFE octubre».');

        $expense->refresh();
        $this->assertSame('Recibo CFE octubre', $expense->description);
        $this->assertSame('1000.00', $expense->amount);
        $this->assertSame(ExpenseCategory::Supplies, $expense->category);
        $this->assertSame($user->id, $expense->user_id);

        $this->get(route('app.expenses.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Expenses/Index')->has('expenses', 1));
        $this->get(route('app.balance.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Balance/Index'));

        $this->delete(route('app.expenses.destroy', $expense))
            ->assertSessionHas('success', 'Eliminamos el gasto «Recibo CFE octubre» por $1,000.00 MXN.');
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_the_hotel_and_the_user_in_the_payload_are_ignored(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.expenses.store'), $this->payload(['hotel_id' => $this->hotelB->id, 'user_id' => $this->ownerB->id]))
            ->assertSessionHasNoErrors();

        $expense = Expense::query()->withoutGlobalScopes()->firstOrFail();

        $this->assertSame($this->hotelA->id, $expense->hotel_id);
        $this->assertSame($this->owner->id, $expense->user_id);
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function rolesWithoutAccessToExpenses(): array
    {
        return ['receptionist' => [UserRole::Receptionist], 'housekeeping' => [UserRole::Housekeeping]];
    }

    #[DataProvider('rolesWithoutAccessToExpenses')]
    public function test_receptionists_and_housekeeping_staff_get_a_403_for_expenses_and_the_balance(UserRole $role): void
    {
        $expense = $this->expense(['description' => 'Original']);

        $this->actingAs(User::factory()->for($this->hotelA)->role($role)->create());

        $this->get(route('app.expenses.index'))->assertForbidden();
        $this->post(route('app.expenses.store'), $this->payload())->assertForbidden();
        $this->put(route('app.expenses.update', $expense), $this->payload(['description' => 'Hackeado']))->assertForbidden();
        $this->delete(route('app.expenses.destroy', $expense))->assertForbidden();
        $this->get(route('app.balance.index'))->assertForbidden();
        $this->get(route('app.balance.index', ['date_from' => '2026-11-01', 'date_to' => '2026-11-30']))->assertForbidden();

        $this->assertDatabaseCount('expenses', 1);
        $this->assertSame('Original', $expense->fresh()->description);
    }

    public function test_receptionists_still_use_the_cash_register_of_reservations(): void
    {
        $this->actingAs($this->receptionist)
            ->get(route('app.payments.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('App/Payments/Index')->where('auth.can.manage_expenses', false));
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get(route('app.expenses.index'))->assertRedirect(route('login'));
        $this->get(route('app.balance.index'))->assertRedirect(route('login'));
        $this->post(route('app.expenses.store'), $this->payload())->assertRedirect(route('login'));
    }

    // Validation

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'no category' => [['category' => ''], 'category', 'Elige en qué categoría entra el gasto.'],
            'unknown category' => [['category' => 'lujos'], 'category', 'La categoría no es válida. Elige una de la lista.'],
            'no method' => [['method' => ''], 'method', 'Elige cómo se pagó el gasto.'],
            'unknown method' => [['method' => 'bitcoin'], 'method', 'La forma de pago no es válida. Elige una de la lista.'],
            'no description' => [['description' => ''], 'description', 'Escribe una descripción corta, por ejemplo «Recibo CFE noviembre».'],
            'description too long' => [['description' => 'a'], 'description', 'La descripción es muy larga, usa máximo 150 caracteres.'],
            'no amount' => [['amount' => ''], 'amount', 'Escribe el monto del gasto.'],
            'amount is not a number' => [['amount' => 'mucho'], 'amount', 'El monto debe ser un número, por ejemplo 850 u 850.50.'],
            'amount of zero' => [['amount' => 0], 'amount', 'El monto debe ser mayor a $0.00 MXN.'],
            'negative amount' => [['amount' => -10], 'amount', 'El monto debe ser mayor a $0.00 MXN.'],
            'too many decimals' => [['amount' => 10.123], 'amount', 'El monto solo puede tener hasta 2 decimales.'],
            'no date' => [['expense_date' => ''], 'expense_date', 'Elige la fecha del gasto.'],
            'wrong date format' => [['expense_date' => '20/11/2026'], 'expense_date', 'La fecha del gasto no es válida.'],
            'future date' => [['expense_date' => '2026-11-29'], 'expense_date', 'La fecha del gasto no puede ser futura.'],
            'reference too long' => [['reference' => 'a'], 'reference', 'La referencia es muy larga, usa máximo 100 caracteres.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_expenses_are_rejected_with_a_message_in_spanish(array $overrides, string $field, string $message): void
    {
        if ($field === 'description' && $overrides['description'] === 'a') {
            $overrides['description'] = str_repeat('a', 151);
        }

        if ($field === 'reference' && $overrides['reference'] === 'a') {
            $overrides['reference'] = str_repeat('a', 101);
        }

        $this->actingAs($this->owner)
            ->post(route('app.expenses.store'), $this->payload($overrides))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_an_expense_of_today_is_valid_and_the_limit_is_the_hotels_today(): void
    {
        $this->actingAs($this->owner)
            ->post(route('app.expenses.store'), $this->payload(['expense_date' => '2026-11-28']))
            ->assertSessionHasNoErrors();

        // 21:00 on Nov 28 in Mexico City is already Nov 29 in UTC: the hotel's today is still Nov 28.
        $this->travelTo(CarbonImmutable::parse('2026-11-29 03:00:00', 'UTC'));

        $this->post(route('app.expenses.store'), $this->payload(['expense_date' => '2026-11-28', 'description' => 'Hoy']))->assertSessionHasNoErrors();
        $this->post(route('app.expenses.store'), $this->payload(['expense_date' => '2026-11-29', 'description' => 'Mañana']))
            ->assertSessionHasErrors(['expense_date' => 'La fecha del gasto no puede ser futura.']);

        $this->assertDatabaseCount('expenses', 2);
    }

    public function test_the_same_rules_apply_when_editing(): void
    {
        $expense = $this->expense();

        $this->actingAs($this->owner)
            ->put(route('app.expenses.update', $expense), $this->payload(['amount' => 0, 'expense_date' => '2026-12-31']))
            ->assertSessionHasErrors(['amount', 'expense_date']);
    }

    // The expenses list

    public function test_the_list_defaults_to_the_current_month_of_the_hotel(): void
    {
        $this->expense(['description' => 'De este mes', 'expense_date' => '2026-11-10']);
        $this->expense(['description' => 'Primer día', 'expense_date' => '2026-11-01']);
        $this->expense(['description' => 'Del mes pasado', 'expense_date' => '2026-10-31']);

        $this->actingAs($this->owner)
            ->get(route('app.expenses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.date_from', '2026-11-01')
                ->where('filters.date_to', '2026-11-28')
                ->where('today', '2026-11-28')
                ->has('expenses', 2)
                ->where('expenses.0.description', 'De este mes')
                ->where('expenses.0.category_label', 'Servicios (luz, agua, internet, gas)')
                ->where('expenses.0.category_icon', 'mdi-lightning-bolt-outline')
                ->where('expenses.0.category_color', 'info')
                ->where('expenses.0.expense_date', '2026-11-10')
                ->where('expenses.0.user.name', $this->owner->name)
                ->where('categories.0.value', 'utilities')
                ->has('categories', 7)
                ->has('methods', 4));
    }

    public function test_the_list_can_be_filtered_but_the_summary_only_follows_the_dates(): void
    {
        $this->expense(['description' => 'Recibo CFE', 'category' => ExpenseCategory::Utilities, 'method' => PaymentMethod::Transfer, 'amount' => 1000, 'reference' => 'FOLIO-9', 'expense_date' => '2026-11-05']);
        $this->expense(['description' => 'Cloro', 'category' => ExpenseCategory::Supplies, 'method' => PaymentMethod::Cash, 'amount' => 400, 'expense_date' => '2026-11-06']);
        $this->expense(['description' => 'Lavandería', 'category' => ExpenseCategory::Laundry, 'method' => PaymentMethod::Cash, 'amount' => 600, 'expense_date' => '2026-11-07']);

        $this->actingAs($this->owner);

        $this->get(route('app.expenses.index', ['category' => 'supplies']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('expenses', 1)
                ->where('expenses.0.description', 'Cloro')
                ->where('summary.total', 2000)
                ->where('summary.count', 3)
                ->where('filters.category', 'supplies'));

        $this->get(route('app.expenses.index', ['method' => 'cash']))->assertInertia(fn (Assert $page) => $page->has('expenses', 2)->where('summary.total', 2000));
        $this->get(route('app.expenses.index', ['search' => 'folio-9']))->assertInertia(fn (Assert $page) => $page->has('expenses', 1)->where('expenses.0.description', 'Recibo CFE'));
        $this->get(route('app.expenses.index', ['search' => 'clor']))->assertInertia(fn (Assert $page) => $page->has('expenses', 1)->where('expenses.0.description', 'Cloro'));
        $this->get(route('app.expenses.index', ['date_from' => '2026-11-06', 'date_to' => '2026-11-06']))
            ->assertInertia(fn (Assert $page) => $page->has('expenses', 1)->where('summary.total', 400)->where('summary.count', 1));
    }

    public function test_the_summary_orders_the_categories_by_spending(): void
    {
        $this->expense(['category' => ExpenseCategory::Supplies, 'amount' => 400, 'expense_date' => '2026-11-06']);
        $this->expense(['category' => ExpenseCategory::Rent, 'amount' => 5000, 'expense_date' => '2026-11-01']);
        $this->expense(['category' => ExpenseCategory::Supplies, 'amount' => 300, 'expense_date' => '2026-11-07']);

        $this->actingAs($this->owner)
            ->get(route('app.expenses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total', 5700)
                ->where('summary.by_category', [
                    ['category' => 'rent', 'label' => 'Renta', 'icon' => 'mdi-home-city-outline', 'color' => 'error', 'amount' => 5000],
                    ['category' => 'supplies', 'label' => 'Insumos y limpieza', 'icon' => 'mdi-spray-bottle', 'color' => 'secondary', 'amount' => 700],
                ]));
    }

    public function test_the_list_is_paginated(): void
    {
        Expense::factory()->count(17)->for($this->hotelA)->create(['user_id' => $this->owner->id, 'expense_date' => '2026-11-10']);

        $this->actingAs($this->owner)
            ->get(route('app.expenses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('expenses', 15)
                ->where('pagination.total', 17)
                ->where('pagination.last_page', 2)
                ->where('summary.count', 17));
    }

    // Balance

    /**
     * Movements around the edges of November in Mexico City (UTC-6), plus others outside the month.
     */
    private function createNovemberMovements(Hotel $hotel, User $user, float $factor = 1.0): void
    {
        $reservation = Reservation::factory()->for($hotel)->create();

        $payment = fn (string $utc, float $amount, PaymentMethod $method, bool $refund = false) => Payment::factory()->for($hotel)->via($method)
            ->when($refund, fn ($factory) => $factory->refund())
            ->create([
                'reservation_id' => $reservation->id,
                'user_id' => $user->id,
                'amount' => $amount * $factor,
                'paid_at' => CarbonImmutable::parse($utc, 'UTC'),
            ]);

        $payment('2026-11-10 18:00:00', 1000, PaymentMethod::Cash);
        $payment('2026-12-01 05:59:59', 2000, PaymentMethod::Card);
        $payment('2026-11-01 06:00:00', 300, PaymentMethod::Transfer);
        $payment('2026-11-12 16:00:00', 200, PaymentMethod::Cash, refund: true);
        // Outside November in the hotel's time zone: Dec 1 00:00 and Oct 31 23:59:59.
        $payment('2026-12-01 06:00:00', 500, PaymentMethod::Cash);
        $payment('2026-11-01 05:59:59', 700, PaymentMethod::Transfer);

        $staff = fn (string $date, float $amount, StaffPaymentType $type, PaymentMethod $method) => StaffPayment::factory()->for($hotel)->ofType($type)->create([
            'user_id' => $user->id,
            'amount' => $amount * $factor,
            'method' => $method,
            'paid_at' => $date,
        ]);

        $staff('2026-11-15', 1500, StaffPaymentType::Salary, PaymentMethod::Cash);
        $staff('2026-11-30', 100, StaffPaymentType::Tip, PaymentMethod::Cash);
        $staff('2026-10-31', 900, StaffPaymentType::Salary, PaymentMethod::Transfer);
        $staff('2026-12-01', 400, StaffPaymentType::Advance, PaymentMethod::Card);

        $expense = fn (string $date, float $amount, ExpenseCategory $category, PaymentMethod $method) => Expense::factory()->for($hotel)->ofCategory($category)->via($method)->create([
            'user_id' => $user->id,
            'amount' => $amount * $factor,
            'expense_date' => $date,
        ]);

        $expense('2026-11-05', 850, ExpenseCategory::Utilities, PaymentMethod::Transfer);
        $expense('2026-11-30', 400, ExpenseCategory::Supplies, PaymentMethod::Cash);
        $expense('2026-11-01', 150, ExpenseCategory::Utilities, PaymentMethod::Cash);
        $expense('2026-10-31', 5000, ExpenseCategory::Rent, PaymentMethod::Transfer);
        $expense('2026-12-01', 77.77, ExpenseCategory::Other, PaymentMethod::Card);
    }

    private function november(): array
    {
        return [CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30')];
    }

    public function test_the_balance_adds_up_income_staff_and_expenses_of_the_period(): void
    {
        $this->createNovemberMovements($this->hotelA, $this->owner);

        $balance = app(HotelBalanceService::class)->calculate($this->hotelA, ...$this->november());

        $this->assertSame('2026-11-01', $balance['date_from']);
        $this->assertSame('2026-11-30', $balance['date_to']);

        // 1000 + 2000 + 300 collected, 200 refunded.
        $this->assertSame(['collected' => 3300.0, 'refunded' => 200.0, 'net' => 3100.0], $balance['income']);

        $this->assertSame(1600.0, $balance['staff']['total']);
        $this->assertSame([
            ['type' => 'salary', 'label' => 'Sueldo', 'color' => 'primary', 'amount' => 1500.0],
            ['type' => 'tip', 'label' => 'Propina', 'color' => 'success', 'amount' => 100.0],
        ], $balance['staff']['by_type']);

        $this->assertSame(1400.0, $balance['expenses']['total']);
        $this->assertSame([
            ['category' => 'utilities', 'label' => 'Servicios (luz, agua, internet, gas)', 'icon' => 'mdi-lightning-bolt-outline', 'color' => 'info', 'amount' => 1000.0, 'percent' => 71.4],
            ['category' => 'supplies', 'label' => 'Insumos y limpieza', 'icon' => 'mdi-spray-bottle', 'color' => 'secondary', 'amount' => 400.0, 'percent' => 28.6],
        ], $balance['expenses']['by_category']);

        $this->assertSame(100.0, $balance['net_profit']);

        $flow = collect($balance['cash_flow'])->keyBy('method');

        $this->assertSame(['cash', 'card', 'transfer', 'other'], $flow->keys()->all());
        $this->assertEquals(['inflow' => 800, 'outflow' => 2150, 'net' => -1350], Arr::only($flow['cash'], ['inflow', 'outflow', 'net']));
        $this->assertEquals(['inflow' => 2000, 'outflow' => 0, 'net' => 2000], Arr::only($flow['card'], ['inflow', 'outflow', 'net']));
        $this->assertEquals(['inflow' => 300, 'outflow' => 850, 'net' => -550], Arr::only($flow['transfer'], ['inflow', 'outflow', 'net']));
        $this->assertEquals(['inflow' => 0, 'outflow' => 0, 'net' => 0], Arr::only($flow['other'], ['inflow', 'outflow', 'net']));
        $this->assertEquals($balance['net_profit'], $flow->sum('net'));
        $this->assertSame('Efectivo', $flow['cash']['label']);
    }

    public function test_the_balance_endpoint_returns_the_same_numbers(): void
    {
        $this->createNovemberMovements($this->hotelA, $this->owner);

        foreach ([$this->owner, $this->manager] as $user) {
            $this->actingAs($user)
                ->get(route('app.balance.index', ['date_from' => '2026-11-01', 'date_to' => '2026-11-30']))
                ->assertInertia(fn (Assert $page) => $page
                    ->component('App/Balance/Index')
                    ->where('balance.income.net', 3100)
                    ->where('balance.staff.total', 1600)
                    ->where('balance.expenses.total', 1400)
                    ->where('balance.net_profit', 100)
                    ->where('balance.date_from', '2026-11-01')
                    ->where('balance.date_to', '2026-11-30')
                    ->has('balance.cash_flow', 4)
                    ->where('today', '2026-11-28'));
        }
    }

    public function test_the_balance_defaults_to_the_current_month_up_to_today(): void
    {
        $this->createNovemberMovements($this->hotelA, $this->owner);

        // Nov 1 to Nov 28: the staff tip and the supplies expense of Nov 30 are not in yet.
        $this->actingAs($this->owner)
            ->get(route('app.balance.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('balance.date_from', '2026-11-01')
                ->where('balance.date_to', '2026-11-28')
                ->where('balance.income.collected', 1300)
                ->where('balance.income.net', 1100)
                ->where('balance.staff.total', 1500)
                ->where('balance.expenses.total', 1000)
                ->where('balance.net_profit', -1400));
    }

    public function test_the_edges_of_the_period_are_inclusive(): void
    {
        $this->expense(['amount' => 10, 'expense_date' => '2026-11-10']);
        $this->expense(['amount' => 20, 'expense_date' => '2026-11-20']);
        $this->expense(['amount' => 1000, 'expense_date' => '2026-11-09']);
        $this->expense(['amount' => 2000, 'expense_date' => '2026-11-21']);

        $balance = app(HotelBalanceService::class)->calculate($this->hotelA, CarbonImmutable::parse('2026-11-10'), CarbonImmutable::parse('2026-11-20'));

        $this->assertSame(30.0, $balance['expenses']['total']);
    }

    public function test_a_reversed_or_invalid_period_is_corrected(): void
    {
        $this->expense(['amount' => 10, 'expense_date' => '2026-11-10']);

        $this->actingAs($this->owner)
            ->get(route('app.balance.index', ['date_from' => '2026-11-30', 'date_to' => '2026-11-01']))
            ->assertInertia(fn (Assert $page) => $page->where('balance.date_from', '2026-11-01')->where('balance.date_to', '2026-11-30')->where('balance.expenses.total', 10));

        $this->get(route('app.balance.index', ['date_from' => 'ayer', 'date_to' => '31-12-2026']))
            ->assertInertia(fn (Assert $page) => $page->where('balance.date_from', '2026-11-01')->where('balance.date_to', '2026-11-28'));
    }

    public function test_an_empty_period_returns_zeros_and_empty_breakdowns(): void
    {
        $balance = app(HotelBalanceService::class)->calculate($this->hotelA, ...$this->november());

        $this->assertSame(0.0, $balance['income']['net']);
        $this->assertSame(0.0, $balance['staff']['total']);
        $this->assertSame([], $balance['staff']['by_type']);
        $this->assertSame(0.0, $balance['expenses']['total']);
        $this->assertSame([], $balance['expenses']['by_category']);
        $this->assertSame(0.0, $balance['net_profit']);
        $this->assertCount(4, $balance['cash_flow']);
    }

    public function test_a_loss_is_reported_as_a_negative_profit(): void
    {
        $this->expense(['amount' => 1234.56, 'expense_date' => '2026-11-10']);

        $balance = app(HotelBalanceService::class)->calculate($this->hotelA, ...$this->november());

        $this->assertSame(-1234.56, $balance['net_profit']);
    }

    public function test_the_balance_follows_the_time_zone_of_the_hotel(): void
    {
        $cancun = Hotel::factory()->create(['timezone' => 'America/Cancun']);
        $reservation = Reservation::factory()->for($cancun)->create();
        $user = User::factory()->for($cancun)->create();

        // 04:30 UTC on Nov 1 is Oct 31 23:30 in Cancún (UTC-5) but also Oct 31 22:30 in Mexico City.
        // 05:30 UTC on Nov 1 is Nov 1 00:30 in Cancún and still Oct 31 23:30 in Mexico City.
        Payment::factory()->for($cancun)->create(['reservation_id' => $reservation->id, 'user_id' => $user->id, 'amount' => 100, 'paid_at' => CarbonImmutable::parse('2026-11-01 04:30:00', 'UTC')]);
        Payment::factory()->for($cancun)->create(['reservation_id' => $reservation->id, 'user_id' => $user->id, 'amount' => 700, 'paid_at' => CarbonImmutable::parse('2026-11-01 05:30:00', 'UTC')]);

        $this->assertSame(700.0, app(HotelBalanceService::class)->calculate($cancun, ...$this->november())['income']['net']);
    }

    // Tenant isolation

    public function test_a_hotel_does_not_see_the_expenses_of_another_hotel(): void
    {
        $this->expense(['description' => 'Gasto de A', 'expense_date' => '2026-11-10']);
        $this->expense(['description' => 'Gasto de B', 'expense_date' => '2026-11-10'], $this->hotelB);

        $this->actingAs($this->ownerB)
            ->get(route('app.expenses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('expenses', 1)
                ->where('expenses.0.description', 'Gasto de B')
                ->where('pagination.total', 1)
                ->where('summary.count', 1));
    }

    public function test_the_balance_of_a_hotel_never_mixes_with_another_hotel(): void
    {
        $this->createNovemberMovements($this->hotelA, $this->owner);
        $this->createNovemberMovements($this->hotelB, $this->ownerB, factor: 10);

        $query = ['date_from' => '2026-11-01', 'date_to' => '2026-11-30'];

        $this->actingAs($this->owner)
            ->get(route('app.balance.index', $query))
            ->assertInertia(fn (Assert $page) => $page
                ->where('balance.income.net', 3100)
                ->where('balance.staff.total', 1600)
                ->where('balance.expenses.total', 1400)
                ->where('balance.net_profit', 100));

        $this->actingAs($this->ownerB)
            ->get(route('app.balance.index', $query))
            ->assertInertia(fn (Assert $page) => $page
                ->where('balance.income.net', 31000)
                ->where('balance.staff.total', 16000)
                ->where('balance.expenses.total', 14000)
                ->where('balance.net_profit', 1000));
    }

    public function test_a_hotel_cannot_edit_or_delete_the_expenses_of_another_hotel(): void
    {
        $expense = $this->expense(['description' => 'Gasto de A']);

        $this->actingAs($this->ownerB);

        $this->put(route('app.expenses.update', $expense), $this->payload(['description' => 'Hackeado']))->assertNotFound();
        $this->delete(route('app.expenses.destroy', $expense))->assertNotFound();

        $this->assertSame('Gasto de A', $expense->fresh()->description);
        $this->assertDatabaseCount('expenses', 1);
    }

    public function test_the_expenses_of_a_hotel_are_recorded_under_that_hotel(): void
    {
        $this->actingAs($this->ownerB)
            ->post(route('app.expenses.store'), $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertSame($this->hotelB->id, Expense::query()->withoutGlobalScopes()->firstOrFail()->hotel_id);
        $this->assertSame(0, Expense::query()->withoutGlobalScopes()->where('hotel_id', $this->hotelA->id)->count());
    }
}
