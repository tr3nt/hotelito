<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Payments\DeletePaymentAction;
use App\Actions\Payments\RecordPaymentAction;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StorePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\CashSummaryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request, CashSummaryService $cashSummary): Response
    {
        /** @var User $user */
        $user = $request->user();
        $hotel = $user->hotel;
        $today = $hotel->today();

        [$from, $to] = $this->dateRange($request, $today);

        $method = PaymentMethod::tryFrom((string) $request->query('method', ''));
        $type = PaymentType::tryFrom((string) $request->query('type', ''));
        $search = trim((string) $request->query('search', ''));

        [$start, $end] = $cashSummary->boundaries($hotel, $from, $to);

        $payments = Payment::query()
            ->with(['reservation.guest', 'user'])
            ->whereBetween('paid_at', [$start, $end])
            ->when($method !== null, fn (Builder $query) => $query->where('method', $method))
            ->when($type !== null, fn (Builder $query) => $query->where('type', $type))
            ->when($search !== '', fn (Builder $query) => $this->applySearch($query, $search))
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('App/Payments/Index', [
            'today' => $today->toDateString(),
            // The cut covers the whole period; the other filters only narrow the movements table.
            'summary' => $cashSummary->summary($hotel, $from, $to),
            'payments' => PaymentResource::collection($payments)->resolve($request),
            'pagination' => [
                'current_page' => $payments->currentPage(),
                'last_page' => $payments->lastPage(),
                'per_page' => $payments->perPage(),
                'total' => $payments->total(),
                'from' => $payments->firstItem(),
                'to' => $payments->lastItem(),
            ],
            'methods' => PaymentMethod::options(),
            'types' => PaymentType::options(),
            'filters' => [
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
                'method' => $method?->value,
                'type' => $type?->value,
                'search' => $search,
            ],
        ]);
    }

    public function store(StorePaymentRequest $request, Reservation $reservation, RecordPaymentAction $recordPayment): RedirectResponse
    {
        $payment = $recordPayment->handle($reservation, $request->validated());

        return back(fallback: route('app.payments.index'))
            ->with('success', __('payments.'.$payment->type->value.'_recorded', [
                'amount' => '$'.number_format((float) $payment->amount, 2).' MXN',
                'code' => $reservation->code,
            ]));
    }

    public function destroy(Payment $payment, DeletePaymentAction $deletePayment): RedirectResponse
    {
        $payment->loadMissing('reservation');

        $deletePayment->handle($payment);

        return back(fallback: route('app.payments.index'))
            ->with('success', __('payments.payment_deleted', [
                'amount' => '$'.number_format((float) $payment->amount, 2).' MXN',
                'code' => $payment->reservation->code,
            ]));
    }

    /**
     * Range of the cut from `date_from` and `date_to`. Invalid or missing dates mean today.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function dateRange(Request $request, CarbonImmutable $today): array
    {
        $from = $this->parseDate($request->query('date_from')) ?? $today;
        $to = $this->parseDate($request->query('date_to')) ?? $from;

        return $to->lessThan($from) ? [$to, $from] : [$from, $to];
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (is_string($value) && CarbonImmutable::canBeCreatedFromFormat($value, 'Y-m-d')) {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value);
        }

        return null;
    }

    /**
     * Match the reference, the reservation code or the guest of the reservation.
     *
     * @param  Builder<Payment>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        $query->where(function (Builder $query) use ($search): void {
            $query->where('reference', 'like', '%'.$search.'%')
                ->orWhereHas('reservation', function (Builder $reservations) use ($search): void {
                    $reservations->where('code', 'like', '%'.$search.'%')
                        ->orWhereHas('guest', fn (Builder $guests) => $guests->withTrashed()->search($search));
                });
        });
    }
}
