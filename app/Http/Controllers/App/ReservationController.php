<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Reservations\CheckRoomAvailabilityAction;
use App\Actions\Reservations\CreateReservationAction;
use App\Actions\Reservations\TransitionReservationStatusAction;
use App\Actions\Reservations\UpdateReservationAction;
use App\Enums\ChargeCategory;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\AvailableRoomsRequest;
use App\Http\Requests\App\StoreReservationRequest;
use App\Http\Requests\App\UpdateReservationInvoiceRequest;
use App\Http\Requests\App\UpdateReservationRequest;
use App\Http\Requests\App\UpdateReservationStatusRequest;
use App\Http\Resources\AvailableRoomResource;
use App\Http\Resources\ReservationResource;
use App\Http\Resources\RoomResource;
use App\Http\Resources\SpaceBookingCalendarResource;
use App\Http\Resources\SpaceResource;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\Space;
use App\Models\SpaceBooking;
use App\Models\User;
use App\Services\Pricing\RoomPricingService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\Inertia;
use Inertia\Response;

class ReservationController extends Controller
{
    private const CALENDAR_DAYS = 14;

    private const CALENDAR_DAYS_BEFORE_TODAY = 2;

    private const PER_PAGE = 15;

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $hotel = $user->hotel;
        $today = $hotel->today();

        $start = $this->calendarStart($request, $today);
        $end = $start->addDays(self::CALENDAR_DAYS);

        $status = ReservationStatus::tryFrom((string) $request->query('status', ''));
        $invoiceStatus = InvoiceStatus::tryFrom((string) $request->query('invoice_status', ''));
        $search = trim((string) $request->query('search', ''));

        $rooms = Room::query()
            ->with('roomType')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $calendarReservations = Reservation::query()
            ->with(['guest', 'room.roomType', 'cfdiInvoice', 'payments' => $this->latestPaymentsFirst(), 'charges' => $this->latestChargesFirst()])
            ->whereIn('status', ReservationStatus::calendarStatuses())
            ->overlapping($start, $end)
            ->orderBy('check_in_date')
            ->get();

        $reservations = Reservation::query()
            ->with(['guest', 'room.roomType', 'cfdiInvoice', 'payments' => $this->latestPaymentsFirst(), 'charges' => $this->latestChargesFirst()])
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($invoiceStatus !== null, fn (Builder $query) => $query->where('invoice_status', $invoiceStatus))
            ->when($search !== '', fn (Builder $query) => $this->applySearch($query, $search))
            ->orderByDesc('check_in_date')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Space bookings calendar data: only load if the hotel has active spaces
        $calendarSpaces = [];
        $calendarSpaceBookings = [];

        if ($hotel->spaces()->exists()) {
            $calendarSpaces = Space::query()
                ->with('spaceType')
                ->where('is_active', true)
                ->orderBy('name')
                ->get();

            $calendarSpaceBookings = SpaceBooking::query()
                ->with(['space.spaceType'])
                ->withSum('payments', 'amount')
                ->where('status', '!=', 'cancelled')
                ->whereBetween('event_date', [$start->toDateString(), $end->toDateString()])
                ->orderBy('event_date')
                ->orderBy('start_time')
                ->get();
        }

        return Inertia::render('App/Reservations/Index', [
            'today' => $today->toDateString(),
            // Letterhead of the printable statement of account.
            'hotelContact' => [
                'name' => $hotel->name,
                'address' => $hotel->address,
                'city' => $hotel->city,
                'state' => $hotel->state,
                'phone' => $hotel->phone,
                'whatsapp' => $hotel->whatsapp,
                'email' => $hotel->email,
            ],
            'calendar' => [
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'days' => self::CALENDAR_DAYS,
                'default_start_date' => $today->subDays(self::CALENDAR_DAYS_BEFORE_TODAY)->toDateString(),
            ],
            'rooms' => RoomResource::collection($rooms)->resolve($request),
            'calendarReservations' => ReservationResource::collection($calendarReservations)->resolve($request),
            'reservations' => ReservationResource::collection($reservations)->resolve($request),
            'pagination' => [
                'current_page' => $reservations->currentPage(),
                'last_page' => $reservations->lastPage(),
                'per_page' => $reservations->perPage(),
                'total' => $reservations->total(),
                'from' => $reservations->firstItem(),
                'to' => $reservations->lastItem(),
            ],
            'statuses' => ReservationStatus::options(),
            'sources' => ReservationSource::options(),
            'paymentMethods' => PaymentMethod::options(),
            'chargeCategories' => ChargeCategory::options(),
            'paymentTypes' => PaymentType::options(),
            'invoiceStatuses' => InvoiceStatus::options(),
            'calendarSpaces' => SpaceResource::collection($calendarSpaces)->resolve($request),
            'calendarSpaceBookings' => SpaceBookingCalendarResource::collection($calendarSpaceBookings)->resolve($request),
            'filters' => [
                'view' => match ($request->query('view')) {
                    'list' => 'list',
                    'events' => 'events',
                    default => 'calendar',
                },
                'status' => $status?->value,
                'invoice_status' => $invoiceStatus?->value,
                'search' => $search,
            ],
        ]);
    }

    /**
     * JSON list of the rooms that are free for the whole stay, with their base rate.
     */
    public function availableRooms(AvailableRoomsRequest $request, CheckRoomAvailabilityAction $availability, RoomPricingService $pricing): AnonymousResourceCollection
    {
        $checkIn = CarbonImmutable::createFromFormat('!Y-m-d', $request->string('check_in_date')->toString());
        $checkOut = CarbonImmutable::createFromFormat('!Y-m-d', $request->string('check_out_date')->toString());

        $rooms = $availability->availableRooms($checkIn, $checkOut, $request->integer('ignore_reservation_id') ?: null);

        // One price per room type, calculated night by night with the seasonal rates.
        $prices = [];

        foreach ($rooms as $room) {
            $prices[$room->room_type_id] ??= $pricing->calculate($room->roomType, $checkIn, $checkOut);
            $room->setAttribute('stay_price', $prices[$room->room_type_id]);
        }

        return AvailableRoomResource::collection($rooms);
    }

    public function store(StoreReservationRequest $request, CreateReservationAction $createReservation): RedirectResponse
    {
        $reservation = $createReservation->handle($request->validated());

        return back(fallback: route('app.reservations.index'))
            ->with('success', __('reservations.reservation_created', [
                'code' => $reservation->code,
                'guest' => $reservation->guest->full_name,
            ]));
    }

    public function update(
        UpdateReservationRequest $request,
        Reservation $reservation,
        UpdateReservationAction $updateReservation,
    ): RedirectResponse {
        $reservation = $updateReservation->handle($reservation, $request->validated());

        return back(fallback: route('app.reservations.index'))
            ->with('success', __('reservations.reservation_updated', ['code' => $reservation->code]));
    }

    public function updateStatus(
        UpdateReservationStatusRequest $request,
        Reservation $reservation,
        TransitionReservationStatusAction $transition,
    ): RedirectResponse {
        $status = $request->enum('status', ReservationStatus::class);

        $reservation = $transition->handle($reservation, $status);

        return back(fallback: route('app.reservations.index'))
            ->with('success', __('reservations.status_'.$status->value, [
                'code' => $reservation->code,
                'guest' => $reservation->guest->full_name,
                'room' => $reservation->room->name,
            ]));
    }

    public function updateInvoice(
        UpdateReservationInvoiceRequest $request,
        Reservation $reservation,
    ): RedirectResponse {
        $data = $request->validated();

        // If marking as invoiced without a timestamp, set it now
        if ($data['invoice_status'] === InvoiceStatus::Invoiced->value && $reservation->invoiced_at === null) {
            $data['invoiced_at'] = now();
        }

        // If changing status to pending, clear the timestamp
        if ($data['invoice_status'] === InvoiceStatus::Pending->value) {
            $data['invoiced_at'] = null;
        }

        $reservation->update($data);

        return back(fallback: route('app.reservations.index'))
            ->with('success', __('reservations.invoice_updated', ['code' => $reservation->code]));
    }

    /**
     * Eager-load constraint: payments with their author, newest first.
     */
    private function latestPaymentsFirst(): Closure
    {
        return fn ($payments) => $payments->with('user')->orderByDesc('paid_at')->orderByDesc('id');
    }

    private function latestChargesFirst(): Closure
    {
        return fn ($charges) => $charges->with('user')->orderByDesc('charged_at')->orderByDesc('id');
    }

    /**
     * First day of the calendar: the `start_date` query value when valid, otherwise two days before today.
     */
    private function calendarStart(Request $request, CarbonImmutable $today): CarbonImmutable
    {
        $value = $request->query('start_date');

        if (is_string($value) && CarbonImmutable::canBeCreatedFromFormat($value, 'Y-m-d')) {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $value);

            if ($start->between($today->subYears(3), $today->addYears(3))) {
                return $start;
            }
        }

        return $today->subDays(self::CALENDAR_DAYS_BEFORE_TODAY);
    }

    /**
     * Match the reservation code or the guest (name, phone, email or document).
     *
     * @param  Builder<Reservation>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        $query->where(function (Builder $query) use ($search): void {
            $query->where('code', 'like', '%'.$search.'%')
                ->orWhereHas('guest', fn (Builder $guests) => $guests->withTrashed()->search($search));
        });
    }
}
