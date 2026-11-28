<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\PayFrequency;
use App\Enums\PaymentMethod;
use App\Enums\StaffPaymentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreEmployeeRequest;
use App\Http\Requests\App\UpdateEmployeeRequest;
use App\Http\Resources\EmployeeResource;
use App\Http\Resources\StaffPaymentResource;
use App\Models\Employee;
use App\Models\StaffPayment;
use App\Models\User;
use App\Services\StaffPaymentSummaryService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request, StaffPaymentSummaryService $summary): Response
    {
        /** @var User $user */
        $user = $request->user();
        $today = $user->hotel->today();

        [$from, $to] = $this->dateRange($request, $today);

        $employeeId = $request->integer('employee_id') ?: null;
        $type = StaffPaymentType::tryFrom((string) $request->query('type', ''));

        $employees = Employee::query()
            ->with('user')
            ->orderByDesc('is_active')
            ->orderBy('full_name')
            ->get();

        $payments = StaffPayment::query()
            ->with(['employee', 'user'])
            ->whereBetween('paid_at', [$from->toDateString(), $to->toDateString()])
            ->when($employeeId !== null, fn ($query) => $query->where('employee_id', $employeeId))
            ->when($type !== null, fn ($query) => $query->where('type', $type))
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('App/Staff/Index', [
            'today' => $today->toDateString(),
            'employees' => EmployeeResource::collection($employees)->resolve($request),
            'linkableUsers' => User::query()
                ->where('hotel_id', $user->hotel_id)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $member) => ['id' => $member->id, 'name' => $member->name])
                ->all(),
            // The summary covers the dates and the employee chosen; the type filter only narrows the table.
            'summary' => $summary->summary($from, $to, $employeeId),
            'payments' => StaffPaymentResource::collection($payments)->resolve($request),
            'pagination' => [
                'current_page' => $payments->currentPage(),
                'last_page' => $payments->lastPage(),
                'per_page' => $payments->perPage(),
                'total' => $payments->total(),
                'from' => $payments->firstItem(),
                'to' => $payments->lastItem(),
            ],
            'frequencies' => PayFrequency::options(),
            'paymentTypes' => StaffPaymentType::options(),
            'methods' => PaymentMethod::options(),
            'filters' => [
                'tab' => $request->query('tab') === 'payments' ? 'payments' : 'employees',
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
                'employee_id' => $employeeId,
                'type' => $type?->value,
            ],
        ]);
    }

    public function store(StoreEmployeeRequest $request): RedirectResponse
    {
        $employee = Employee::create($request->validated());

        return back(fallback: route('app.staff.index'))
            ->with('success', __('staff.employee_created', ['name' => $employee->full_name]));
    }

    public function update(UpdateEmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $employee->update($request->validated());

        return back(fallback: route('app.staff.index'))
            ->with('success', __('staff.employee_updated', ['name' => $employee->full_name]));
    }

    /**
     * Deactivating keeps the employee and every payment ever made to them.
     */
    public function toggleActive(Employee $employee): RedirectResponse
    {
        $employee->is_active = ! $employee->is_active;
        $employee->save();

        return back(fallback: route('app.staff.index'))
            ->with('success', __($employee->is_active ? 'staff.employee_activated' : 'staff.employee_deactivated', [
                'name' => $employee->full_name,
            ]));
    }

    /**
     * Range of the payments list from `date_from` and `date_to`. Without valid dates it is the hotel's current month.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function dateRange(Request $request, CarbonImmutable $today): array
    {
        $from = $this->parseDate($request->query('date_from'));
        $to = $this->parseDate($request->query('date_to'));

        if ($from === null && $to === null) {
            return [$today->startOfMonth(), $today->endOfMonth()->startOfDay()];
        }

        $from ??= $to;
        $to ??= $from;

        return $to->lessThan($from) ? [$to, $from] : [$from, $to];
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (is_string($value) && CarbonImmutable::canBeCreatedFromFormat($value, 'Y-m-d')) {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value);
        }

        return null;
    }
}
