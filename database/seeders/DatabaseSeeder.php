<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Payments\RecordPaymentAction;
use App\Actions\Reservations\CreateReservationAction;
use App\Actions\Reservations\RecordReservationChargeAction;
use App\Actions\Staff\RecordStaffPaymentAction;
use App\Enums\ChargeCategory;
use App\Enums\DocumentType;
use App\Enums\ExpenseCategory;
use App\Enums\PayFrequency;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\SeasonalRateType;
use App\Enums\SpaceBookingStatus;
use App\Enums\SpacePricingType;
use App\Enums\StaffPaymentType;
use App\Enums\SubscriptionPlan;
use App\Enums\SupplyCategory;
use App\Enums\SupplyStatus;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SeasonalRate;
use App\Models\Space;
use App\Models\SpaceBooking;
use App\Models\SpaceBookingPayment;
use App\Models\SpaceType;
use App\Models\Supply;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed two demo hotels with one owner each. Intended for `php artisan migrate:fresh --seed`.
     * Local development only: every user gets the password "password".
     */
    public function run(): void
    {
        $posada = Hotel::query()->firstOrCreate(
            ['slug' => 'posada-los-arcos'],
            [
                'name' => 'Posada Los Arcos',
                'address' => 'Calle Constitución 24, Centro',
                'city' => 'Real de Catorce',
                'state' => 'San Luis Potosí',
                'phone' => '488 887 2031',
                'whatsapp' => '+52 488 123 4567',
                'email' => 'reservas@posadalosarcos.mx',
                'timezone' => 'America/Mexico_City',
                'check_in_time' => '15:00',
                'check_out_time' => '12:00',
                'plan' => SubscriptionPlan::Posada,
                // Due in 5 days, so the platform dashboard shows an upcoming renewal.
                'subscription_ends_at' => CarbonImmutable::now('America/Mexico_City')->addDays(5)->toDateString(),
                'default_deposit_percent' => 30,
                'cancellation_policy' => "Cancelación gratuita hasta 3 días antes de la llegada.\nCon menos tiempo, el anticipo no es reembolsable.",
                'ai_instructions' => "Aceptamos mascotas pequeñas con un costo extra de \$200 MXN por estancia.\nEl desayuno está incluido de 8:00 a 10:30 en el comedor de la planta baja.\nEstacionamiento gratuito, pero las calles del pueblo son angostas: se recomienda llegar en vehículo compacto.",
                'house_rules' => "Se aceptan mascotas pequeñas con aviso previo.\nNo se permite fumar dentro de las habitaciones.\nHorario de silencio de 10 pm a 8 am.",
            ],
        );

        $casa = Hotel::query()->firstOrCreate(
            ['slug' => 'casa-bugambilia'],
            [
                'name' => 'Hotel Boutique Casa Bugambilia',
                'address' => 'Calle Recreo 18, Centro Histórico',
                'city' => 'San Miguel de Allende',
                'state' => 'Guanajuato',
                'phone' => '415 152 4480',
                'whatsapp' => '+52 415 154 8820',
                'email' => 'hola@casabugambilia.mx',
                'timezone' => 'America/Mexico_City',
                'check_in_time' => '15:00',
                'check_out_time' => '12:00',
                'plan' => SubscriptionPlan::Boutique,
                'subscription_ends_at' => CarbonImmutable::now('America/Mexico_City')->addDays(19)->toDateString(),
                'default_deposit_percent' => 50,
                'cancellation_policy' => "Cancelación gratuita hasta 7 días antes de la llegada.\nEntre 7 y 3 días se retiene el 50 % del anticipo; con menos tiempo, se retiene todo.",
                'house_rules' => "Hotel solo para adultos y niños mayores de 12 años.\nNo se permiten mascotas ni fumar en todo el hotel.\nHorario de silencio de 10 pm a 8 am.",
            ],
        );

        $this->createSuperadmin('Equipo Hotelito', 'admin@hotelito.mx');
        $this->createUser($posada, 'María Hernández', 'maria@posadalosarcos.mx', UserRole::Owner);
        $this->createUser($posada, 'Luisa Fernández', 'luisa@posadalosarcos.mx', UserRole::Manager);
        $this->createUser($posada, 'Diego Ríos', 'diego@posadalosarcos.mx', UserRole::Receptionist);
        $this->createUser($posada, 'Rosa Martínez', 'rosa@posadalosarcos.mx', UserRole::Housekeeping);
        $this->createUser($casa, 'Carlos Ramírez', 'carlos@casabugambilia.mx', UserRole::Owner);

        $this->seedPosadaRooms($posada);
        $this->seedCasaRooms($casa);
        $this->seedSeasonalRates($posada, 'Suite Los Arcos', 35, 2950);
        $this->seedSeasonalRates($casa, 'Master Suite Bugambilia', 40, 5500);

        $this->seedPosadaGuests($posada);
        $this->seedCasaGuests($casa);

        $this->seedPosadaReservations($posada);
        $this->seedCasaReservations($casa);
        $this->seedPosadaCharges($posada);

        $this->seedPosadaStaff($posada);
        $this->seedCasaStaff($casa);
        $this->seedPosadaExpenses($posada);
        $this->seedCasaExpenses($casa);
        $this->seedPosadaSupplies($posada);
        $this->seedCasaSupplies($casa);
        // Only the Posada rents spaces for events: Casa Bugambilia shows how a hotel without spaces looks (no Eventos).
        $this->seedPosadaSpaces($posada);
    }

    /**
     * Stays are placed relative to today, so the calendar and the dashboard always look alive:
     * past stays, guests in the hotel, arrivals and departures today, and upcoming bookings.
     * Each payment is `[day offset, hour, method, fraction of the total]`, with an optional reference.
     */
    private function seedPosadaReservations(Hotel $hotel): void
    {
        $this->seedReservations($hotel, [
            ['guest' => 'Ana Sofía', 'room' => '101', 'from' => -9, 'to' => -6, 'status' => ReservationStatus::CheckedOut, 'source' => ReservationSource::Direct, 'payments' => [
                [-12, 11, PaymentMethod::Transfer, 0.5, 'SPEI 0045821'],
                [-6, 12, PaymentMethod::Card, 0.5, '****4821'],
            ]],
            ['guest' => 'Ricardo', 'room' => '103', 'from' => -8, 'to' => -6, 'status' => ReservationStatus::NoShow, 'source' => ReservationSource::Phone, 'payments' => [
                [-10, 10, PaymentMethod::Transfer, 0.3, 'SPEI 0051177'],
            ]],
            ['guest' => 'Mariana', 'room' => '103', 'from' => -5, 'to' => -3, 'status' => ReservationStatus::CheckedOut, 'source' => ReservationSource::Booking, 'payments' => [
                [-5, 15, PaymentMethod::Card, 1.0, '****0912'],
            ]],
            ['guest' => 'Jorge Luis', 'room' => '103', 'from' => -1, 'to' => 2, 'status' => ReservationStatus::CheckedIn, 'source' => ReservationSource::Direct, 'children' => 2, 'notes' => 'Viajan con dos niños. Piden cama extra.', 'payments' => [
                [-1, 16, PaymentMethod::Cash, 0.5, null],
                [0, 9, PaymentMethod::Card, 0.25, '****7731'],
            ]],
            ['guest' => 'Héctor', 'room' => '202', 'from' => -2, 'to' => 1, 'status' => ReservationStatus::CheckedIn, 'source' => ReservationSource::Whatsapp, 'payments' => [
                [-2, 14, PaymentMethod::Card, 0.5, '****5540'],
                [0, 8, PaymentMethod::Cash, 0.5, null],
            ]],
            ['guest' => 'Fernanda', 'room' => '102', 'from' => -3, 'to' => 0, 'status' => ReservationStatus::CheckedIn, 'source' => ReservationSource::Direct, 'adults' => 1, 'notes' => 'Viaja con su perro pequeño.', 'payments' => [
                [-3, 13, PaymentMethod::Cash, 0.5, null],
                [0, 7, PaymentMethod::Transfer, 0.5, 'SPEI 7782109'],
            ]],
            ['guest' => 'Ana Sofía', 'room' => '101', 'from' => 0, 'to' => 3, 'status' => ReservationStatus::Confirmed, 'source' => ReservationSource::Whatsapp, 'notes' => 'Llega por la tarde. Pidió una habitación tranquila.', 'payments' => [
                [-2, 12, PaymentMethod::Transfer, 0.5, 'SPEI 0090432'],
            ]],
            ['guest' => 'Ricardo', 'room' => '102', 'from' => 0, 'to' => 2, 'status' => ReservationStatus::Pending, 'source' => ReservationSource::Phone, 'adults' => 1, 'payments' => []],
            ['guest' => 'Mariana', 'room' => '202', 'from' => 1, 'to' => 4, 'status' => ReservationStatus::Confirmed, 'source' => ReservationSource::Direct, 'payments' => [
                [0, 9, PaymentMethod::Card, 0.3, '****2290'],
            ]],
            ['guest' => 'Ricardo', 'room' => '201', 'from' => 3, 'to' => 5, 'status' => ReservationStatus::Cancelled, 'source' => ReservationSource::Phone, 'payments' => [
                [-5, 10, PaymentMethod::Transfer, 0.5, 'SPEI 0063318'],
                [0, 8, PaymentMethod::Transfer, -0.5, 'Devolución SPEI 0063318'],
            ]],
            ['guest' => 'Jorge Luis', 'room' => '103', 'from' => 4, 'to' => 6, 'status' => ReservationStatus::Confirmed, 'source' => ReservationSource::Booking, 'payments' => []],
            ['guest' => 'Héctor', 'room' => '101', 'from' => 5, 'to' => 7, 'status' => ReservationStatus::Confirmed, 'source' => ReservationSource::Whatsapp, 'payments' => [
                [-1, 18, PaymentMethod::Cash, 0.5, null],
            ]],
        ]);
    }

    private function seedCasaReservations(Hotel $hotel): void
    {
        $this->seedReservations($hotel, [
            ['guest' => 'Hannah', 'room' => '101', 'from' => -12, 'to' => -10, 'status' => ReservationStatus::CheckedOut, 'source' => ReservationSource::Airbnb, 'adults' => 1, 'payments' => [
                [-12, 11, PaymentMethod::Card, 1.0, '****3308'],
            ]],
            ['guest' => 'Jean-Luc', 'room' => '101', 'from' => -8, 'to' => -5, 'status' => ReservationStatus::CheckedOut, 'source' => ReservationSource::Booking, 'payments' => [
                [-9, 10, PaymentMethod::Transfer, 0.5, 'SPEI 0071150'],
                [-5, 12, PaymentMethod::Card, 0.5, '****6045'],
            ]],
            ['guest' => 'Emily', 'room' => '201', 'from' => -3, 'to' => 2, 'status' => ReservationStatus::CheckedIn, 'source' => ReservationSource::Direct, 'notes' => 'Desayuno vegetariano.', 'payments' => [
                [-3, 15, PaymentMethod::Card, 0.6, '****9921'],
                [0, 9, PaymentMethod::Transfer, 0.4, 'SPEI 5530018'],
            ]],
            ['guest' => 'Diego', 'room' => '102', 'from' => -2, 'to' => 0, 'status' => ReservationStatus::CheckedIn, 'source' => ReservationSource::Phone, 'payments' => [
                [-2, 14, PaymentMethod::Cash, 0.5, null],
                [0, 10, PaymentMethod::Cash, 0.5, null],
            ]],
            ['guest' => 'Valeria', 'room' => '101', 'from' => 0, 'to' => 2, 'status' => ReservationStatus::Confirmed, 'source' => ReservationSource::Direct, 'notes' => 'Aniversario: dejar flores en la habitación.', 'payments' => [
                [0, 12, PaymentMethod::Card, 0.5, '****1177'],
            ]],
            ['guest' => 'Hannah', 'room' => '102', 'from' => 2, 'to' => 5, 'status' => ReservationStatus::Confirmed, 'source' => ReservationSource::Airbnb, 'adults' => 1, 'payments' => []],
            ['guest' => 'Diego', 'room' => '201', 'from' => 4, 'to' => 6, 'status' => ReservationStatus::Pending, 'source' => ReservationSource::Phone, 'payments' => []],
            ['guest' => 'Jean-Luc', 'room' => '101', 'from' => 7, 'to' => 9, 'status' => ReservationStatus::Cancelled, 'source' => ReservationSource::Booking, 'payments' => []],
        ]);
    }

    /**
     * Create reservations through the same actions the application uses, so overlaps and payment
     * totals are always consistent: `paid_amount` is the sum of the payments.
     * Day offsets are relative to today in the hotel's time zone. A negative fraction records a refund.
     *
     * @param  list<array{guest: string, room: string, from: int, to: int, status: ReservationStatus, source: ReservationSource, payments: list<array{0: int, 1: int, 2: PaymentMethod, 3: float, 4: string|null}>, adults?: int, children?: int, notes?: string}>  $definitions
     */
    private function seedReservations(Hotel $hotel, array $definitions): void
    {
        if (Reservation::query()->where('hotel_id', $hotel->id)->exists()) {
            return;
        }

        // firstOrCreate() does not load database defaults such as the time zone.
        $hotel = $hotel->fresh();

        // Payments are recorded by the hotel's owner, like they would be from the panel.
        $owner = User::query()->where('hotel_id', $hotel->id)->where('role', UserRole::Owner)->firstOrFail();
        Auth::setUser($owner);

        try {
            $today = $hotel->today();
            $createReservation = app(CreateReservationAction::class);
            $recordPayment = app(RecordPaymentAction::class);

            foreach ($definitions as $definition) {
                $checkIn = $today->addDays($definition['from']);
                $checkOut = $today->addDays($definition['to']);

                $reservation = $createReservation->handle([
                    'room_id' => Room::query()->where('hotel_id', $hotel->id)->where('name', $definition['room'])->firstOrFail()->id,
                    'guest_id' => Guest::query()->where('hotel_id', $hotel->id)->where('first_name', $definition['guest'])->firstOrFail()->id,
                    'check_in_date' => $checkIn->toDateString(),
                    'check_out_date' => $checkOut->toDateString(),
                    'adults' => $definition['adults'] ?? 2,
                    'children' => $definition['children'] ?? 0,
                    'source' => $definition['source'],
                    'status' => $definition['status'],
                    'notes' => $definition['notes'] ?? null,
                ]);

                foreach ($definition['payments'] as [$offset, $hour, $method, $fraction, $reference]) {
                    // A payment planned for later today is recorded a few minutes ago instead of in the future.
                    $paidAt = $today->addDays($offset)->setTime($hour, 0);
                    $paidAt = $paidAt->isFuture() ? now()->subMinutes(5) : $paidAt;

                    $recordPayment->handle($reservation, [
                        'type' => $fraction < 0 ? PaymentType::Refund : PaymentType::Payment,
                        'method' => $method,
                        'amount' => round((float) $reservation->total_amount * abs($fraction), 2),
                        'reference' => $reference,
                        'paid_at' => $paidAt,
                    ]);
                }

                $this->stampStay($reservation->fresh(), $definition['status'], $hotel);
            }
        } finally {
            Auth::guard()->forgetUser();
        }
    }

    /**
     * Past and current stays get realistic check-in and check-out times (stored in UTC).
     */
    private function stampStay(Reservation $reservation, ReservationStatus $status, Hotel $hotel): void
    {
        $timezone = config('app.timezone');

        if (in_array($status, [ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true)) {
            $reservation->checked_in_at = CarbonImmutable::parse($reservation->check_in_date->toDateString().' 15:00', $hotel->timezone)->setTimezone($timezone);
        }

        if ($status === ReservationStatus::CheckedOut) {
            $reservation->checked_out_at = CarbonImmutable::parse($reservation->check_out_date->toDateString().' 12:00', $hotel->timezone)->setTimezone($timezone);
        }

        $reservation->save();
    }

    /**
     * Staff of the Posada. Each payment is `[days ago, type, method, amount, period label, notes]`.
     * Payments stay inside the current month so the staff screen looks alive.
     */
    private function seedPosadaStaff(Hotel $hotel): void
    {
        $this->seedStaff($hotel, [
            [
                'employee' => ['full_name' => 'Rosa Martínez López', 'position' => 'Recamarera', 'phone' => '488 102 3344', 'pay_frequency' => PayFrequency::Weekly, 'base_pay' => 1400, 'hired_at' => '2024-02-05', 'notes' => 'Turno de mañana.', 'login' => 'rosa@posadalosarcos.mx'],
                'payments' => [
                    [20, StaffPaymentType::Salary, PaymentMethod::Cash, 1400, 'Semana 45', null],
                    [13, StaffPaymentType::Salary, PaymentMethod::Cash, 1400, 'Semana 46', null],
                    [6, StaffPaymentType::Salary, PaymentMethod::Cash, 1400, 'Semana 47', null],
                    [4, StaffPaymentType::Tip, PaymentMethod::Cash, 350, null, 'Propinas del fin de semana.'],
                ],
            ],
            [
                'employee' => ['full_name' => 'Pedro Salazar Ruiz', 'position' => 'Mantenimiento', 'phone' => '488 204 5566', 'pay_frequency' => PayFrequency::Weekly, 'base_pay' => 1800, 'hired_at' => '2023-08-14', 'notes' => 'Disponible para urgencias.'],
                'payments' => [
                    [13, StaffPaymentType::Salary, PaymentMethod::Transfer, 1800, 'Semana 46', null],
                    [6, StaffPaymentType::Salary, PaymentMethod::Transfer, 1800, 'Semana 47', null],
                    [3, StaffPaymentType::Bonus, PaymentMethod::Cash, 500, null, 'Reparación de la bomba de agua.'],
                ],
            ],
            [
                'employee' => ['full_name' => 'Diego Ríos', 'position' => 'Recepción', 'phone' => '488 305 7788', 'pay_frequency' => PayFrequency::Biweekly, 'base_pay' => 4500, 'hired_at' => '2025-01-20', 'notes' => null, 'login' => 'diego@posadalosarcos.mx'],
                'payments' => [
                    [14, StaffPaymentType::Salary, PaymentMethod::Transfer, 4500, '1ra quincena nov', null],
                    [8, StaffPaymentType::Advance, PaymentMethod::Cash, 800, null, 'Adelanto para gastos personales.'],
                    [2, StaffPaymentType::Tip, PaymentMethod::Cash, 220, null, null],
                ],
            ],
            [
                'employee' => ['full_name' => 'Anselmo Cruz Pérez', 'position' => 'Velador', 'phone' => null, 'pay_frequency' => PayFrequency::Weekly, 'base_pay' => 1500, 'hired_at' => '2022-11-01', 'notes' => 'Turno nocturno.'],
                'payments' => [
                    [13, StaffPaymentType::Salary, PaymentMethod::Cash, 1500, 'Semana 46', null],
                    [6, StaffPaymentType::Salary, PaymentMethod::Cash, 1500, 'Semana 47', null],
                ],
            ],
        ]);
    }

    private function seedCasaStaff(Hotel $hotel): void
    {
        $this->seedStaff($hotel, [
            [
                'employee' => ['full_name' => 'Guadalupe Ortega Díaz', 'position' => 'Recamarera', 'phone' => '415 201 3030', 'pay_frequency' => PayFrequency::Weekly, 'base_pay' => 1600, 'hired_at' => '2024-05-10', 'notes' => null],
                'payments' => [
                    [13, StaffPaymentType::Salary, PaymentMethod::Cash, 1600, 'Semana 46', null],
                    [6, StaffPaymentType::Salary, PaymentMethod::Cash, 1600, 'Semana 47', null],
                    [2, StaffPaymentType::Tip, PaymentMethod::Cash, 480, null, 'Propinas de huéspedes extranjeros.'],
                ],
            ],
            [
                'employee' => ['full_name' => 'Jesús Ramírez Torres', 'position' => 'Jardinería y mantenimiento', 'phone' => '415 302 4141', 'pay_frequency' => PayFrequency::Weekly, 'base_pay' => 1700, 'hired_at' => '2023-03-06', 'notes' => 'Viene de lunes a sábado.'],
                'payments' => [
                    [13, StaffPaymentType::Salary, PaymentMethod::Transfer, 1700, 'Semana 46', null],
                    [6, StaffPaymentType::Salary, PaymentMethod::Transfer, 1700, 'Semana 47', null],
                    [5, StaffPaymentType::Advance, PaymentMethod::Cash, 600, null, null],
                ],
            ],
            [
                'employee' => ['full_name' => 'Karen Villalobos Sánchez', 'position' => 'Recepción', 'phone' => '415 403 5252', 'pay_frequency' => PayFrequency::Biweekly, 'base_pay' => 4800, 'hired_at' => '2024-09-02', 'notes' => 'Habla inglés.'],
                'payments' => [
                    [14, StaffPaymentType::Salary, PaymentMethod::Transfer, 4800, '1ra quincena nov', null],
                    [1, StaffPaymentType::Tip, PaymentMethod::Card, 300, null, 'Propina pagada con tarjeta por un huésped.'],
                ],
            ],
        ]);
    }

    /**
     * Create employees and their payments through the same action the application uses.
     * Payments are recorded by the hotel's owner and never dated before the first day of the current month.
     *
     * @param  list<array{employee: array<string, mixed>, payments: list<array{0: int, 1: StaffPaymentType, 2: PaymentMethod, 3: int, 4: string|null, 5: string|null}>}>  $definitions
     */
    private function seedStaff(Hotel $hotel, array $definitions): void
    {
        if (Employee::query()->where('hotel_id', $hotel->id)->exists()) {
            return;
        }

        // firstOrCreate() does not load database defaults such as the time zone.
        $hotel = $hotel->fresh();
        $owner = User::query()->where('hotel_id', $hotel->id)->where('role', UserRole::Owner)->firstOrFail();
        Auth::setUser($owner);

        try {
            $today = $hotel->today();
            $recordPayment = app(RecordStaffPaymentAction::class);

            foreach ($definitions as $definition) {
                $attributes = $definition['employee'];
                $login = $attributes['login'] ?? null;
                unset($attributes['login']);

                $employee = Employee::factory()->for($hotel)->create([
                    ...$attributes,
                    'user_id' => $login === null ? null : User::query()->where('email', $login)->value('id'),
                ]);

                foreach ($definition['payments'] as [$daysAgo, $type, $method, $amount, $period, $notes]) {
                    $paidAt = max($today->subDays($daysAgo), $today->startOfMonth());

                    $recordPayment->handle($employee, [
                        'type' => $type->value,
                        'method' => $method->value,
                        'amount' => $amount,
                        'paid_at' => $paidAt->toDateString(),
                        'period_label' => $period,
                        'notes' => $notes,
                    ]);
                }
            }
        } finally {
            Auth::guard()->forgetUser();
        }
    }

    private function seedPosadaGuests(Hotel $hotel): void
    {
        $guests = [
            [
                'first_name' => 'Ana Sofía',
                'last_name' => 'Ramírez Cruz',
                'email' => 'ana.ramirez@example.com',
                'phone' => '55 4821 7390',
                'document_type' => DocumentType::Ine,
                'document_number' => '1234567890123',
                'city' => 'Ciudad de México',
                'is_vip' => true,
                'notes' => 'Viene cada Semana Santa. Prefiere habitación en planta baja y es alérgica a las plumas.',
            ],
            [
                'first_name' => 'Jorge Luis',
                'last_name' => 'Treviño Garza',
                'email' => 'jorge.trevino@example.com',
                'phone' => '81 1534 9028',
                'document_type' => DocumentType::DriversLicense,
                'document_number' => 'NLE48210937',
                'city' => 'Monterrey',
                'is_vip' => true,
                'notes' => 'Llega en fin de semana con su familia. Siempre pide una cama extra y estacionamiento.',
            ],
            [
                'first_name' => 'Mariana',
                'last_name' => 'López Hernández',
                'email' => 'mariana.lopez@example.com',
                'phone' => '33 2750 4416',
                'document_type' => DocumentType::Ine,
                'document_number' => '9876543210987',
                'city' => 'Guadalajara',
                'is_vip' => false,
                'notes' => null,
            ],
            [
                'first_name' => 'Ricardo',
                'last_name' => 'Medina Ortiz',
                'email' => null,
                'phone' => '55 3092 1175',
                'document_type' => DocumentType::Ine,
                'document_number' => '4567891230456',
                'city' => 'Ciudad de México',
                'is_vip' => false,
                'notes' => 'Prefiere habitación tranquila, lejos de la calle.',
            ],
            [
                'first_name' => 'Fernanda',
                'last_name' => 'Villaseñor Díaz',
                'email' => 'fer.villasenor@example.com',
                'phone' => '33 1846 6021',
                'document_type' => null,
                'document_number' => null,
                'city' => 'Guadalajara',
                'is_vip' => false,
                'notes' => 'Viaja con su perro pequeño.',
            ],
            [
                'first_name' => 'Héctor',
                'last_name' => 'Salinas Pérez',
                'email' => 'hector.salinas@example.com',
                'phone' => '81 9023 5547',
                'document_type' => DocumentType::Ine,
                'document_number' => '3216549870321',
                'city' => 'Monterrey',
                'is_vip' => false,
                'notes' => null,
            ],
        ];

        foreach ($guests as $attributes) {
            $this->createGuest($hotel, $attributes);
        }
    }

    private function seedCasaGuests(Hotel $hotel): void
    {
        $guests = [
            [
                'first_name' => 'Emily',
                'last_name' => 'Carter',
                'email' => 'emily.carter@example.com',
                'phone' => '+1 512 555 0148',
                'document_type' => DocumentType::Passport,
                'document_number' => '563218904',
                'country' => 'Estados Unidos',
                'city' => 'Austin',
                'is_vip' => true,
                'notes' => 'Habla poco español. Le gusta el desayuno vegetariano y la Master Suite.',
            ],
            [
                'first_name' => 'Jean-Luc',
                'last_name' => 'Moreau',
                'email' => 'jl.moreau@example.com',
                'phone' => '+33 6 12 34 56 78',
                'document_type' => DocumentType::Passport,
                'document_number' => '19AB45678',
                'country' => 'Francia',
                'city' => 'Lyon',
                'is_vip' => false,
                'notes' => 'Aficionado al vino. Preguntar por recomendaciones de viñedos.',
            ],
            [
                'first_name' => 'Valeria',
                'last_name' => 'Ortega Sánchez',
                'email' => 'valeria.ortega@example.com',
                'phone' => '442 215 8830',
                'document_type' => DocumentType::Ine,
                'document_number' => '7418529630741',
                'city' => 'Querétaro',
                'is_vip' => true,
                'notes' => 'Celebra su aniversario cada año. Dejar flores y una botella de vino espumoso.',
            ],
            [
                'first_name' => 'Diego',
                'last_name' => 'Fuentes Rangel',
                'email' => 'diego.fuentes@example.com',
                'phone' => '55 7264 0913',
                'document_type' => DocumentType::DriversLicense,
                'document_number' => 'CDMX70215648',
                'city' => 'Ciudad de México',
                'is_vip' => false,
                'notes' => null,
            ],
            [
                'first_name' => 'Hannah',
                'last_name' => 'Müller',
                'email' => 'hannah.mueller@example.com',
                'phone' => '+49 151 2345 6789',
                'document_type' => DocumentType::Passport,
                'document_number' => 'C01X00T47',
                'country' => 'Alemania',
                'city' => 'Múnich',
                'is_vip' => false,
                'notes' => 'Viaja sola. Prefiere habitación con luz natural.',
            ],
        ];

        foreach ($guests as $attributes) {
            $this->createGuest($hotel, $attributes);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createGuest(Hotel $hotel, array $attributes): void
    {
        $alreadyExists = Guest::query()
            ->where('hotel_id', $hotel->id)
            ->where('first_name', $attributes['first_name'])
            ->where('last_name', $attributes['last_name'])
            ->exists();

        if (! $alreadyExists) {
            Guest::factory()->for($hotel)->create($attributes);
        }
    }

    private function seedPosadaRooms(Hotel $hotel): void
    {
        $standard = $this->createRoomType($hotel, [
            'name' => 'Habitación Estándar',
            'description' => 'Habitación cómoda y luminosa con baño privado y ventilador.',
            'base_price' => 950,
            'max_guests' => 2,
            'bed_configuration' => '1 cama matrimonial',
        ]);
        $suite = $this->createRoomType($hotel, [
            'name' => 'Suite Los Arcos',
            'description' => 'Suite amplia con sala, terraza y vista a los arcos del pueblo.',
            'base_price' => 1650,
            'max_guests' => 4,
            'bed_configuration' => '1 cama King y 1 sofá cama',
        ]);

        $this->createRoom($hotel, $standard, '101', 'Planta baja', RoomStatus::Available);
        $this->createRoom($hotel, $standard, '102', 'Planta baja', RoomStatus::Cleaning);
        $this->createRoom($hotel, $standard, '103', 'Planta baja', RoomStatus::Available);
        $this->createRoom($hotel, $suite, '201', 'Primer piso', RoomStatus::Maintenance, 'Revisar la fuga de la regadera.');
        // 102 is cleaning with an arrival today (Ricardo), 202 is cleaning without one: the cleaning board shows both cases.
        $this->createRoom($hotel, $suite, '202', 'Primer piso', RoomStatus::Cleaning);
    }

    private function seedCasaRooms(Hotel $hotel): void
    {
        $junior = $this->createRoomType($hotel, [
            'name' => 'Junior Suite Talavera',
            'description' => 'Decorada con talavera de Puebla, con balcón hacia el jardín.',
            'base_price' => 2200,
            'max_guests' => 2,
            'bed_configuration' => '1 cama King',
        ]);
        $master = $this->createRoomType($hotel, [
            'name' => 'Master Suite Bugambilia',
            'description' => 'Nuestra suite principal, con tina de hidromasaje y terraza privada.',
            'base_price' => 3400,
            'max_guests' => 3,
            'bed_configuration' => '1 cama King y 1 cama individual',
        ]);

        // Room "101" also exists in Posada Los Arcos: names only need to be unique within a hotel.
        $this->createRoom($hotel, $junior, '101', 'Planta baja', RoomStatus::Available);
        $this->createRoom($hotel, $junior, '102', 'Planta baja', RoomStatus::Cleaning);
        $this->createRoom($hotel, $master, '201', 'Primer piso', RoomStatus::Available);
        $this->createRoom($hotel, $master, '202', 'Primer piso', RoomStatus::OutOfService, 'Cerrada por remodelación.');
    }

    /**
     * @param  array{name: string, description: string, base_price: int, max_guests: int, bed_configuration: string}  $attributes
     */
    private function createRoomType(Hotel $hotel, array $attributes): RoomType
    {
        return RoomType::query()
            ->where('hotel_id', $hotel->id)
            ->where('name', $attributes['name'])
            ->first()
            ?? RoomType::factory()->for($hotel)->create($attributes);
    }

    private function createRoom(
        Hotel $hotel,
        RoomType $roomType,
        string $name,
        string $floor,
        RoomStatus $status,
        ?string $notes = null,
    ): void {
        if (Room::query()->where('hotel_id', $hotel->id)->where('name', $name)->exists()) {
            return;
        }

        Room::factory()->for($hotel)->create([
            'room_type_id' => $roomType->id,
            'name' => $name,
            'floor' => $floor,
            'status' => $status,
            'notes' => $notes,
        ]);
    }

    /**
     * The platform administrator: no hotel and no role inside a hotel.
     */
    private function createSuperadmin(string $name, string $email): void
    {
        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        User::factory()->superadmin()->create(['name' => $name, 'email' => $email]);
    }

    /**
     * Room service and bar charges on the folio of the guest staying in room 103, so the account
     * shows lodging and extras separately right away. Each one is `[hours ago, category, quantity, unit price, description]`.
     */
    private function seedPosadaCharges(Hotel $hotel): void
    {
        $reservation = Reservation::query()
            ->where('hotel_id', $hotel->id)
            ->where('status', ReservationStatus::CheckedIn)
            ->whereHas('room', fn ($rooms) => $rooms->where('name', '103'))
            ->first();

        if ($reservation === null || $reservation->charges()->exists()) {
            return;
        }

        $owner = User::query()->where('hotel_id', $hotel->id)->where('role', UserRole::Owner)->firstOrFail();
        $recordCharge = app(RecordReservationChargeAction::class);

        $charges = [
            [26, ChargeCategory::RoomService, 1, 280.00, '2 chilaquiles y 2 cafés'],
            [14, ChargeCategory::Bar, 1, 520.00, 'Botella de vino tinto'],
            [3, ChargeCategory::Bar, 3, 65.00, 'Cerveza artesanal'],
        ];

        foreach ($charges as [$hoursAgo, $category, $quantity, $unitPrice, $description]) {
            $recordCharge->handle($reservation, $owner, [
                'category' => $category,
                'description' => $description,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'charged_at' => now()->subHours($hoursAgo),
            ]);
        }
    }

    /**
     * Supplies with a traffic light, so the alerts show right away: some running low and some out.
     * Each one is `[name, category, status, sale price, note, hours since it was reported]`.
     */
    private function seedPosadaSupplies(Hotel $hotel): void
    {
        $this->seedSupplies($hotel, 'rosa@posadalosarcos.mx', [
            ['Papel higiénico', SupplyCategory::Bathroom, SupplyStatus::Low, null, 'Quedan 2 paquetes en bodega', 3],
            ['Jabón de tocador', SupplyCategory::Bathroom, SupplyStatus::Sufficient, null, null, null],
            ['Shampoo en sachet', SupplyCategory::Bathroom, SupplyStatus::Sufficient, null, null, null],
            ['Cloro', SupplyCategory::Cleaning, SupplyStatus::OutOfStock, null, 'Se terminó el garrafón, hay que comprar', 20],
            ['Detergente en polvo', SupplyCategory::Cleaning, SupplyStatus::Sufficient, null, null, null],
            ['Toallas de baño', SupplyCategory::Linens, SupplyStatus::Sufficient, null, null, null],
            ['Sábanas matrimoniales', SupplyCategory::Linens, SupplyStatus::Sufficient, null, null, null],
            ['Café de cortesía', SupplyCategory::Amenities, SupplyStatus::Sufficient, null, null, null],
            ['Agua de cortesía', SupplyCategory::Amenities, SupplyStatus::Sufficient, null, null, null],
            ['Agua mineral 600ml', SupplyCategory::Minibar, SupplyStatus::Sufficient, 35.00, null, null],
            ['Refresco de lata', SupplyCategory::Minibar, SupplyStatus::Low, 40.00, 'Quedan 4 latas', 6],
            ['Cerveza artesanal', SupplyCategory::Minibar, SupplyStatus::Sufficient, 85.00, null, null],
        ]);
    }

    private function seedCasaSupplies(Hotel $hotel): void
    {
        $this->seedSupplies($hotel, 'carlos@casabugambilia.mx', [
            ['Papel higiénico', SupplyCategory::Bathroom, SupplyStatus::Sufficient, null, null, null],
            ['Jabón de lavanda', SupplyCategory::Bathroom, SupplyStatus::OutOfStock, null, 'Pedir al proveedor de amenidades', 30],
            ['Shampoo y acondicionador', SupplyCategory::Bathroom, SupplyStatus::Sufficient, null, null, null],
            ['Limpiador de pisos', SupplyCategory::Cleaning, SupplyStatus::Sufficient, null, null, null],
            ['Toallas de baño', SupplyCategory::Linens, SupplyStatus::Sufficient, null, null, null],
            ['Cápsulas de café', SupplyCategory::Amenities, SupplyStatus::Low, null, 'Quedan 10 cápsulas', 5],
            ['Agua mineral 600ml', SupplyCategory::Minibar, SupplyStatus::Sufficient, 45.00, null, null],
            ['Refresco de lata', SupplyCategory::Minibar, SupplyStatus::Sufficient, 50.00, null, null],
            ['Cerveza artesanal', SupplyCategory::Minibar, SupplyStatus::Sufficient, 95.00, null, null],
        ]);
    }

    /**
     * @param  list<array{0: string, 1: SupplyCategory, 2: SupplyStatus, 3: float|null, 4: string|null, 5: int|null}>  $supplies
     */
    private function seedSupplies(Hotel $hotel, string $reportedBy, array $supplies): void
    {
        if (Supply::query()->where('hotel_id', $hotel->id)->exists()) {
            return;
        }

        $userId = User::query()->where('email', $reportedBy)->value('id');

        foreach ($supplies as [$name, $category, $status, $price, $notes, $hoursAgo]) {
            Supply::factory()->for($hotel)->create([
                'name' => $name,
                'category' => $category,
                'status' => $status,
                'sale_price' => $price,
                'notes' => $notes,
                'status_updated_by' => $hoursAgo === null ? null : $userId,
                'status_updated_at' => $hoursAgo === null ? null : now()->subHours($hoursAgo),
            ]);
        }
    }

    /**
     * Operating expenses of the current month, so the balance shows real numbers right away.
     * Each one is `[day of the month (1 = first day), category, method, amount, description, reference]`;
     * days that have not happened yet fall back to today.
     */
    private function seedPosadaExpenses(Hotel $hotel): void
    {
        $this->seedExpenses($hotel, 'maria@posadalosarcos.mx', [
            [2, ExpenseCategory::Utilities, PaymentMethod::Transfer, 3850.00, 'Recibo de luz CFE', 'CFE-0045821'],
            [3, ExpenseCategory::Utilities, PaymentMethod::Transfer, 1780.00, 'Tanque de gas LP', null],
            [5, ExpenseCategory::Utilities, PaymentMethod::Cash, 640.00, 'Agua potable del mes', 'Recibo 8841'],
            [6, ExpenseCategory::Utilities, PaymentMethod::Card, 899.00, 'Internet y teléfono', null],
            [8, ExpenseCategory::Supplies, PaymentMethod::Cash, 1420.50, 'Detergente, cloro y artículos de limpieza', null],
            [10, ExpenseCategory::TaxesPermits, PaymentMethod::Transfer, 1200.00, 'Permiso de protección civil', 'Folio PC-2231'],
            [12, ExpenseCategory::Laundry, PaymentMethod::Cash, 1850.00, 'Lavandería de sábanas y toallas', null],
            [14, ExpenseCategory::Maintenance, PaymentMethod::Cash, 950.00, 'Reparación de fuga en la regadera de la 201', null],
        ]);
    }

    private function seedCasaExpenses(Hotel $hotel): void
    {
        $this->seedExpenses($hotel, 'carlos@casabugambilia.mx', [
            [1, ExpenseCategory::Rent, PaymentMethod::Transfer, 18500.00, 'Renta del estacionamiento y bodega', 'SPEI 0071452'],
            [3, ExpenseCategory::Utilities, PaymentMethod::Transfer, 6240.00, 'Recibo de luz CFE', 'CFE-0098213'],
            [4, ExpenseCategory::Utilities, PaymentMethod::Card, 1299.00, 'Internet de fibra y telefonía', null],
            [6, ExpenseCategory::Supplies, PaymentMethod::Card, 3680.00, 'Amenidades, jabones y artículos de limpieza', null],
            [9, ExpenseCategory::Laundry, PaymentMethod::Transfer, 4200.00, 'Lavandería y blancos', 'Factura A-3321'],
            [11, ExpenseCategory::Maintenance, PaymentMethod::Cash, 2750.00, 'Mantenimiento del aire acondicionado', null],
            [13, ExpenseCategory::Utilities, PaymentMethod::Cash, 980.00, 'Agua purificada y garrafones', null],
            [15, ExpenseCategory::Other, PaymentMethod::Cash, 1100.00, 'Flores y decoración de la recepción', null],
        ]);
    }

    /**
     * Three spaces and four events around today: one already held and paid, a lunch paid in full,
     * a wedding with a deposit and a quinceañera still pending.
     */
    private function seedPosadaSpaces(Hotel $hotel): void
    {
        if (SpaceType::query()->where('hotel_id', $hotel->id)->exists()) {
            return;
        }

        $today = CarbonImmutable::now($hotel->fresh()->timezone)->startOfDay();
        $owner = User::query()->where('email', 'maria@posadalosarcos.mx')->firstOrFail();
        $receptionist = User::query()->where('email', 'diego@posadalosarcos.mx')->firstOrFail();

        $types = [];

        foreach ([['Salón de fiestas', 'Salones techados con mobiliario incluido.'], ['Jardín', 'Espacios al aire libre con vista a la plaza.'], ['Restaurante', 'Comidas privadas y reuniones.']] as [$name, $description]) {
            $type = new SpaceType(['name' => $name, 'description' => $description, 'is_active' => true]);
            $type->hotel_id = $hotel->id;
            $type->save();
            $types[$name] = $type;
        }

        $spaces = [];

        foreach ([
            ['Salón Los Arcos', 'Salón de fiestas', 120, SpacePricingType::PerEvent, 18000.00],
            ['Jardín del Cantero', 'Jardín', 200, SpacePricingType::PerEvent, 25000.00],
            ['Restaurante La Plaza', 'Restaurante', 40, SpacePricingType::PerHour, 1500.00],
        ] as [$name, $type, $capacity, $pricing, $price]) {
            $space = new Space(['space_type_id' => $types[$type]->id, 'name' => $name, 'capacity' => $capacity, 'pricing_type' => $pricing, 'base_price' => $price, 'is_active' => true]);
            $space->hotel_id = $hotel->id;
            $space->save();
            $spaces[$name] = $space;
        }

        // [space, day offset, start, end, event, client, phone, guests, total, status, payments as [days ago, method, amount]]
        foreach ([
            ['Salón Los Arcos', -6, '12:00', '18:00', 'Bautizo de Mateo', 'Familia Ortega', '444 555 0101', 70, 12000.00, SpaceBookingStatus::Completed, [[14, PaymentMethod::Transfer, 6000.00], [2, PaymentMethod::Cash, 6000.00]]],
            ['Restaurante La Plaza', 3, '13:00', '17:00', 'Comida de empresa Minera del Centro', 'Minera del Centro', '444 555 0102', 25, 6000.00, SpaceBookingStatus::Confirmed, [[1, PaymentMethod::Card, 6000.00]]],
            ['Jardín del Cantero', 10, '14:00', '23:00', 'Boda Familia López', 'Familia López', '444 555 0103', 150, 25000.00, SpaceBookingStatus::Confirmed, [[5, PaymentMethod::Transfer, 10000.00]]],
            ['Salón Los Arcos', 24, '18:00', '23:30', 'XV años de Valeria', 'Sra. Patricia Medina', '444 555 0104', 100, 18000.00, SpaceBookingStatus::Pending, [[0, PaymentMethod::Cash, 3000.00]]],
        ] as [$spaceName, $offset, $start, $end, $event, $client, $phone, $guests, $total, $status, $payments]) {
            $booking = new SpaceBooking([
                'space_id' => $spaces[$spaceName]->id,
                'client_name' => $client,
                'client_phone' => $phone,
                'event_name' => $event,
                'event_date' => $today->addDays($offset)->toDateString(),
                'start_time' => $start.':00',
                'end_time' => $end.':00',
                'guests_count' => $guests,
                'total_amount' => $total,
            ]);
            $booking->hotel_id = $hotel->id;
            $booking->status = $status;
            $booking->created_by = $owner->id;
            $booking->save();

            foreach ($payments as [$daysAgo, $method, $amount]) {
                $payment = new SpaceBookingPayment([
                    'space_booking_id' => $booking->id,
                    'method' => $method,
                    'amount' => $amount,
                    'paid_at' => $today->subDays($daysAgo)->setTime(12, 0)->setTimezone(config('app.timezone')),
                ]);
                $payment->hotel_id = $hotel->id;
                $payment->received_by = $receptionist->id;
                $payment->save();
            }
        }
    }

    /**
     * @param  list<array{0: int, 1: ExpenseCategory, 2: PaymentMethod, 3: float, 4: string, 5: string|null}>  $expenses
     */
    private function seedExpenses(Hotel $hotel, string $registeredBy, array $expenses): void
    {
        if (Expense::query()->where('hotel_id', $hotel->id)->exists()) {
            return;
        }

        $today = CarbonImmutable::now($hotel->fresh()->timezone)->startOfDay();
        $userId = User::query()->where('email', $registeredBy)->value('id');

        foreach ($expenses as [$day, $category, $method, $amount, $description, $reference]) {
            $date = $today->startOfMonth()->addDays($day - 1);

            $expense = new Expense([
                'category' => $category,
                'method' => $method,
                'description' => $description,
                'amount' => $amount,
                'expense_date' => $date->greaterThan($today) ? $today->toDateString() : $date->toDateString(),
                'reference' => $reference,
            ]);
            $expense->hotel_id = $hotel->id;
            $expense->user_id = $userId;
            $expense->save();
        }
    }

    /**
     * Two seasons per hotel: a Christmas percentage for the whole hotel and a fixed New Year price for the
     * suite, which wins over the percentage on those nights. Dates follow the calendar so they are always upcoming.
     */
    private function seedSeasonalRates(Hotel $hotel, string $suiteName, int $christmasPercent, int $newYearPrice): void
    {
        if (SeasonalRate::query()->where('hotel_id', $hotel->id)->exists()) {
            return;
        }

        $today = CarbonImmutable::now($hotel->fresh()->timezone);
        $year = $today->month === 1 && $today->day <= 6 ? $today->year - 1 : $today->year;
        $suite = RoomType::query()->where('hotel_id', $hotel->id)->where('name', $suiteName)->firstOrFail();

        $rates = [
            [null, 'Puente Guadalupe-Reyes / Navidad', "{$year}-12-12", ($year + 1).'-01-06', SeasonalRateType::Percentage, $christmasPercent],
            [$suite->id, 'Año Nuevo', "{$year}-12-30", ($year + 1).'-01-01', SeasonalRateType::FixedPrice, $newYearPrice],
        ];

        foreach ($rates as [$roomTypeId, $name, $start, $end, $type, $value]) {
            $rate = new SeasonalRate([
                'room_type_id' => $roomTypeId,
                'name' => $name,
                'start_date' => $start,
                'end_date' => $end,
                'type' => $type,
                'value' => $value,
            ]);
            $rate->hotel_id = $hotel->id;
            $rate->save();
        }
    }

    private function createUser(Hotel $hotel, string $name, string $email, UserRole $role): void
    {
        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        User::factory()
            ->for($hotel)
            ->role($role)
            ->create(['name' => $name, 'email' => $email]);
    }
}
