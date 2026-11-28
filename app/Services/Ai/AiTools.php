<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Actions\Reservations\CheckRoomAvailabilityAction;
use App\Actions\Reservations\CreateReservationAction;
use App\Enums\AiConversationStatus;
use App\Enums\ReservationStatus;
use App\Models\AiConversation;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Room;
use App\Services\Pricing\RoomPricingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The tools the AI receptionist can call (OpenAI-compatible function calling).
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

    public const HANDOFF_TO_HUMAN = 'handoff_to_human';

    private const MAX_NIGHTS = 60;

    private const MAX_OPTIONS = 20;

    public function __construct(
        private CheckRoomAvailabilityAction $availability,
        private CreateReservationAction $createReservation,
        private RoomPricingService $pricing,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function definitions(): array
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
                    'description' => 'Crea una reserva pendiente de confirmación. Úsala solo cuando el cliente ya confirmó fechas, habitación, nombre completo y teléfono.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'room_id' => ['type' => 'integer', 'description' => 'El room_id de una opción devuelta por check_availability.'],
                            ...$dates,
                            'guest_first_name' => ['type' => 'string', 'description' => 'Nombre(s) del huésped.'],
                            'guest_last_name' => ['type' => 'string', 'description' => 'Apellido(s) del huésped.'],
                            'guest_phone' => ['type' => 'string', 'description' => 'Teléfono del huésped.'],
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
     * with a message in Spanish that the model can relay.
     *
     * @return array<string, mixed>
     */
    public function execute(AiConversation $conversation, string $name, ?string $rawArguments): array
    {
        $arguments = json_decode(($rawArguments === null || trim($rawArguments) === '') ? '{}' : $rawArguments, true);

        if (! is_array($arguments)) {
            return $this->failure(__('ai.tool.invalid_arguments'));
        }

        try {
            return match ($name) {
                self::CHECK_AVAILABILITY => $this->checkAvailability($conversation, $arguments),
                self::CREATE_PENDING_RESERVATION => $this->createPendingReservation($conversation, $arguments),
                self::HANDOFF_TO_HUMAN => $this->handoffToHuman($conversation),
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
        $data = $this->validate($arguments, [
            ...$this->dateRules(),
            'room_id' => ['required', 'integer'],
            'guest_first_name' => ['required', 'string', 'max:100'],
            'guest_last_name' => ['required', 'string', 'max:100'],
            'guest_phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+().\-\s]+$/'],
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
            $guest = $this->findOrCreateGuest($hotel, trim($data['guest_first_name']), trim($data['guest_last_name']), trim($data['guest_phone']));

            return $this->createReservation->handle([
                'room_id' => $room->id,
                'guest_id' => $guest->id,
                'check_in_date' => $checkIn->toDateString(),
                'check_out_date' => $checkOut->toDateString(),
                'adults' => $adults,
                'children' => $children,
                'source' => $conversation->channel->reservationSource(),
                'status' => ReservationStatus::Pending,
                'notes' => trim(__('ai.reservation_note', ['channel' => $conversation->channel->label()])."\n".trim((string) ($data['notes'] ?? ''))),
            ]);
        });

        $conversation->forceFill([
            'guest_name' => $reservation->guest->full_name,
            'guest_phone' => $reservation->guest->phone,
        ])->save();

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
     * @return array<string, mixed>
     */
    private function handoffToHuman(AiConversation $conversation): array
    {
        $conversation->forceFill(['status' => AiConversationStatus::HandedOff])->save();

        return ['ok' => true, 'message' => __('ai.tool.handed_off')];
    }

    /**
     * A guest is reused when the hotel already has someone with the same phone number (ignoring spaces and dashes).
     */
    private function findOrCreateGuest(Hotel $hotel, string $firstName, string $lastName, string $phone): Guest
    {
        $normalized = $this->normalizePhone($phone);

        $guest = Guest::query()
            ->where('hotel_id', $hotel->id)
            ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '.', ''), '(', ''), ')', '') = ?", [$normalized])
            ->first();

        if ($guest !== null) {
            return $guest;
        }

        $guest = new Guest([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'phone' => $phone,
        ]);
        $guest->hotel_id = $hotel->id;
        $guest->save();

        return $guest;
    }

    private function normalizePhone(string $phone): string
    {
        return str_replace([' ', '-', '.', '(', ')'], '', $phone);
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
     * @param  array<string, array<int, string>>  $rules
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validate(array $arguments, array $rules): array
    {
        return Validator::make($arguments, $rules, $this->messages(), $this->attributes())->validate();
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
