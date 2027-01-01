<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Budget;
use App\Models\Coa;
use App\Models\InstitutionSetting;
use App\Services\Budgets;
use App\Services\YearEnd;
use App\Support\Csv;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What the year was planned to bring in and cost, against what the books say. */
class BudgetController extends Controller
{
    public function index(Request $request): View|StreamedResponse
    {
        $request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']]);
        $year = $request->integer('year') ?: today()->year;
        $start = CarbonImmutable::create($year)->startOfYear();
        $end = CarbonImmutable::today()->min($start->endOfYear())->max($start);
        $branch = $request->filled('branch') ? Branch::findOrFail($request->integer('branch')) : null;
        // The plan is spread evenly over the days of the year, or of each month when the months were planned one by one.
        $elapsed = $start->isFuture() ? 0.0 : ($start->diffInDays($end->startOfDay()) + 1) / $start->daysInYear;

        $budgets = Budget::where('year', $year)->where('branch_id', $branch?->id ?? 0)->get()->keyBy('coa_id');
        $lines = fn ($query) => $query->whereHas('journal', fn ($journal) => $journal->where('status', 'Posted')->where(fn ($kind) => $kind->whereNull('reference_type')->orWhereNotIn('reference_type', YearEnd::TYPES))->whereDate('entry_date', '>=', $start)->whereDate('entry_date', '<=', $start->endOfYear())->when($branch, fn ($journal) => $journal->where('branch_id', $branch->id)));
        $rows = Coa::whereIn('type', ['Income', 'Expense'])
            ->withSum(['journalLines as debits' => $lines], 'debit')->withSum(['journalLines as credits' => $lines], 'credit')->orderBy('code')->get()
            ->filter(fn (Coa $account) => $account->is_active || $account->debits || $account->credits)
            ->map(function (Coa $account) use ($budgets, $elapsed, $end, $start): array {
                $income = $account->type === 'Income';
                $actual = round(($account->credits - $account->debits) * ($income ? 1 : -1), 2);
                $plan = $budgets->get($account->id);
                $budget = (float) $plan?->amount;
                $toDate = $plan?->months && ! $start->isFuture()
                    ? round(Budgets::planned($plan, $end->month - 1) + $plan->months[$end->month - 1] * $end->day / $end->daysInMonth, 2)
                    : round($budget * $elapsed, 2);

                return [
                    'account' => $account, 'budget' => $budget, 'months' => $plan?->months, 'to_date' => $toDate, 'actual' => $actual,
                    // Above zero is good news on both sides: more income, or less spent.
                    'better' => round(($actual - $toDate) * ($income ? 1 : -1), 2),
                ];
            });

        if ($request->query('export') === 'csv') {
            return Csv::download("budget-{$year}.csv", [
                ['Account', 'Type', 'Budget for the year', 'Budget to date', 'Actual', 'Better (worse)'],
                ...$rows->filter(fn (array $row) => $row['budget'] || $row['actual'])->map(fn (array $row) => [$row['account']->name, $row['account']->type, $row['budget'], $row['to_date'], $row['actual'], $row['better']])->values(),
            ]);
        }

        return view('accounting.budget', ['branch' => $branch, 'branches' => Branch::orderBy('name')->get(['id', 'name']), 'stops' => Budgets::stops((int) Tenant::currentId()), 'year' => $year, 'until' => $end, 'rows' => $rows->groupBy(fn (array $row) => $row['account']->type), 'elapsed' => $elapsed, 'hasBudget' => $budgets->isNotEmpty()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'amounts' => ['required', 'array'],
            'amounts.*' => ['nullable', 'numeric', 'min:0'],
            'branch' => ['nullable', Tenant::exists('branches')],
        ]);
        $branchId = (int) ($data['branch'] ?? 0);

        $accounts = Coa::whereIn('type', ['Income', 'Expense'])->whereIn('id', array_keys($data['amounts']))->pluck('id');

        DB::transaction(function () use ($data, $accounts, $branchId): void {
            foreach ($accounts as $id) {
                $amount = (float) ($data['amounts'][$id] ?? 0);
                $same = ['coa_id' => $id, 'year' => $data['year'], 'institution_id' => Tenant::currentId(), 'branch_id' => $branchId];
                $plan = Budget::where($same)->first();
                if ($amount <= 0) {
                    $plan?->delete();
                } elseif (! $plan || abs($plan->amount - $amount) >= 0.01) {
                    // A new total for the year takes the place of the plan by month.
                    Budget::updateOrCreate($same, ['amount' => $amount, 'months' => null]);
                }
            }
            if ($first = Budget::where('year', $data['year'])->first()) {
                AuditLog::record('UPDATE', $first, (string) $data['year'], "Budget for {$data['year']} saved");
            }
        });

        return redirect()->route('accounting.budget', array_filter(['year' => $data['year'], 'branch' => $branchId]))->with('success', "Budget for {$data['year']} saved.");
    }

    /** The twelve months of one account, for costs that do not come evenly. */
    public function months(Request $request, Coa $coa): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'], 'branch' => ['nullable', Tenant::exists('branches')],
            'months' => ['required', 'array', 'size:12'], 'months.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        abort_unless(in_array($coa->type, ['Income', 'Expense'], true), 422);
        $months = array_map('floatval', array_values($data['months']));
        $same = ['coa_id' => $coa->id, 'year' => $data['year'], 'institution_id' => $coa->institution_id, 'branch_id' => (int) ($data['branch'] ?? 0)];
        array_sum($months) > 0 ? Budget::updateOrCreate($same, ['amount' => array_sum($months), 'months' => $months]) : Budget::where($same)->delete();
        AuditLog::record('UPDATE', $coa, $coa->code, "Budget of {$coa->name} for {$data['year']}, by month: TZS ".number_format(array_sum($months)));

        return back()->with('success', $coa->name.' is planned month by month.');
    }

    public function rule(Request $request): RedirectResponse
    {
        $stops = $request->validate(['stop' => ['required', 'boolean']])['stop'];
        $institution = Tenant::institution();
        InstitutionSetting::setValue($institution->id, Budgets::STOP, $stops ? '1' : '0');
        AuditLog::record('UPDATE', $institution, $institution->code, $stops ? 'Costs above the budget are refused' : 'Costs above the budget are only pointed out');

        return back()->with('success', $stops ? 'A cost above its budget is now refused.' : 'A cost above its budget is recorded, and the system says so.');
    }
}
