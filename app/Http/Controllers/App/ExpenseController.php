<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Expenses\RecordExpenseAction;
use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Concerns\ParsesDateRange;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreExpenseRequest;
use App\Http\Requests\App\UpdateExpenseRequest;
use App\Http\Resources\ExpenseResource;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Operating expenses. Owners and managers only (`can:manage_expenses`); `{expense}` resolves
 * through the hotel scope, so another hotel's expense is a 404.
 */
class ExpenseController extends Controller
{
    use ParsesDateRange;

    private const PER_PAGE = 15;

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $today = $user->hotel->today();
        [$from, $to] = $this->dateRange($request, $today->startOfMonth(), $today);

        $category = ExpenseCategory::tryFrom((string) $request->query('category', ''));
        $method = PaymentMethod::tryFrom((string) $request->query('method', ''));
        $search = trim((string) $request->query('search', ''));

        $period = fn () => Expense::query()->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()]);

        $expenses = $period()
            ->with('user')
            ->when($category !== null, fn (Builder $query) => $query->where('category', $category))
            ->when($method !== null, fn (Builder $query) => $query->where('method', $method))
            ->when($search !== '', fn (Builder $query) => $query->where(
                fn (Builder $query) => $query->where('description', 'like', '%'.$search.'%')->orWhere('reference', 'like', '%'.$search.'%'),
            ))
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('App/Expenses/Index', [
            'today' => $today->toDateString(),
            // The summary covers the whole period; the other filters only narrow the table.
            'summary' => $this->summary($period()->toBase()->selectRaw('category, count(*) as movements, sum(amount) as total')->groupBy('category')->get()),
            'expenses' => ExpenseResource::collection($expenses)->resolve($request),
            'pagination' => [
                'current_page' => $expenses->currentPage(),
                'last_page' => $expenses->lastPage(),
                'per_page' => $expenses->perPage(),
                'total' => $expenses->total(),
                'from' => $expenses->firstItem(),
                'to' => $expenses->lastItem(),
            ],
            'categories' => ExpenseCategory::options(),
            'methods' => PaymentMethod::options(),
            'filters' => [
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
                'category' => $category?->value,
                'method' => $method?->value,
                'search' => $search,
            ],
        ]);
    }

    public function store(StoreExpenseRequest $request, RecordExpenseAction $recordExpense): RedirectResponse
    {
        $expense = $recordExpense->handle($request->user(), $request->validated());

        return back(fallback: route('app.expenses.index'))
            ->with('success', __('expenses.created', ['description' => $expense->description, 'amount' => $this->money($expense)]));
    }

    public function update(UpdateExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $expense->update($request->validated());

        return back(fallback: route('app.expenses.index'))
            ->with('success', __('expenses.updated', ['description' => $expense->description]));
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $expense->delete();

        return back(fallback: route('app.expenses.index'))
            ->with('success', __('expenses.deleted', ['description' => $expense->description, 'amount' => $this->money($expense)]));
    }

    /**
     * Total of the period and the categories with spending, the biggest first.
     *
     * @param  Collection<int, object>  $rows
     * @return array{total: float, count: int, by_category: list<array{category: string, label: string, icon: string, color: string, amount: float}>}
     */
    private function summary($rows): array
    {
        $byCategory = [];

        foreach ($rows as $row) {
            $category = ExpenseCategory::from($row->category);

            $byCategory[] = [
                'category' => $category->value,
                'label' => $category->label(),
                'icon' => $category->icon(),
                'color' => $category->color(),
                'amount' => round((float) $row->total, 2),
            ];
        }

        usort($byCategory, fn (array $a, array $b): int => $b['amount'] <=> $a['amount']);

        return [
            'total' => round(array_sum(array_column($byCategory, 'amount')), 2),
            'count' => (int) $rows->sum('movements'),
            'by_category' => $byCategory,
        ];
    }

    private function money(Expense $expense): string
    {
        return '$'.number_format((float) $expense->amount, 2).' MXN';
    }
}
