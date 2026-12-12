<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Actions\Guests\FindOrCreateGuestAction;
use App\Actions\Reservations\CheckRoomAvailabilityAction;
use App\Actions\Reservations\CreateReservationAction;
use App\Enums\AiConversationChannel;
use App\Enums\AiConversationStatus;
use App\Enums\HotelReportType;
use App\Enums\ReservationStatus;
use App\Enums\SupplyCategory;
use App\Mail\HotelReportMail;
use App\Models\AiConversation;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\User;
use App\Services\Ai\Tools\CheckSpaceAvailability;
use App\Services\Ai\Tools\ListSpaceBookings;
use App\Services\Pricing\RoomPricingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The tools the AI can call (OpenAI-compatible function calling).
 *
 * Which tools a conversation gets depends on its channel. The internal assistant of the panel (`simulator`)
 * reads the hotel's operation (rooms, guests, supplies, today's movements), can create pending reservations, open sections
 * of the panel and email the hotel's reports. Those last two act on behalf of the person writing, so they check that person's permissions.
 * A guest chatting by WhatsApp only gets availability, reservations and the handoff to a person: the guests,
 * rooms and supplies of the hotel are never exposed to them, and `execute` refuses any tool the channel does not have.
 *
 * Every tool works for the hotel of the conversation: rooms and guests are always looked up and
 * created with that `hotel_id` explicitly, so it keeps working without a signed-in user (a channel
 * webhook) and a model can never touch another hotel, whatever ids it sends.
 * Arguments come from the model, so they are validated like any other input.
 */
class AiTools
{
    public const CHECK_AVAILABILITY = 'check_availability';

    public const CREATE_PENDING_RESERVATION = 'create_pending_reservation';

    public const GET_ROOMS_STATUS = 'get_rooms_status';

    public const SEARCH_GUESTS = 'search_guests';

    public const CHECK_SUPPLIES = 'check_supplies';

    public const GET_TODAY_SUMMARY = 'get_today_summary';

    public const HANDOFF_TO_HUMAN = 'handoff_to_human';

    public const NAVIGATE_TO_SECTION = 'navigate_to_section';

    public const SEND_REPORT_EMAIL = 'send_report_email';

    public const GET_PORTAL_HELP = 'get_portal_help';

    public const START_GUIDED_TOUR = 'start_guided_tour';

    public const LIST_SPACE_BOOKINGS = 'list_space_bookings';

    public const CHECK_SPACE_AVAILABILITY = 'check_space_availability';

    private const MAX_NIGHTS = 60;

    private const MAX_OPTIONS = 20;

    /**
     * Report emails go out through a provider with a daily quota (Brevo), so each person and each hotel has a ceiling.
     */
    public const REPORT_EMAILS_PER_USER = 5;

    public const REPORT_EMAILS_USER_DECAY = 3600;

    public const REPORT_EMAILS_PER_HOTEL = 20;

    public const REPORT_EMAILS_HOTEL_DECAY = 86400;

    public function __construct(
        private CheckRoomAvailabilityAction $availability,
        private CreateReservationAction $createReservation,
        private RoomPricingService $pricing,
        private AiHotelOperations $operations,
        private AiNavigation $navigation,
        private AiHotelReports $reports,
        private PortalGuideService $guide,
        private FindOrCreateGuestAction $findOrCreateGuest,
        private AiGuidedTours $tours,
    ) {}

    /**
     * The names of the tools a conversation can use: the team's assistant, a guest on WhatsApp (who can ask for a person)
     * or a guest on Telegram (who only gets availability and reservations). Telegram cannot follow a `navigate` or `start_tour` action,
     * so the team's chat there gets neither navigation nor guided tours: they only exist in the panel.
     *
     * @return list<string>
     */
    public function availableTools(AiConversation $conversation): array
    {
        $internal = [
            self::CHECK_AVAILABILITY,
            self::CREATE_PENDING_RESERVATION,
            self::GET_ROOMS_STATUS,
            self::SEARCH_GUESTS,
            self::CHECK_SUPPLIES,
            self::GET_TODAY_SUMMARY,
            self::NAVIGATE_TO_SECTION,
            self::SEND_REPORT_EMAIL,
            self::GET_PORTAL_HELP,
            self::START_GUIDED_TOUR,
            self::LIST_SPACE_BOOKINGS,
            self::CHECK_SPACE_AVAILABILITY,
        ];

        $guest = [self::CHECK_AVAILABILITY, self::CREATE_PENDING_RESERVATION, self::CHECK_SPACE_AVAILABILITY, self::HANDOFF_TO_HUMAN];

        return match (true) {
            $conversation->channel === AiConversationChannel::Telegram && $conversation->isInternal() => array_values(array_diff($internal, [self::NAVIGATE_TO_SECTION, self::START_GUIDED_TOUR])),
            $conversation->channel === AiConversationChannel::Telegram => array_diff([self::CHECK_AVAILABILITY, self::CREATE_PENDING_RESERVATION, self::CHECK_SPACE_AVAILABILITY], []),
            $conversation->channel === AiConversationChannel::Whatsapp => $guest,
            default => $internal,
        };
    }

    /**
     * The definitions the model receives for this conversation.
     *
     * @return list<array<string, mixed>>
     */
    public function definitions(AiConversation $conversation): array
    {
        $available = $this->availableTools($conversation);

        return array_values(array_filter(
            $this->allDefinitions(),
            fn (array $definition): bool => in_array($definition['function']['name'], $available, true),
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function allDefinitions(): array
    {
        $dates = [
            'check_in_date' => ['type' => 'string', 'description' => 'Fecha de llegada en formato AAAA-MM-DD.'],
            'check_out_date' => ['type' => 'string', 'description' => 'Fecha de salida en formato AAAA-MM-DD (la noche de salida no se cobra).'],
        ];

        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => self::CHECK_AVAILABILITY,
                    'description' => 'Consulta las habitaciones libres del hotel para unas fechas y una cantidad de personas, con noches y total en pesos mexicanos. Úsala siempre antes de dar disponibilidad o precios.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            ...$dates,
                            'guests_count' => ['type' => 'integer', 'description' => 'Cantidad total de personas (adultos y niños).', 'minimum' => 1],
                        ],
                        'required' => ['check_in_date', 'check_out_date', 'guests_count'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => self::CREATE_PENDING_RESERVATION,
                    'description' => 'Crea una reserva pendiente de confirmación. Úsala solo cuando ya están confirmados las fechas, la habitación, el nombre completo y el teléfono del huésped (porque se los confirmaron o porque el usuario los dio de forma explícita).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'room_id' => ['type' => 'integer', 'description' => 'El room_id de una opción devuelta por check_availability.'],
                            ...$dates,
                            'guest_first_name' => ['type' => 'string', 'description' => 'Nombre(s) del huésped.'],
                            'guest_last_name' => ['type' => 'string', 'description' => 'Apellido(s) del huésped.'],
                            'guest_phone' => ['type' => 'string', 'description' => 'Teléfono del huésped.'],
                            'guest_email' => ['type' => 'string', 'description' => 'Correo electrónico del huésped (opcional, solo si lo dio). Ayuda a reconocer a un huésped que ya está registrado.'],
                            'adults' => ['type' => 'integer', 'description' => 'Cantidad de adultos.', 'minimum' => 1],
                            'children' => ['type' => 'integer', 'description' => 'Cantidad de niños (0 si no hay).', 'minimum' => 0],
                            'notes' => ['type' => 'string', 'description' => 'Peticiones especiales del cliente (opcional).'],
                        ],
                        'required' => ['room_id', 'check_in_date', 'check_out_date', 'guest_first_name', 'guest_last_name', 'guest_phone', 'adults'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => self::GET_ROOMS_STATUS,
                    'description' => 'Consulta el estado de hoy de las habitaciones activas del hotel: cuáles están ocupadas (con el nombre del huésped y su fecha de salida), cuáles están libres y su estado de limpieza (Limpia / Lista, En limpieza, Mantenimiento). Úsala para saber qué habitaciones hay libres u ocupadas hoy. No sirve para fechas futuras: para eso usa check_availability.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'filter' => [
                                'type' => 'string',
                                'enum' => AiHotelOperations::ROOM_FILTERS,
                                'description' => 'Qué habitaciones listar: all (todas, por defecto), available_today (libres hoy), occupied (ocupadas), cleaning (en limpieza), maintenance (en mantenimiento).',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => self::SEARCH_GUESTS,
                    'description' => 'Busca huéspedes del hotel por nombre, apellido, teléfono o correo. Devuelve hasta 10 coincidencias con sus datos de contacto, si son VIP, sus notas y sus últimas 3 reservas con el saldo pendiente en pesos mexicanos.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => ['type' => 'string', 'description' => 'Nombre, apellido, teléfono o correo a buscar (mínimo 2 caracteres).'],
                        ],
                        'required' => ['query'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => self::CHECK_SUPPLIES,
                    'description' => 'Consulta los insumos activos del hotel (baño, limpieza, blancos, amenidades, minibar y otros) con su estado actual, su nota y cuándo se actualizó por última vez. Úsala para saber qué insumos están por terminarse o agotados.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'status' => [
                                'type' => 'string',
                                'enum' => AiHotelOperations::SUPPLY_STATUS_FILTERS,
                                'description' => 'Estado a consultar: all (todos, por defecto), low_or_out (por terminarse o agotados), sufficient (suficiente), low (por terminarse), out_of_stock (agotado).',
                            ],
                            'category' => [
                                'type' => 'string',
                                'enum' => array_column(SupplyCategory::cases(), 'value'),
                                'description' => 'Categoría opcional: bathroom (baño), cleaning (limpieza), linens (blancos), amenities (amenidades), minibar, other (otros).',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => self::GET_TODAY_SUMMARY,
                    'description' => 'Devuelve el resumen operativo de hoy: llegadas, salidas, habitaciones ocupadas, habitaciones en limpieza o mantenimiento e insumos agotados o por terminarse.',
                    'parameters' => ['type' => 'object', 'properties' => new \stdClass],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => self::NAVIGATE_TO_SECTION,
                    'description' => 'Abre una sección del panel para la persona que te escribe (por ejemplo Reservas o Insumos). Úsala cuando pida ir, abrir o llevarla a una sección. Solo funciona con las secciones de la lista y si su rol tiene permiso.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'section' => [
                                'type' => 'string',
                                'enum' => $this->navigation->keys(),
                                'description' => 'Sección a abrir: dashboard (inicio), reservations (reservas), rooms (habitaciones), room_types (tipos de habitación), seasonal_rates (temporadas y tarifas), guests (huéspedes), payments (caja y pagos), expenses (gastos), balance (balance mensual), staff (personal), housekeeping (limpieza), supplies (insumos), team (equipo y usuarios), settings (configuración).',
                            ],
                        ],
                        'required' => ['section'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => self::SEND_REPORT_EMAIL,
                    'description' => 'Envía por correo electrónico un reporte del hotel con datos reales. Solo existen estos reportes, no se puede enviar texto libre. Úsala una sola vez por mensaje y solo cuando la persona haya indicado a qué correo enviarlo (si dice «mándamelo», usa su propio correo).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'recipient_email' => ['type' => 'string', 'description' => 'Correo electrónico al que se envía el reporte.'],
                            'report_type' => [
                                'type' => 'string',
                                'enum' => array_column(HotelReportType::cases(), 'value'),
                                'description' => 'Reporte a enviar: low_supplies (insumos agotados y por terminarse), today_summary (resumen de hoy), rooms_status (estado de las habitaciones), monthly_balance (balance del mes, solo para quien administra gastos).',
                            ],
                        ],
                        'required' => ['recipient_email', 'report_type'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => self::GET_PORTAL_HELP,
                    'description' => 'Devuelve la guía paso a paso de un módulo del portal de Hotelito, con los botones, pestañas y campos reales y los roles que pueden hacer cada acción. Úsala SIEMPRE que te pregunten cómo hacer algo en el portal (registrar un gasto, agregar una temporada, marcar una habitación limpia, etc.) y explica los pasos con base en lo que devuelve.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'topic' => [
                                'type' => 'string',
                                'enum' => $this->guide->availableTopics(),
                                'description' => 'Módulo de la guía: reservations (reservas, calendario, check-in/out, cargos, cuenta, cancelar), rooms (habitaciones y tipos), seasonal_rates (temporadas), guests (huéspedes), payments (cobros, devoluciones, corte de caja), expenses_and_balance (gastos y balance), staff (personal, sueldos, propinas), housekeeping_and_supplies (limpieza, fallas, insumos, frigobar), team_and_roles (equipo y roles), settings (configuración e instrucciones de la IA).',
                            ],
                        ],
                        'required' => ['topic'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => self::START_GUIDED_TOUR,
                    'description' => 'Inicia en la pantalla de la persona una guía interactiva paso a paso (globos que señalan los botones reales). Úsala cuando pregunten cómo hacer una de estas tareas: crear una reserva, dar de alta un huésped, administrar insumos, crear una habitación o registrar un gasto. La guía abre la sección sola. Solo funciona si su rol tiene permiso para esa sección.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'tour_id' => [
                                'type' => 'string',
                                'enum' => $this->tours->ids(),
                                'description' => 'Guía a iniciar: create_reservation (crear una reserva), add_guest (dar de alta un huésped), manage_supplies (insumos y semáforo), add_room (crear una habitación), record_expense (registrar un gasto).',
                            ],
                        ],
                        'required' => ['tour_id'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => self::LIST_SPACE_BOOKINGS,
                    'description' => 'Consulta los eventos (reservas de espacios) del hotel dentro de un rango de fechas, con detalles de cada reserva: nombre del evento, espacio, horarios, cliente, cantidad de huéspedes, estado, montos y saldo pendiente. Úsala cuando pregunten por eventos agendados, agenda de salones o saldos pendientes.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'date_from' => ['type' => 'string', 'description' => 'Fecha inicial en formato AAAA-MM-DD (por defecto hoy).'],
                            'date_to' => ['type' => 'string', 'description' => 'Fecha final en formato AAAA-MM-DD (por defecto 30 días adelante).'],
                            'status' => ['type' => 'string', 'enum' => ['pending', 'confirmed', 'completed', 'cancelled'], 'description' => 'Estado opcional: pending (pendiente), confirmed (confirmado), completed (completado), cancelled (cancelado).'],
                            'space_id' => ['type' => 'integer', 'description' => 'ID del espacio opcional para filtrar solo sus eventos.'],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => self::CHECK_SPACE_AVAILABILITY,
                    'description' => 'Consulta los espacios del hotel (salones, jardines, etc.) disponibles para una fecha y horario, con detalles de capacidad, tipo de tarificación y precio estimado. Sin fecha/horario devuelve el catálogo de espacios activos. Úsala cuando pregunten por disponibilidad de espacios para eventos, renta de salones o precios de espacios.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'event_date' => ['type' => 'string', 'description' => 'Fecha del evento en formato AAAA-MM-DD (opcional).'],
                            'start_time' => ['type' => 'string', 'description' => 'Hora de inicio en formato HH:MM (requerida si event_date se proporciona).'],
                            'end_time' => ['type' => 'string', 'description' => 'Hora de fin en formato HH:MM (requerida si event_date se proporciona).'],
                            'guests_count' => ['type' => 'integer', 'description' => 'Cantidad de huéspedes para filtrar espacios con capacidad suficiente (opcional).'],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => self::HANDOFF_TO_HUMAN,
                    'description' => 'Transfiere la conversación a una persona de recepción cuando el cliente lo pide o el tema está fuera de tu alcance.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'reason' => ['type' => 'string', 'description' => 'Motivo de la transferencia, en una frase.'],
                        ],
                        'required' => ['reason'],
                    ],
                ],
            ],
        ];
    }

    /**
     * Run a tool and return its result for the model. Never throws: failures come back as `ok => false`
     * with a message in Spanish that the model can relay. `$context` carries who is asking and collects what the browser must do.
     *
     * @return array<string, mixed>
     */
    public function execute(AiConversation $conversation, string $name, ?string $rawArguments, ?AiToolContext $context = null): array
    {
        $context ??= new AiToolContext;
        $arguments = json_decode(($rawArguments === null || trim($rawArguments) === '') ? '{}' : $rawArguments, true);

        if (! is_array($arguments)) {
            return $this->failure(__('ai.tool.invalid_arguments'));
        }

        // A model can ask for any name: only the tools this channel was given run.
        if (! in_array($name, $this->availableTools($conversation), true)) {
            return $this->failure(__('ai.tool.unknown_tool', ['tool' => $name]));
        }

        try {
            return match ($name) {
                self::CHECK_AVAILABILITY => $this->checkAvailability($conversation, $arguments),
                self::CREATE_PENDING_RESERVATION => $this->createPendingReservation($conversation, $arguments),
                self::GET_ROOMS_STATUS => $this->getRoomsStatus($conversation, $arguments),
                self::SEARCH_GUESTS => $this->searchGuests($conversation, $arguments),
                self::CHECK_SUPPLIES => $this->checkSupplies($conversation, $arguments),
                self::GET_TODAY_SUMMARY => $this->operations->todaySummary($conversation->hotel),
                self::HANDOFF_TO_HUMAN => $this->handoffToHuman($conversation),
                self::NAVIGATE_TO_SECTION => $this->navigateToSection($conversation, $arguments, $context),
                self::SEND_REPORT_EMAIL => $this->sendReportEmail($conversation, $arguments, $context),
                self::GET_PORTAL_HELP => $this->getPortalHelp($conversation, $arguments, $context),
                self::START_GUIDED_TOUR => $this->startGuidedTour($conversation, $arguments, $context),
                self::LIST_SPACE_BOOKINGS => $this->listSpaceBookings($conversation, $arguments),
                self::CHECK_SPACE_AVAILABILITY => $this->checkSpaceAvailability($conversation, $arguments),
                default => $this->failure(__('ai.tool.unknown_tool', ['tool' => $name])),
            };
        } catch (ValidationException $exception) {
            return $this->failure(collect($exception->errors())->flatten()->first() ?? __('ai.tool.failed'));
        } catch (Throwable $exception) {
            report($exception);

            return $this->failure(__('ai.tool.failed'));
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function checkAvailability(AiConversation $conversation, array $arguments): array
    {
        $hotel = $conversation->hotel;
        $data = $this->validate($arguments, [
            ...$this->dateRules(),
            'guests_count' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        [$checkIn, $checkOut] = $this->stay($hotel, $data);
        $nights = (int) $checkIn->diffInDays($checkOut);

        // The exact price of the stay, with seasonal rates, once per room type.
        $prices = [];

        $options = $this->availability->availableRooms($checkIn, $checkOut)
            ->filter(fn (Room $room): bool => (int) $room->hotel_id === (int) $hotel->id)
            ->filter(fn (Room $room): bool => $room->roomType->is_active && $room->roomType->max_guests >= (int) $data['guests_count'])
            ->take(self::MAX_OPTIONS)
            ->map(function (Room $room) use (&$prices, $hotel, $checkIn, $checkOut, $nights): array {
                $price = $prices[$room->room_type_id] ??= $this->pricing->calculate($room->roomType, $checkIn, $checkOut);

                return [
                    'room_id' => $room->id,
                    'room_name' => $room->name,
                    'room_type' => $room->roomType->name,
                    'description' => $room->roomType->description,
                    'max_guests' => $room->roomType->max_guests,
                    'nights' => $nights,
                    'base_nightly_rate' => $price->baseRate,
                    'average_nightly_rate' => $price->averageNightlyRate,
                    'total' => $price->totalAmount,
                    'total_formatted' => $this->money($hotel, $price->totalAmount),
                    'has_seasonal_rates' => $price->hasSeasonalRates,
                    'applied_seasons' => $price->appliedSeasons,
                ];
            })
            ->values()
            ->all();

        return [
            'ok' => true,
            'check_in_date' => $checkIn->format('d/m/Y'),
            'check_out_date' => $checkOut->format('d/m/Y'),
            'nights' => $nights,
            'guests_count' => (int) $data['guests_count'],
            'currency' => $hotel->currency,
            'options' => $options,
            ...($options === [] ? ['message' => __('ai.tool.no_rooms')] : []),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function createPendingReservation(AiConversation $conversation, array $arguments): array
    {
        $hotel = $conversation->hotel;

        if (is_string($arguments['guest_email'] ?? null)) {
            $arguments['guest_email'] = trim($arguments['guest_email']);
        }

        $data = $this->validate($arguments, [
            ...$this->dateRules(),
            'room_id' => ['required', 'integer'],
            'guest_first_name' => ['required', 'string', 'max:100'],
            'guest_last_name' => ['required', 'string', 'max:100'],
            'guest_phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+().\-\s]+$/'],
            'guest_email' => ['nullable', 'string', 'max:255', 'email:rfc'],
            'adults' => ['required', 'integer', 'min:1', 'max:20'],
            'children' => ['nullable', 'integer', 'min:0', 'max:20'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        [$checkIn, $checkOut] = $this->stay($hotel, $data);

        $room = Room::query()->with('roomType')->where('hotel_id', $hotel->id)->find($data['room_id']);

        if ($room === null) {
            return $this->failure(__('ai.tool.room_not_found'));
        }

        $adults = (int) $data['adults'];
        $children = (int) ($data['children'] ?? 0);

        if ($adults + $children > $room->roomType->max_guests) {
            return $this->failure(__('ai.tool.over_capacity', ['room' => $room->name, 'max' => $room->roomType->max_guests]));
        }

        $reservation = DB::transaction(function () use ($conversation, $hotel, $room, $data, $checkIn, $checkOut, $adults, $children) {
            $guest = $this->findOrCreateGuest->handle($hotel, trim($data['guest_first_name']), trim($data['guest_last_name']), $data['guest_phone'], $data['guest_email'] ?? null);

            return $this->createReservation->handle([
                'room_id' => $room->id,
                'guest_id' => $guest->id,
                'check_in_date' => $checkIn->toDateString(),
                'check_out_date' => $checkOut->toDateString(),
                'adults' => $adults,
                'children' => $children,
                'source' => $conversation->channel->reservationSource(),
                'origin' => $conversation->channel->bookingSource(),
                'status' => ReservationStatus::Pending,
                'notes' => trim($this->reservationNote($conversation)."\n".trim((string) ($data['notes'] ?? ''))),
            ]);
        });

        // The guest on the other side of a chat is the one who booked; in the team's assistant they are not.
        if (! $conversation->isInternal()) {
            $conversation->forceFill([
                'guest_name' => $reservation->guest->full_name,
                'guest_phone' => $reservation->guest->phone,
            ])->save();
        }

        $total = (float) $reservation->total_amount;
        $balance = $total - (float) $reservation->paid_amount;
        $price = $this->pricing->calculate($room->roomType, $checkIn, $checkOut);

        return [
            'ok' => true,
            'reservation_code' => $reservation->code,
            'status' => $reservation->status->label(),
            'room_name' => $room->name,
            'room_type' => $room->roomType->name,
            'check_in_date' => $checkIn->format('d/m/Y'),
            'check_out_date' => $checkOut->format('d/m/Y'),
            'nights' => $reservation->nights,
            'currency' => $hotel->currency,
            'total' => $total,
            'total_formatted' => $this->money($hotel, $total),
            'has_seasonal_rates' => $price->hasSeasonalRates,
            'applied_seasons' => $price->appliedSeasons,
            'balance' => $balance,
            'balance_formatted' => $this->money($hotel, $balance),
            'message' => __('ai.tool.reservation_pending'),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function getRoomsStatus(AiConversation $conversation, array $arguments): array
    {
        $data = $this->validate($arguments, [
            'filter' => ['nullable', 'string', Rule::in(AiHotelOperations::ROOM_FILTERS)],
        ], ['filter.in' => __('ai.tool.invalid_option', ['attribute' => 'filter', 'values' => implode(', ', AiHotelOperations::ROOM_FILTERS)])]);

        return $this->operations->roomsStatus($conversation->hotel, $data['filter'] ?? 'all');
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function searchGuests(AiConversation $conversation, array $arguments): array
    {
        if (is_string($arguments['query'] ?? null)) {
            $arguments['query'] = trim($arguments['query']);
        }

        $data = $this->validate($arguments, [
            'query' => ['required', 'string', 'min:2', 'max:100'],
        ], ['query.min' => __('ai.tool.query_too_short')]);

        return $this->operations->searchGuests($conversation->hotel, $data['query']);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function checkSupplies(AiConversation $conversation, array $arguments): array
    {
        $categories = array_column(SupplyCategory::cases(), 'value');

        $data = $this->validate($arguments, [
            'status' => ['nullable', 'string', Rule::in(AiHotelOperations::SUPPLY_STATUS_FILTERS)],
            'category' => ['nullable', 'string', Rule::in($categories)],
        ], [
            'status.in' => __('ai.tool.invalid_option', ['attribute' => 'status', 'values' => implode(', ', AiHotelOperations::SUPPLY_STATUS_FILTERS)]),
            'category.in' => __('ai.tool.invalid_option', ['attribute' => 'category', 'values' => implode(', ', $categories)]),
        ]);

        return $this->operations->supplies($conversation->hotel, $data['status'] ?? 'all', $data['category'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function listSpaceBookings(AiConversation $conversation, array $arguments): array
    {
        try {
            $tool = new ListSpaceBookings;

            return $tool->execute($conversation->hotel, $arguments);
        } catch (ValidationException $exception) {
            return $this->failure(collect($exception->errors())->flatten()->first() ?? __('ai.tool.failed'));
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function checkSpaceAvailability(AiConversation $conversation, array $arguments): array
    {
        try {
            $tool = new CheckSpaceAvailability;
            $isGuestMode = ! $conversation->isInternal();

            return $tool->execute($conversation->hotel, $arguments, $isGuestMode);
        } catch (ValidationException $exception) {
            return $this->failure(collect($exception->errors())->flatten()->first() ?? __('ai.tool.failed'));
        }
    }

    /**
     * The step-by-step guide of one module of the portal, read from the portal guide file.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function getPortalHelp(AiConversation $conversation, array $arguments, AiToolContext $context): array
    {
        $data = $this->validate($arguments, ['topic' => ['required', 'string']]);
        $topic = trim($data['topic']);

        // Not one of the topics: the model gets the index of the guide to choose again.
        if (! in_array($topic, $this->guide->availableTopics(), true)) {
            return [...$this->failure(__('ai.tool.unknown_topic', ['topic' => $topic])), 'index' => $this->guide->getSection($topic)];
        }

        $guide = $this->guide->getSection($topic);

        if ($guide === null) {
            return $this->failure(__('ai.tool.portal_guide_unavailable'));
        }

        $message = __('ai.tool.portal_help_hint');

        // When the topic has a guided tour the person can use, the model is told to start it right after explaining.
        $tour = $this->tourToOffer($conversation, $topic, $context);

        if ($tour !== null) {
            $message .= ' '.__('ai.tool.portal_help_tour_hint', ['task' => $this->tours->task($tour), 'tour' => $tour]);
        }

        return [
            'ok' => true,
            'topic' => $topic,
            'guide' => $guide,
            'message' => $message,
            ...($tour === null ? [] : ['guided_tour' => $tour]),
        ];
    }

    /**
     * The guided tour that goes with a guide topic, only when this chat can run it and the person's role can use it.
     */
    private function tourToOffer(AiConversation $conversation, string $topic, AiToolContext $context): ?string
    {
        $tour = $this->tours->forTopic($topic);
        $user = $context->user;

        if ($tour === null || ! $context->canNavigate || $user === null || (int) $user->hotel_id !== (int) $conversation->hotel_id) {
            return null;
        }

        if (! in_array(self::START_GUIDED_TOUR, $this->availableTools($conversation), true) || ! $this->tours->canStart($user, $tour)) {
            return null;
        }

        return $tour;
    }

    /**
     * Start a guided tour in the browser for the person writing. The tool only records a `start_tour` action:
     * the widget opens the page and runs the tour. The same rules as opening the section apply.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function startGuidedTour(AiConversation $conversation, array $arguments, AiToolContext $context): array
    {
        $tourIds = $this->tours->ids();
        $data = $this->validate($arguments, [
            'tour_id' => ['required', 'string', Rule::in($tourIds)],
        ], ['tour_id.in' => __('ai.tool.invalid_option', ['attribute' => 'tour_id', 'values' => implode(', ', $tourIds)])]);

        $user = $context->user;

        if (! $context->canNavigate) {
            return $this->failure(__('ai.tool.tour_unavailable'));
        }

        if ($user === null || (int) $user->hotel_id !== (int) $conversation->hotel_id || ! $this->tours->canStart($user, $data['tour_id'])) {
            return $this->failure(__('ai.tool.tour_forbidden'));
        }

        $url = $this->tours->url($data['tour_id']);
        $section = $this->tours->label($data['tour_id']);
        $context->clientActions[] = ['type' => 'start_tour', 'tour_id' => $data['tour_id'], 'url' => $url];

        return [
            'ok' => true,
            'tour_id' => $data['tour_id'],
            'section' => $section,
            'url' => $url,
            'message' => __('ai.tool.tour_started', ['section' => $section]),
        ];
    }

    /**
     * Open a section of the panel for the person writing. The tool only records a `navigate` action: the browser follows it.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function navigateToSection(AiConversation $conversation, array $arguments, AiToolContext $context): array
    {
        $sections = $this->navigation->keys();
        $data = $this->validate($arguments, [
            'section' => ['required', 'string', Rule::in($sections)],
        ], ['section.in' => __('ai.tool.invalid_option', ['attribute' => 'section', 'values' => implode(', ', $sections)])]);

        $user = $context->user;

        if (! $context->canNavigate) {
            return $this->failure(__('ai.tool.navigation_unavailable'));
        }

        if ($user === null || (int) $user->hotel_id !== (int) $conversation->hotel_id || ! $this->navigation->canOpen($user, $data['section'])) {
            return $this->failure(__('ai.tool.navigation_forbidden'));
        }

        $label = $this->navigation->label($data['section']);
        $url = $this->navigation->url($data['section']);
        $context->clientActions[] = ['type' => 'navigate', 'url' => $url, 'label' => $label];

        return [
            'ok' => true,
            'section' => $data['section'],
            'label' => $label,
            'url' => $url,
            'message' => __('ai.tool.navigating', ['section' => $label]),
        ];
    }

    /**
     * Email one of the hotel's structured reports. The content is built here from the hotel's data, never from model text,
     * and a single report goes out per message of the user.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function sendReportEmail(AiConversation $conversation, array $arguments, AiToolContext $context): array
    {
        if (is_string($arguments['recipient_email'] ?? null)) {
            $arguments['recipient_email'] = trim($arguments['recipient_email']);
        }

        $reportTypes = array_column(HotelReportType::cases(), 'value');
        $data = $this->validate($arguments, [
            'recipient_email' => ['required', 'string', 'max:254', 'email:rfc,strict'],
            'report_type' => ['required', 'string', Rule::in($reportTypes)],
        ], [
            'report_type.in' => __('ai.tool.invalid_option', ['attribute' => 'report_type', 'values' => implode(', ', $reportTypes)]),
        ]);

        $type = HotelReportType::from($data['report_type']);
        $user = $context->user;

        if ($user === null || (int) $user->hotel_id !== (int) $conversation->hotel_id || ! $this->canSendReport($user, $type)) {
            return $this->failure(__('ai.tool.report_forbidden', ['report' => $type->label()]));
        }

        if ($context->reportEmailsSent >= 1) {
            return $this->failure(__('ai.tool.report_limit'));
        }

        $hotel = $conversation->hotel;
        $userKey = self::reportEmailUserKey($user->id);
        $hotelKey = self::reportEmailHotelKey($hotel->id);

        // Nothing is counted yet: a request refused here, or one that failed validation or permissions above, never uses up the quota.
        if ($limited = $this->reportEmailLimitMessage($userKey, $hotelKey)) {
            return $this->failure($limited);
        }

        $context->reportEmailsSent++;

        try {
            Mail::to($data['recipient_email'])->send(new HotelReportMail($hotel, $type, $user, $this->reports->build($hotel, $type)));
        } catch (Throwable $exception) {
            // Usually the mail server is not configured or is down. The recipient is left out of the log on purpose.
            Log::error('The AI assistant could not send a report email.', [
                'hotel_id' => $hotel->id,
                'user_id' => $user->id,
                'report_type' => $type->value,
                'exception' => $exception,
            ]);

            return $this->failure(__('ai.tool.report_failed'));
        }

        // Only a report that really went out counts against the limits.
        RateLimiter::hit($userKey, self::REPORT_EMAILS_USER_DECAY);
        RateLimiter::hit($hotelKey, self::REPORT_EMAILS_HOTEL_DECAY);

        return [
            'ok' => true,
            'report_type' => $type->value,
            'report_label' => $type->label(),
            'recipient_email' => $data['recipient_email'],
            'message' => __('ai.tool.report_sent', ['report' => $type->label(), 'email' => $data['recipient_email']]),
        ];
    }

    public static function reportEmailUserKey(int $userId): string
    {
        return "ai-report-email:user:{$userId}";
    }

    public static function reportEmailHotelKey(int $hotelId): string
    {
        return "ai-report-email:hotel:{$hotelId}";
    }

    /**
     * The message for the model when the person or the hotel has used up their report emails, with how long is left
     * until the next one (the longest wait when both are used up). Null while both have room.
     */
    private function reportEmailLimitMessage(string $userKey, string $hotelKey): ?string
    {
        $userBlocked = RateLimiter::tooManyAttempts($userKey, self::REPORT_EMAILS_PER_USER);
        $hotelBlocked = RateLimiter::tooManyAttempts($hotelKey, self::REPORT_EMAILS_PER_HOTEL);

        if (! $userBlocked && ! $hotelBlocked) {
            return null;
        }

        $userWait = $userBlocked ? RateLimiter::availableIn($userKey) : 0;
        $hotelWait = $hotelBlocked ? RateLimiter::availableIn($hotelKey) : 0;

        return $hotelWait > $userWait
            ? __('ai.tool.report_hotel_limit', ['max' => self::REPORT_EMAILS_PER_HOTEL, 'wait' => $this->waitText($hotelWait)])
            : __('ai.tool.report_user_limit', ['max' => self::REPORT_EMAILS_PER_USER, 'wait' => $this->waitText($userWait)]);
    }

    /**
     * An approximate wait for people, always rounded up: "menos de un minuto", "35 minutos", "3 horas".
     */
    private function waitText(int $seconds): string
    {
        if ($seconds <= 60) {
            return __('ai.tool.wait.less_than_a_minute');
        }

        return $seconds < 3600
            ? trans_choice('ai.tool.wait.minutes', (int) ceil($seconds / 60))
            : trans_choice('ai.tool.wait.hours', (int) ceil($seconds / 3600));
    }

    private function canSendReport(User $user, HotelReportType $type): bool
    {
        if ($user->role === null) {
            return false;
        }

        foreach ($type->requiredPermissions() as $permission) {
            if (! $user->can($permission->value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function handoffToHuman(AiConversation $conversation): array
    {
        $conversation->forceFill(['status' => AiConversationStatus::HandedOff])->save();

        return ['ok' => true, 'message' => __('ai.tool.handed_off')];
    }

    private function reservationNote(AiConversation $conversation): string
    {
        return $conversation->isInternal()
            ? __('ai.reservation_note_assistant')
            : __('ai.reservation_note', ['channel' => $conversation->channel->label()]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function dateRules(): array
    {
        return [
            'check_in_date' => ['required', 'date_format:Y-m-d'],
            'check_out_date' => ['required', 'date_format:Y-m-d', 'after:check_in_date'],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, array<int, mixed>>  $rules
     * @param  array<string, string>  $messages  Messages for specific `attribute.rule` pairs.
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validate(array $arguments, array $rules, array $messages = []): array
    {
        return Validator::make($arguments, $rules, [...$this->messages(), ...$messages], $this->attributes())->validate();
    }

    /**
     * The dates of the stay, checked against the hotel's own calendar.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     *
     * @throws ValidationException
     */
    private function stay(Hotel $hotel, array $data): array
    {
        $checkIn = CarbonImmutable::createFromFormat('!Y-m-d', $data['check_in_date']);
        $checkOut = CarbonImmutable::createFromFormat('!Y-m-d', $data['check_out_date']);
        $today = $hotel->today();

        // Compare calendar dates: the hotel's day can start at a different instant than the app's time zone.
        if ($checkIn->toDateString() < $today->toDateString()) {
            throw ValidationException::withMessages(['check_in_date' => __('ai.tool.past_date', ['today' => $today->format('d/m/Y')])]);
        }

        if ($checkIn->diffInDays($checkOut) > self::MAX_NIGHTS) {
            throw ValidationException::withMessages(['check_out_date' => __('ai.tool.max_stay', ['nights' => self::MAX_NIGHTS])]);
        }

        return [$checkIn, $checkOut];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return collect(__('ai.tool.messages'))
            ->mapWithKeys(fn (string $message, string $rule): array => [$rule => $message])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return [
            ...__('ai.tool.dates'),
            'guests_count' => 'guests_count',
            'filter' => 'filter',
            'status' => 'status',
            'category' => 'category',
            'query' => 'query',
            'section' => 'section',
            'recipient_email' => 'recipient_email',
            'report_type' => 'report_type',
            'topic' => 'topic',
            'guest_email' => 'guest_email',
            'tour_id' => 'tour_id',
        ];
    }

    private function money(Hotel $hotel, float $amount): string
    {
        return '$'.number_format($amount, 2).' '.$hotel->currency;
    }

    /**
     * @return array{ok: false, error: string}
     */
    private function failure(string $message): array
    {
        return ['ok' => false, 'error' => $message];
    }
}
