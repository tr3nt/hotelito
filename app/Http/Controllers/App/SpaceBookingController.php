<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Spaces\CreateSpaceBookingAction;
use App\Actions\Spaces\UpdateSpaceBookingAction;
use App\Actions\Spaces\UpdateSpaceBookingStatusAction;
use App\Enums\PaymentMethod;
use App\Enums\SpaceBookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreSpaceBookingRequest;
use App\Http\Requests\App\UpdateSpaceBookingRequest;
use App\Http\Requests\App\UpdateSpaceBookingStatusRequest;
use App\Http\Resources\SpaceBookingCalendarResource;
use App\Http\Resources\SpaceBookingResource;
use App\Http\Resources\SpaceResource;
use App\Models\Space;
use App\Models\SpaceBooking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Events in the hotel's spaces: a list by month, and the booking, editing and status changes of each event.
 * Front desk work (owners, managers and receptionists); `{spaceBooking}` resolves through the hotel scope,
 * so another hotel's event is a 404.
 */
class SpaceBookingController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $today = $user->hotel->today();
        $month = $this->month($request, $today);
        $status = SpaceBookingStatus::tryFrom((string) $request->query('status', ''));
        $spaceId = $request->integer('space_id') ?: null;

        $bookings = SpaceBooking::query()
            ->with(['space', 'guest', 'creator', 'payments.receiver'])
            ->withSum('payments', 'amount')
            ->whereBetween('event_date', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()])
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($spaceId !== null, fn (Builder $query) => $query->where('space_id', $spaceId))
            ->orderBy('event_date')
            ->orderBy('start_time')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('App/SpaceBookings/Index', [
            'today' => $today->toDateString(),
            'bookings' => SpaceBookingResource::collection($bookings)->resolve($request),
            'pagination' => [
                'current_page' => $bookings->currentPage(),
                'last_page' => $bookings->lastPage(),
                'per_page' => $bookings->perPage(),
                'total' => $bookings->total(),
                'from' => $bookings->firstItem(),
                'to' => $bookings->lastItem(),
            ],
            'spaces' => SpaceResource::collection(Space::query()->orderBy('name')->get())->resolve($request),
            'statuses' => SpaceBookingStatus::options(),
            'methods' => PaymentMethod::options(),
            'filters' => [
                'month' => $month->format('Y-m'),
                'status' => $status?->value,
                'space_id' => $spaceId,
            ],
        ]);
    }

    public function store(StoreSpaceBookingRequest $request, CreateSpaceBookingAction $createBooking): RedirectResponse
    {
        $booking = $createBooking->handle($request->validated());

        return back(fallback: route('app.space-bookings.index'))
            ->with('success', __('spaces.booking_created', ['name' => $booking->event_name]));
    }

    public function update(UpdateSpaceBookingRequest $request, SpaceBooking $spaceBooking, UpdateSpaceBookingAction $updateBooking): RedirectResponse
    {
        $booking = $updateBooking->handle($spaceBooking, $request->validated());

        return back(fallback: route('app.space-bookings.index'))
            ->with('success', __('spaces.booking_updated', ['name' => $booking->event_name]));
    }

    public function updateStatus(UpdateSpaceBookingStatusRequest $request, SpaceBooking $spaceBooking, UpdateSpaceBookingStatusAction $updateStatus): RedirectResponse
    {
        $booking = $updateStatus->handle($spaceBooking, $request->enum('status', SpaceBookingStatus::class));

        return back(fallback: route('app.space-bookings.index'))
            ->with('success', __('spaces.status_updated', ['name' => $booking->event_name, 'status' => mb_strtolower($booking->status->label())]));
    }

    /**
     * JSON calendar data: active spaces and their events within a date range.
     * Returns lightweight space and booking data for the calendar view on the reservations page.
     */
    public function calendarData(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $hotel = $user->hotel;

        $start = $request->string('start')?->toString();
        $end = $request->string('end')?->toString();

        // Validate date format
        if (! $start || ! CarbonImmutable::canBeCreatedFromFormat($start, 'Y-m-d')) {
            return response()->json(['calendarSpaces' => [], 'calendarSpaceBookings' => []], 400);
        }

        if (! $end || ! CarbonImmutable::canBeCreatedFromFormat($end, 'Y-m-d')) {
            return response()->json(['calendarSpaces' => [], 'calendarSpaceBookings' => []], 400);
        }

        // If the hotel has no spaces, return empty arrays without queries.
        if (! $hotel->spaces()->exists()) {
            return response()->json(['calendarSpaces' => [], 'calendarSpaceBookings' => []]);
        }

        $startDate = CarbonImmutable::createFromFormat('!Y-m-d', $start);
        $endDate = CarbonImmutable::createFromFormat('!Y-m-d', $end);

        // Active spaces ordered by name
        $spaces = Space::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->with('spaceType')
            ->get();

        // Space bookings in date range, excluding cancelled, ordered by date and time
        $bookings = SpaceBooking::query()
            ->whereBetween('event_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->whereNot('status', SpaceBookingStatus::Cancelled)
            ->orderBy('event_date')
            ->orderBy('start_time')
            ->with('payments')
            ->withSum('payments', 'amount')
            ->get();

        return response()->json([
            'calendarSpaces' => SpaceResource::collection($spaces)->resolve($request),
            'calendarSpaceBookings' => SpaceBookingCalendarResource::collection($bookings)->resolve($request),
        ]);
    }

    /**
     * The month of the list from `month` (`2026-12`), the current one when it is missing or invalid.
     */
    private function month(Request $request, CarbonImmutable $today): CarbonImmutable
    {
        $month = $request->query('month');

        if (is_string($month) && CarbonImmutable::canBeCreatedFromFormat($month.'-01', 'Y-m-d')) {
            return CarbonImmutable::createFromFormat('!Y-m-d', $month.'-01');
        }

        return $today->startOfMonth();
    }
}
