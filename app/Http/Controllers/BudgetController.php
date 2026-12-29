<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\Coa;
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
        // The plan is spread evenly over the days of the year.
        $elapsed = $start->isFuture() ? 0.0 : ($start->diffInDays($end->startOfDay()) + 1) / $start->daysInYear;

        $budgets = Budget::where('year', $year)->pluck('amount', 'coa_id');
        $lines = fn ($query) => $query->whereHas('journal', fn ($journal) => $journal->where('status', 'Posted')->where(fn ($kind) => $kind->whereNull('reference_type')->orWhereNotIn('reference_type', YearEnd::TYPES))->whereDate('entry_date', '>=', $start)->whereDate('entry_date', '<=', $start->endOfYear()));
        $rows = Coa::whereIn('type', ['Income', 'Expense'])
            ->withSum(['journalLines as debits' => $lines], 'debit')->withSum(['journalLines as credits' => $lines], 'credit')->orderBy('code')->get()
            ->filter(fn (Coa $account) => $account->is_active || $account->debits || $account->credits)
            ->map(function (Coa $account) use ($budgets, $elapsed): array {
                $income = $account->type === 'Income';
                $actual = round(($account->credits - $account->debits) * ($income ? 1 : -1), 2);
                $budget = (float) ($budgets[$account->id] ?? 0);
                $toDate = round($budget * $elapsed, 2);

                return [
                    'account' => $account, 'budget' => $budget, 'to_date' => $toDate, 'actual' => $actual,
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

        return view('accounting.budget', ['year' => $year, 'until' => $end, 'rows' => $rows->groupBy(fn (array $row) => $row['account']->type), 'elapsed' => $elapsed, 'hasBudget' => $budgets->isNotEmpty()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'amounts' => ['required', 'array'],
            'amounts.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        $accounts = Coa::whereIn('type', ['Income', 'Expense'])->whereIn('id', array_keys($data['amounts']))->pluck('id');

        DB::transaction(function () use ($data, $accounts): void {
            foreach ($accounts as $id) {
                $amount = (float) ($data['amounts'][$id] ?? 0);
                $amount > 0
                    ? Budget::updateOrCreate(['coa_id' => $id, 'year' => $data['year'], 'institution_id' => Tenant::currentId()], ['amount' => $amount])
                    : Budget::where('coa_id', $id)->where('year', $data['year'])->delete();
            }
            if ($first = Budget::where('year', $data['year'])->first()) {
                AuditLog::record('UPDATE', $first, (string) $data['year'], "Budget for {$data['year']} saved");
            }
        });

        return redirect()->route('accounting.budget', ['year' => $data['year']])->with('success', "Budget for {$data['year']} saved.");
    }
}
