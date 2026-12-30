<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Coa;
use App\Models\Expense;
use App\Services\JournalPoster;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Money spent, recorded without writing a journal by hand. Debts such as PAYE and NSSF are paid here too. */
class ExpenseController extends Controller
{
    public function index(Request $request): View
    {
        $period = ReportPeriod::fromRequest($request);
        $expenses = Expense::whereDate('expense_date', '>=', $period->start)->whereDate('expense_date', '<=', $period->end)
            ->when($request->filled('branch'), fn ($query) => $query->where('branch_id', $request->integer('branch')));
        $kept = (clone $expenses)->whereNull('reversed_at');

        return view('accounting.expenses', [
            'period' => $period,
            'expenses' => (clone $expenses)->with('account', 'branch')->latest('expense_date')->latest('id')->listing(),
            'total' => (float) (clone $kept)->sum('amount'),
            'count' => (clone $kept)->count(), 'reversed' => (clone $expenses)->whereNotNull('reversed_at')->count(),
            'byAccount' => $kept->join('coas', 'coas.id', '=', 'expenses.coa_id')
                ->selectRaw('coas.name as label, SUM(expenses.amount) as value')->groupBy('coas.name')->orderByDesc('value')->pluck('value', 'label'),
            'accounts' => Coa::where('is_active', true)->whereIn('type', ['Expense', 'Liability'])->orderBy('code')->get(['id', 'code', 'name', 'type'])->groupBy('type'),
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, JournalPoster $journals): RedirectResponse
    {
        $data = $request->validate([
            'coa_id' => ['required', Rule::exists('coas', 'id')->where('institution_id', Tenant::currentId())->whereIn('type', ['Expense', 'Liability'])],
            'amount' => ['required', 'numeric', 'min:1'],
            'description' => ['required', 'string', 'max:255'],
            'payee' => ['nullable', 'string', 'max:255'],
            'expense_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
        ]);

        DB::transaction(function () use ($data, $request, $journals): void {
            $expense = Expense::create([...$data, 'created_by' => $request->user()->id]);
            $expense->update(['journal_id' => $journals->post($journals->expense($expense))?->id]);
            AuditLog::record('CREATE', $expense, $expense->reference_no, 'Expense TZS '.number_format((float) $expense->amount).': '.$expense->description);
        });

        return back()->with('success', 'Expense of TZS '.number_format((float) $data['amount']).' recorded.');
    }

    public function reverse(Request $request, Expense $expense, JournalPoster $journals): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        DB::transaction(function () use ($expense, $data, $request, $journals): void {
            $expense = Expense::whereKey($expense->id)->lockForUpdate()->firstOrFail();
            abort_if($expense->reversed_at !== null, 409, 'This expense has already been reversed.');

            if ($journal = $journals->existing('expense', $expense->id)) {
                $journals->post($journals->reversal($journal, 'expense_reversal', $expense->id, $data['reason'], $request->user()->id));
            }
            $expense->update(['reversed_at' => now(), 'reversal_reason' => $data['reason']]);
            AuditLog::record('REVERSE', $expense, $expense->reference_no, 'Reversed expense TZS '.number_format((float) $expense->amount).': '.$data['reason']);
        });

        return back()->with('success', 'Expense reversed. The correcting journal is dated today.');
    }
}
